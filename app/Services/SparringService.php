<?php

namespace App\Services;

use App\Exceptions\SparringDomainException;
use App\Models\Booking;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SparringService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Open a new Sparring / Open Match invitation tied to a CONFIRMED future booking.
     */
    public function createSparringPost(Booking $booking, User $host, array $data): SparringPost
    {
        if ((int) $booking->user_id !== (int) $host->id) {
            throw new SparringDomainException(
                'Anda hanya dapat membuka undangan sparring untuk booking milik sendiri.',
                403,
                'FORBIDDEN_ACCESS'
            );
        }

        if ($booking->status !== Booking::STATUS_CONFIRMED) {
            throw new SparringDomainException(
                'Undangan sparring hanya dapat dibuat dari booking berstatus CONFIRMED.',
                409,
                'BOOKING_NOT_CONFIRMED'
            );
        }

        $earliestSlot = $booking->bookingSlots()->orderBy('slot_start', 'asc')->first();
        if (! $earliestSlot || Carbon::parse($earliestSlot->slot_start)->lte(Carbon::now())) {
            throw new SparringDomainException(
                'Jadwal main untuk booking ini sudah lewat atau tidak valid untuk membuka sparring.',
                409,
                'BOOKING_ALREADY_PASSED'
            );
        }

        return DB::transaction(function () use ($booking, $host, $data) {
            $lockedBooking = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== Booking::STATUS_CONFIRMED) {
                throw new SparringDomainException(
                    'Undangan sparring hanya dapat dibuat dari booking berstatus CONFIRMED.',
                    409,
                    'BOOKING_NOT_CONFIRMED'
                );
            }

            if (SparringPost::where('booking_id', $lockedBooking->id)->exists()) {
                throw new SparringDomainException(
                    'Booking ini sudah memiliki undangan sparring aktif.',
                    409,
                    'SPARRING_ALREADY_EXISTS'
                );
            }

            $post = SparringPost::create([
                'booking_id' => $lockedBooking->id,
                'host_user_id' => $host->id,
                'title' => trim((string) $data['title']),
                'match_type' => $data['match_type'],
                'skill_level' => $data['skill_level'],
                'needed_slots' => (int) $data['needed_slots'],
                'filled_slots' => 0,
                'cost_per_slot' => (float) ($data['cost_per_slot'] ?? 0),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'status' => SparringPost::STATUS_OPEN,
            ]);

            return $post->load([
                'host',
                'booking.court.venue',
                'booking.bookingSlots',
                'participants.user',
                'acceptedParticipants.user',
            ]);
        });
    }

    /**
     * Submit a join request to an OPEN sparring post.
     */
    public function joinSparring(SparringPost $post, User $user, array $data): SparringParticipant
    {
        if ((int) $post->host_user_id === (int) $user->id) {
            throw new SparringDomainException(
                'Host tidak dapat mendaftar pada undangan sparring miliknya sendiri.',
                422,
                'CANNOT_JOIN_OWN_SPARRING'
            );
        }

        return DB::transaction(function () use ($post, $user, $data) {
            $lockedPost = SparringPost::with(['booking.bookingSlots'])
                ->where('id', $post->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (SparringParticipant::where('sparring_post_id', $lockedPost->id)
                ->where('user_id', $user->id)
                ->exists()) {
                throw new SparringDomainException(
                    'Anda sudah pernah mengajukan bergabung pada undangan sparring ini.',
                    409,
                    'ALREADY_JOINED'
                );
            }

            if ($lockedPost->status === SparringPost::STATUS_FULL) {
                throw new SparringDomainException(
                    'Kuota peserta untuk undangan sparring ini sudah penuh.',
                    409,
                    'SPARRING_QUOTA_FULL'
                );
            }

            if ($lockedPost->status !== SparringPost::STATUS_OPEN) {
                throw new SparringDomainException(
                    'Undangan sparring ini sudah ditutup atau dibatalkan.',
                    409,
                    'SPARRING_NOT_OPEN'
                );
            }

            $earliestSlot = $lockedPost->booking?->bookingSlots?->sortBy('slot_start')->first();
            if ($lockedPost->booking?->status !== Booking::STATUS_CONFIRMED
                || ! $earliestSlot
                || Carbon::parse($earliestSlot->slot_start)->lte(Carbon::now())) {
                throw new SparringDomainException(
                    'Jadwal pertandingan untuk sparring ini sudah lewat atau tidak lagi aktif.',
                    409,
                    'SPARRING_NOT_OPEN'
                );
            }

            $participant = SparringParticipant::create([
                'sparring_post_id' => $lockedPost->id,
                'user_id' => $user->id,
                'participant_name' => trim((string) $data['participant_name']),
                'contact_phone' => trim((string) $data['contact_phone']),
                'message' => isset($data['message']) ? trim((string) $data['message']) : null,
                'status' => SparringParticipant::STATUS_PENDING,
            ]);

            $this->notificationService->notifySparringJoinRequested($lockedPost, $participant);

            return $participant->load(['user', 'sparringPost']);
        });
    }

    /**
     * Atomically accept or reject a participant join request (anti-overcapacity with lockForUpdate).
     */
    public function decideParticipant(
        SparringPost $post,
        SparringParticipant $participant,
        User $host,
        string $decision
    ): SparringParticipant {
        if ((int) $post->host_user_id !== (int) $host->id) {
            throw new SparringDomainException(
                'Hanya Host pembuat undangan sparring yang dapat mengelola pendaftar.',
                403,
                'FORBIDDEN_ACCESS'
            );
        }

        if ((int) $participant->sparring_post_id !== (int) $post->id) {
            throw new SparringDomainException(
                'Data pendaftar tidak ditemukan pada undangan sparring ini.',
                404,
                'RESOURCE_NOT_FOUND'
            );
        }

        return DB::transaction(function () use ($post, $participant, $decision) {
            $lockedPost = SparringPost::where('id', $post->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedParticipant = SparringParticipant::where('id', $participant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedParticipant->isPending()) {
                throw new SparringDomainException(
                    "Permintaan peserta sudah berstatus {$lockedParticipant->status} dan tidak dapat diubah lagi.",
                    409,
                    'PARTICIPANT_ALREADY_DECIDED'
                );
            }

            if (in_array($lockedPost->status, [SparringPost::STATUS_CLOSED, SparringPost::STATUS_CANCELLED], true)) {
                throw new SparringDomainException(
                    'Undangan sparring sudah ditutup atau dibatalkan.',
                    409,
                    'SPARRING_NOT_OPEN'
                );
            }

            if ($decision === SparringParticipant::STATUS_ACCEPTED) {
                if ($lockedPost->status === SparringPost::STATUS_FULL || $lockedPost->filled_slots >= $lockedPost->needed_slots) {
                    throw new SparringDomainException(
                        'Kuota peserta sparring sudah penuh dan tidak dapat menerima pendaftar lagi.',
                        409,
                        'SPARRING_QUOTA_FULL'
                    );
                }

                $newFilledSlots = (int) $lockedPost->filled_slots + 1;
                $newPostStatus = $newFilledSlots >= (int) $lockedPost->needed_slots
                    ? SparringPost::STATUS_FULL
                    : SparringPost::STATUS_OPEN;

                $lockedPost->update([
                    'filled_slots' => $newFilledSlots,
                    'status' => $newPostStatus,
                ]);

                $lockedParticipant->update([
                    'status' => SparringParticipant::STATUS_ACCEPTED,
                    'decided_at' => Carbon::now(),
                ]);
            } else {
                $lockedParticipant->update([
                    'status' => SparringParticipant::STATUS_REJECTED,
                    'decided_at' => Carbon::now(),
                ]);
            }

            $this->notificationService->notifySparringParticipantDecided($lockedPost, $lockedParticipant);

            return $lockedParticipant->fresh(['user', 'sparringPost']);
        });
    }

    /**
     * Manually close a sparring post before match time.
     */
    public function closeSparring(SparringPost $post, User $host): SparringPost
    {
        if ((int) $post->host_user_id !== (int) $host->id) {
            throw new SparringDomainException(
                'Hanya Host pembuat undangan sparring yang dapat menutup lowongan ini.',
                403,
                'FORBIDDEN_ACCESS'
            );
        }

        return DB::transaction(function () use ($post) {
            $lockedPost = SparringPost::where('id', $post->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPost->isCancelled()) {
                throw new SparringDomainException(
                    'Undangan sparring yang sudah dibatalkan tidak dapat ditutup.',
                    409,
                    'SPARRING_ALREADY_CANCELLED'
                );
            }

            $lockedPost->update([
                'status' => SparringPost::STATUS_CLOSED,
            ]);

            return $lockedPost->fresh([
                'host',
                'booking.court.venue',
                'booking.bookingSlots',
                'participants.user',
                'acceptedParticipants.user',
            ]);
        });
    }

    /**
     * Cascade cancellation automatically when parent booking is cancelled.
     */
    public function cancelByBooking(Booking $booking): void
    {
        $sparringPost = SparringPost::where('booking_id', $booking->id)
            ->lockForUpdate()
            ->first();

        if (! $sparringPost || $sparringPost->isCancelled()) {
            return;
        }

        $sparringPost->update([
            'status' => SparringPost::STATUS_CANCELLED,
        ]);

        $participants = SparringParticipant::where('sparring_post_id', $sparringPost->id)
            ->whereIn('status', [
                SparringParticipant::STATUS_PENDING,
                SparringParticipant::STATUS_ACCEPTED,
            ])
            ->get();

        foreach ($participants as $participant) {
            $participant->update([
                'status' => SparringParticipant::STATUS_CANCELLED,
                'decided_at' => $participant->decided_at ?? Carbon::now(),
            ]);

            $this->notificationService->notifySparringCancelled($sparringPost, $participant);
        }
    }
}
