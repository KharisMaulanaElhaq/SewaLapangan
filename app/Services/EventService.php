<?php

namespace App\Services;

use App\Exceptions\EventDomainException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Court;
use App\Models\Event;
use App\Models\EventCourtSchedule;
use App\Models\EventMatch;
use App\Models\EventPayment;
use App\Models\EventRegistration;
use App\Models\EventRegistrationMember;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventService
{
    public function __construct(
        protected BookingService $bookingService,
        protected NotificationService $notificationService
    ) {}

    /**
     * Validate that proposed court schedules do not conflict with active bookings
     * or other schedule blocks (maintenance / other events).
     *
     * @param  array<int, array{court_id: int, start_at: string|Carbon, end_at: string|Carbon, session_label?: string|null}>  $schedules
     */
    public function assertNoScheduleConflicts(array $schedules, ?int $ignoreEventId = null): void
    {
        if (empty($schedules)) {
            throw new EventDomainException(
                'Minimal satu jadwal penggunaan lapangan wajib diisi untuk Event.',
                422,
                'EVENT_SCHEDULE_REQUIRED'
            );
        }

        // Release expired pending bookings before checking conflicts
        $this->bookingService->expireStalePendingBookings();

        $courtIds = array_values(array_unique(array_map(fn ($s) => (int) $s['court_id'], $schedules)));
        sort($courtIds);

        // Lock target courts to prevent concurrent race condition with BookingService
        Court::whereIn('id', $courtIds)->lockForUpdate()->get();

        foreach ($schedules as $schedule) {
            $courtId = (int) $schedule['court_id'];
            $startUtc = Carbon::parse($schedule['start_at'])->utc();
            $endUtc = Carbon::parse($schedule['end_at'])->utc();

            if ($endUtc->lte($startUtc)) {
                throw new EventDomainException(
                    'Waktu selesai jadwal lapangan harus lebih besar dari waktu mulai.',
                    422,
                    'INVALID_SCHEDULE_WINDOW'
                );
            }

            // 1. Check active bookings (CONFIRMED or non-expired PENDING_PAYMENT)
            $conflictingSlots = BookingSlot::with(['booking', 'court'])
                ->where('court_id', $courtId)
                ->where('slot_start', '<', $endUtc->toDateTimeString())
                ->where('slot_end', '>', $startUtc->toDateTimeString())
                ->whereHas('booking', function ($q) {
                    $q->where('status', Booking::STATUS_CONFIRMED)
                        ->orWhere(function ($sub) {
                            $sub->where('status', Booking::STATUS_PENDING_PAYMENT)
                                ->where('expires_at', '>', Carbon::now());
                        });
                })
                ->get();

            if ($conflictingSlots->isNotEmpty()) {
                $first = $conflictingSlots->first();
                $courtName = $first->court?->name ?? "Court #{$courtId}";
                $slotTime = Carbon::parse($first->slot_start)->setTimezone('Asia/Jakarta')->format('d M Y H:i');

                throw new EventDomainException(
                    "Jadwal event bentrok dengan booking aktif pada {$courtName} ({$slotTime} WIB).",
                    409,
                    'EVENT_BOOKING_CONFLICT',
                    [
                        'court_id' => $courtId,
                        'conflicts' => $conflictingSlots->map(fn ($s) => [
                            'booking_code' => $s->booking?->code,
                            'slot_start' => Carbon::parse($s->slot_start)->toIso8601String(),
                            'slot_end' => Carbon::parse($s->slot_end)->toIso8601String(),
                        ])->values()->all(),
                    ]
                );
            }

            // 2. Check existing schedule blocks (maintenance or other approved events)
            $blockQuery = ScheduleBlock::with('court')
                ->where('court_id', $courtId)
                ->where('start_at', '<', $endUtc->toDateTimeString())
                ->where('end_at', '>', $startUtc->toDateTimeString());

            if ($ignoreEventId !== null) {
                $blockQuery->where(function ($q) use ($ignoreEventId) {
                    $q->whereNull('event_id')->orWhere('event_id', '!=', $ignoreEventId);
                });
            }

            $conflictingBlock = $blockQuery->first();

            if ($conflictingBlock) {
                $courtName = $conflictingBlock->court?->name ?? "Court #{$courtId}";

                throw new EventDomainException(
                    "Jadwal event bentrok dengan jadwal terblokir lain ({$conflictingBlock->reason}) pada {$courtName}.",
                    409,
                    'EVENT_SCHEDULE_CONFLICT',
                    [
                        'court_id' => $courtId,
                        'conflicting_block_id' => $conflictingBlock->id,
                        'reason' => $conflictingBlock->reason,
                    ]
                );
            }
        }
    }

    /**
     * Synchronize schedule_blocks for an event based on its status & courtSchedules.
     */
    public function syncScheduleBlocks(Event $event): void
    {
        ScheduleBlock::where('event_id', $event->id)->delete();

        if (! in_array($event->status, Event::ACTIVE_BLOCKING_STATUSES, true)) {
            return;
        }

        $event->load('courtSchedules');

        foreach ($event->courtSchedules as $schedule) {
            ScheduleBlock::create([
                'court_id' => $schedule->court_id,
                'event_id' => $event->id,
                'start_at' => $schedule->start_at,
                'end_at' => $schedule->end_at,
                'reason' => "Event: {$event->title}",
                'block_type' => 'event',
            ]);
        }
    }

    /**
     * Create a new Event (Pengelola creates DRAFT or PENDING_REVIEW; Admin may directly OPEN).
     */
    public function createEvent(User $actor, array $data): Event
    {
        $venue = Venue::find($data['venue_id']);

        if (! $venue) {
            throw new EventDomainException('Venue tidak ditemukan.', 404, 'RESOURCE_NOT_FOUND');
        }

        if ($venue->owner_id !== $actor->id && ! $actor->isAdmin()) {
            throw new EventDomainException('Anda tidak memiliki wewenang untuk membuat event di venue ini.', 403, 'FORBIDDEN_ACCESS');
        }

        $schedules = $data['court_schedules'] ?? [];
        $this->validateCourtsBelongToVenue($venue, $schedules);

        $requestedStatus = strtoupper((string) ($data['status'] ?? Event::STATUS_PENDING_REVIEW));

        if (! $actor->isAdmin() && $requestedStatus === Event::STATUS_OPEN) {
            throw new EventDomainException(
                'Event yang dibuat pengelola wajib melalui persetujuan Admin terlebih dahulu sebelum tayang.',
                403,
                'ADMIN_APPROVAL_REQUIRED'
            );
        }

        if (! in_array($requestedStatus, [Event::STATUS_DRAFT, Event::STATUS_PENDING_REVIEW, Event::STATUS_OPEN], true)) {
            $requestedStatus = Event::STATUS_PENDING_REVIEW;
        }

        return DB::transaction(function () use ($actor, $venue, $data, $schedules, $requestedStatus) {
            // Always validate conflicts upfront so pengelola gets immediate feedback
            $this->assertNoScheduleConflicts($schedules);

            $isFree = (bool) ($data['is_free'] ?? true);
            $fee = $isFree ? 0 : (float) ($data['registration_fee'] ?? 0);
            if ($fee <= 0) {
                $isFree = true;
                $fee = 0;
            }

            $participantType = $data['participant_type'] ?? Event::PARTICIPANT_TEAM;
            $minMembers = $participantType === Event::PARTICIPANT_TEAM ? max(1, (int) ($data['min_team_members'] ?? 2)) : 1;
            $maxMembers = $participantType === Event::PARTICIPANT_TEAM ? max($minMembers, (int) ($data['max_team_members'] ?? $minMembers)) : 1;

            [$computedStart, $computedEnd] = $this->computeEventWindow($schedules, $data);

            $event = Event::create([
                'venue_id' => $venue->id,
                'created_by' => $actor->id,
                'title' => $data['title'],
                'slug' => $this->generateUniqueSlug($data['title']),
                'sport_type' => $data['sport_type'],
                'event_type' => $data['event_type'] ?? 'tournament',
                'competition_format' => $data['competition_format'] ?? Event::FORMAT_KNOCKOUT,
                'participant_type' => $participantType,
                'min_team_members' => $minMembers,
                'max_team_members' => $maxMembers,
                'description' => $data['description'],
                'rules' => $data['rules'] ?? null,
                'prize_info' => $data['prize_info'] ?? null,
                'banner_url' => $data['banner_url'] ?? null,
                'is_free' => $isFree,
                'registration_fee' => $fee,
                'is_refundable' => $isFree ? false : (bool) ($data['is_refundable'] ?? true),
                'cancel_free_hours' => (int) ($data['cancel_free_hours'] ?? 48),
                'cancel_refund_percent' => (int) ($data['cancel_refund_percent'] ?? 80),
                'max_participants' => max(2, (int) ($data['max_participants'] ?? 16)),
                'registration_open_at' => isset($data['registration_open_at']) ? Carbon::parse($data['registration_open_at'])->utc() : Carbon::now(),
                'registration_close_at' => Carbon::parse($data['registration_close_at'])->utc(),
                'start_at' => $computedStart,
                'end_at' => $computedEnd,
                'status' => $requestedStatus,
                'approved_by' => ($actor->isAdmin() && $requestedStatus === Event::STATUS_OPEN) ? $actor->id : null,
                'approved_at' => ($actor->isAdmin() && $requestedStatus === Event::STATUS_OPEN) ? Carbon::now() : null,
            ]);

            foreach ($schedules as $s) {
                EventCourtSchedule::create([
                    'event_id' => $event->id,
                    'court_id' => (int) $s['court_id'],
                    'start_at' => Carbon::parse($s['start_at'])->utc(),
                    'end_at' => Carbon::parse($s['end_at'])->utc(),
                    'session_label' => $s['session_label'] ?? null,
                ]);
            }

            if ($event->status === Event::STATUS_OPEN) {
                $this->syncScheduleBlocks($event);
            }

            return $event->fresh(['venue', 'courtSchedules.court', 'creator']);
        });
    }

    /**
     * Update an existing Event and re-sync schedule blocks if already active.
     */
    public function updateEvent(User $actor, Event $event, array $data): Event
    {
        $this->assertCanManageEvent($actor, $event);

        if (in_array($event->status, [Event::STATUS_COMPLETED, Event::STATUS_CANCELLED], true)) {
            throw new EventDomainException('Event yang sudah selesai atau dibatalkan tidak dapat diubah.', 409, 'EVENT_IMMUTABLE');
        }

        return DB::transaction(function () use ($event, $data) {
            $schedules = $data['court_schedules'] ?? null;

            if ($schedules !== null) {
                $this->validateCourtsBelongToVenue($event->venue, $schedules);
                $this->assertNoScheduleConflicts($schedules, $event->id);
            }

            $isFree = array_key_exists('is_free', $data) ? (bool) $data['is_free'] : $event->is_free;
            $fee = $isFree ? 0 : (float) ($data['registration_fee'] ?? $event->registration_fee);
            if ($fee <= 0) {
                $isFree = true;
                $fee = 0;
            }

            $participantType = $data['participant_type'] ?? $event->participant_type;
            $minMembers = $participantType === Event::PARTICIPANT_TEAM ? max(1, (int) ($data['min_team_members'] ?? $event->min_team_members)) : 1;
            $maxMembers = $participantType === Event::PARTICIPANT_TEAM ? max($minMembers, (int) ($data['max_team_members'] ?? $event->max_team_members)) : 1;

            $updatePayload = [
                'title' => $data['title'] ?? $event->title,
                'sport_type' => $data['sport_type'] ?? $event->sport_type,
                'event_type' => $data['event_type'] ?? $event->event_type,
                'competition_format' => $data['competition_format'] ?? $event->competition_format,
                'participant_type' => $participantType,
                'min_team_members' => $minMembers,
                'max_team_members' => $maxMembers,
                'description' => $data['description'] ?? $event->description,
                'rules' => array_key_exists('rules', $data) ? $data['rules'] : $event->rules,
                'prize_info' => array_key_exists('prize_info', $data) ? $data['prize_info'] : $event->prize_info,
                'banner_url' => array_key_exists('banner_url', $data) ? $data['banner_url'] : $event->banner_url,
                'is_free' => $isFree,
                'registration_fee' => $fee,
                'is_refundable' => $isFree ? false : (bool) ($data['is_refundable'] ?? $event->is_refundable),
                'cancel_free_hours' => (int) ($data['cancel_free_hours'] ?? $event->cancel_free_hours),
                'cancel_refund_percent' => (int) ($data['cancel_refund_percent'] ?? $event->cancel_refund_percent),
                'max_participants' => max(2, (int) ($data['max_participants'] ?? $event->max_participants)),
                'registration_close_at' => isset($data['registration_close_at']) ? Carbon::parse($data['registration_close_at'])->utc() : $event->registration_close_at,
            ];

            if ($schedules !== null) {
                [$computedStart, $computedEnd] = $this->computeEventWindow($schedules, $data);
                $updatePayload['start_at'] = $computedStart;
                $updatePayload['end_at'] = $computedEnd;

                $event->courtSchedules()->delete();
                foreach ($schedules as $s) {
                    EventCourtSchedule::create([
                        'event_id' => $event->id,
                        'court_id' => (int) $s['court_id'],
                        'start_at' => Carbon::parse($s['start_at'])->utc(),
                        'end_at' => Carbon::parse($s['end_at'])->utc(),
                        'session_label' => $s['session_label'] ?? null,
                    ]);
                }
            }

            $event->update($updatePayload);

            if (in_array($event->status, Event::ACTIVE_BLOCKING_STATUSES, true)) {
                $this->syncScheduleBlocks($event);
            }

            return $event->fresh(['venue', 'courtSchedules.court', 'creator']);
        });
    }

    /**
     * Pengelola submits a DRAFT or REJECTED event for Admin review.
     */
    public function submitForReview(User $actor, Event $event): Event
    {
        $this->assertCanManageEvent($actor, $event);

        if (! in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REJECTED], true)) {
            throw new EventDomainException(
                'Hanya event berstatus DRAFT atau REJECTED yang dapat diajukan ke Admin.',
                409,
                'INVALID_STATUS_TRANSITION'
            );
        }

        return DB::transaction(function () use ($event) {
            $event->load('courtSchedules');
            $schedules = $event->courtSchedules->map(fn ($s) => [
                'court_id' => $s->court_id,
                'start_at' => $s->start_at,
                'end_at' => $s->end_at,
            ])->all();

            $this->assertNoScheduleConflicts($schedules, $event->id);

            $event->update([
                'status' => Event::STATUS_PENDING_REVIEW,
                'rejection_reason' => null,
            ]);

            return $event->fresh(['venue', 'courtSchedules.court']);
        });
    }

    /**
     * Admin approves a PENDING_REVIEW event -> OPEN + atomic schedule_blocks creation.
     */
    public function approveEvent(User $admin, Event $event): Event
    {
        if (! $admin->isAdmin()) {
            throw new EventDomainException('Hanya Admin yang dapat menyetujui event.', 403, 'FORBIDDEN_ACCESS');
        }

        if (! in_array($event->status, [Event::STATUS_PENDING_REVIEW, Event::STATUS_DRAFT], true)) {
            throw new EventDomainException(
                "Event dengan status {$event->status} tidak dapat disetujui.",
                409,
                'INVALID_STATUS_TRANSITION'
            );
        }

        return DB::transaction(function () use ($admin, $event) {
            $event->load('courtSchedules', 'creator');

            $schedules = $event->courtSchedules->map(fn ($s) => [
                'court_id' => $s->court_id,
                'start_at' => $s->start_at,
                'end_at' => $s->end_at,
            ])->all();

            // Critical re-validation inside transaction with lockForUpdate!
            $this->assertNoScheduleConflicts($schedules, $event->id);

            $event->update([
                'status' => Event::STATUS_OPEN,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now(),
                'rejection_reason' => null,
            ]);

            $this->syncScheduleBlocks($event);

            if ($event->creator) {
                $this->notificationService->send(
                    $event->creator,
                    'event_approved',
                    'Event Anda Telah Disetujui Admin!',
                    "Event '{$event->title}' telah disetujui dan kini tayang di publik. Jadwal lapangan terkait telah otomatis diblokir."
                );
            }

            return $event->fresh(['venue', 'courtSchedules.court', 'scheduleBlocks', 'approver']);
        });
    }

    /**
     * Admin rejects a PENDING_REVIEW event with mandatory reason.
     */
    public function rejectEvent(User $admin, Event $event, string $reason): Event
    {
        if (! $admin->isAdmin()) {
            throw new EventDomainException('Hanya Admin yang dapat menolak event.', 403, 'FORBIDDEN_ACCESS');
        }

        if ($event->status !== Event::STATUS_PENDING_REVIEW) {
            throw new EventDomainException(
                "Hanya event berstatus PENDING_REVIEW yang dapat ditolak (status saat ini: {$event->status}).",
                409,
                'INVALID_STATUS_TRANSITION'
            );
        }

        return DB::transaction(function () use ($admin, $event, $reason) {
            $event->update([
                'status' => Event::STATUS_REJECTED,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now(),
                'rejection_reason' => $reason,
            ]);

            ScheduleBlock::where('event_id', $event->id)->delete();

            $event->loadMissing('creator');
            if ($event->creator) {
                $this->notificationService->send(
                    $event->creator,
                    'event_rejected',
                    'Pengajuan Event Ditolak Admin',
                    "Pengajuan event '{$event->title}' ditolak dengan alasan: {$reason}. Silakan perbaiki dan ajukan kembali."
                );
            }

            return $event->fresh(['venue', 'courtSchedules.court', 'approver']);
        });
    }

    /**
     * Update operational status of an approved event.
     */
    public function updateOperationalStatus(User $actor, Event $event, string $newStatus, ?string $reason = null): Event
    {
        $this->assertCanManageEvent($actor, $event);

        $newStatus = strtoupper($newStatus);

        if ($newStatus === Event::STATUS_CANCELLED) {
            return $this->cancelEvent($actor, $event, $reason);
        }

        if ($newStatus === Event::STATUS_PENDING_REVIEW) {
            return $this->submitForReview($actor, $event);
        }

        if ($newStatus === Event::STATUS_OPEN && in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_PENDING_REVIEW, Event::STATUS_REJECTED], true)) {
            if (! $actor->isAdmin()) {
                throw new EventDomainException(
                    'Pengelola tidak dapat mempublikasikan event langsung tanpa persetujuan Admin.',
                    403,
                    'ADMIN_APPROVAL_REQUIRED'
                );
            }

            return $this->approveEvent($actor, $event);
        }

        $allowed = [
            Event::STATUS_OPEN,
            Event::STATUS_REGISTRATION_CLOSED,
            Event::STATUS_ONGOING,
            Event::STATUS_COMPLETED,
        ];

        if (! in_array($newStatus, $allowed, true)) {
            throw new EventDomainException("Status {$newStatus} tidak valid.", 422, 'INVALID_STATUS');
        }

        if (! in_array($event->status, Event::PUBLIC_STATUSES, true)) {
            throw new EventDomainException(
                'Event harus disetujui Admin terlebih dahulu sebelum mengubah status operasional.',
                409,
                'ADMIN_APPROVAL_REQUIRED'
            );
        }

        return DB::transaction(function () use ($event, $newStatus) {
            $event->update(['status' => $newStatus]);
            $this->syncScheduleBlocks($event);

            return $event->fresh(['venue', 'courtSchedules.court', 'scheduleBlocks']);
        });
    }

    /**
     * Cancel an Event: releases schedule_blocks AND issues 100% refund to all CONFIRMED paid participants.
     */
    public function cancelEvent(User $actor, Event $event, ?string $reason = null): Event
    {
        $this->assertCanManageEvent($actor, $event);

        if ($event->status === Event::STATUS_COMPLETED) {
            throw new EventDomainException('Event yang sudah selesai tidak dapat dibatalkan.', 409, 'EVENT_IMMUTABLE');
        }

        return DB::transaction(function () use ($event, $reason) {
            $event->update(['status' => Event::STATUS_CANCELLED]);

            // Immediately release all reserved court slots
            ScheduleBlock::where('event_id', $event->id)->delete();

            // Protect paid participants: 100% refund for all CONFIRMED registrations
            $activeRegistrations = $event->registrations()
                ->with('user')
                ->whereIn('status', [EventRegistration::STATUS_PENDING_PAYMENT, EventRegistration::STATUS_CONFIRMED])
                ->get();

            $cancelReason = $reason ?: 'Event dibatalkan oleh penyelenggara.';

            foreach ($activeRegistrations as $reg) {
                $isPaidConfirmed = ($reg->status === EventRegistration::STATUS_CONFIRMED)
                    && (! $event->is_free)
                    && ((float) $reg->fee_amount > 0);

                $refundAmount = $isPaidConfirmed ? (float) $reg->fee_amount : 0;
                $refundStatus = $isPaidConfirmed ? EventRegistration::REFUND_PENDING : EventRegistration::REFUND_NONE;

                $reg->update([
                    'status' => EventRegistration::STATUS_CANCELLED,
                    'cancelled_at' => Carbon::now(),
                    'cancellation_reason' => $cancelReason,
                    'refund_amount' => $refundAmount,
                    'refund_status' => $refundStatus,
                ]);

                $reg->payments()
                    ->where('status', EventPayment::STATUS_PENDING)
                    ->update(['status' => EventPayment::STATUS_CANCEL]);

                if ($reg->user) {
                    $msg = $isPaidConfirmed
                        ? "Event '{$event->title}' dibatalkan oleh penyelenggara. Anda berhak atas pengembalian dana 100% sebesar Rp ".number_format($refundAmount, 0, ',', '.').'.'
                        : "Event '{$event->title}' dibatalkan oleh penyelenggara.";

                    $this->notificationService->send($reg->user, 'event_cancelled', 'Pemberitahuan Pembatalan Event', $msg);
                }
            }

            return $event->fresh(['venue', 'courtSchedules.court', 'registrations']);
        });
    }

    /**
     * Delete Event (only allowed if no CONFIRMED registrations exist).
     */
    public function deleteEvent(User $actor, Event $event): void
    {
        $this->assertCanManageEvent($actor, $event);

        $hasConfirmed = $event->registrations()
            ->where('status', EventRegistration::STATUS_CONFIRMED)
            ->exists();

        if ($hasConfirmed) {
            throw new EventDomainException(
                'Event tidak dapat dihapus karena sudah memiliki peserta terkonfirmasi. Gunakan fitur Batalkan Event agar refund peserta tercatat.',
                409,
                'ACTIVE_REGISTRATIONS_EXIST'
            );
        }

        DB::transaction(function () use ($event) {
            ScheduleBlock::where('event_id', $event->id)->delete();
            $event->delete();
        });
    }

    /**
     * Expire stale unpaid paid-event registrations to free up participant quota.
     */
    public function expireStaleRegistrations(?int $eventId = null): int
    {
        $query = EventRegistration::where('status', EventRegistration::STATUS_PENDING_PAYMENT)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', Carbon::now());

        if ($eventId !== null) {
            $query->where('event_id', $eventId);
        }

        $stale = $query->get();
        $count = 0;

        foreach ($stale as $reg) {
            $reg->update(['status' => EventRegistration::STATUS_EXPIRED]);
            $reg->payments()
                ->where('status', EventPayment::STATUS_PENDING)
                ->update(['status' => EventPayment::STATUS_EXPIRE]);
            $count++;
        }

        return $count;
    }

    /**
     * Register a logged-in user (Individual or Team) with atomic quota lock.
     */
    public function registerParticipant(User $user, Event $event, array $data): EventRegistration
    {
        $this->expireStaleRegistrations($event->id);

        return DB::transaction(function () use ($user, $event, $data) {
            // Lock event row to serialize concurrent quota checks
            $lockedEvent = Event::where('id', $event->id)->lockForUpdate()->firstOrFail();

            if ($lockedEvent->status !== Event::STATUS_OPEN) {
                throw new EventDomainException(
                    'Pendaftaran event saat ini tidak dibuka.',
                    409,
                    'REGISTRATION_CLOSED'
                );
            }

            if ($lockedEvent->registration_close_at && Carbon::now()->gt($lockedEvent->registration_close_at)) {
                throw new EventDomainException(
                    'Batas waktu pendaftaran event telah berakhir.',
                    409,
                    'REGISTRATION_CLOSED'
                );
            }

            // Prevent duplicate active registration by same user
            $alreadyRegistered = EventRegistration::where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->whereIn('status', [EventRegistration::STATUS_CONFIRMED, EventRegistration::STATUS_PENDING_PAYMENT])
                ->exists();

            if ($alreadyRegistered) {
                throw new EventDomainException(
                    'Anda sudah terdaftar pada event ini.',
                    409,
                    'ALREADY_REGISTERED'
                );
            }

            // Check quota atomically
            $occupiedCount = EventRegistration::where('event_id', $lockedEvent->id)
                ->where(function ($q) {
                    $q->where('status', EventRegistration::STATUS_CONFIRMED)
                        ->orWhere(function ($sub) {
                            $sub->where('status', EventRegistration::STATUS_PENDING_PAYMENT)
                                ->where('expires_at', '>', Carbon::now());
                        });
                })
                ->count();

            if ($occupiedCount >= $lockedEvent->max_participants) {
                throw new EventDomainException(
                    'Kuota peserta event sudah penuh.',
                    409,
                    'EVENT_QUOTA_FULL'
                );
            }

            $members = $data['members'] ?? [];
            if ($lockedEvent->isTeamEvent()) {
                $memberCount = count($members);
                if ($memberCount < $lockedEvent->min_team_members || $memberCount > $lockedEvent->max_team_members) {
                    throw new EventDomainException(
                        "Jumlah anggota tim harus antara {$lockedEvent->min_team_members} hingga {$lockedEvent->max_team_members} orang.",
                        422,
                        'INVALID_TEAM_MEMBERS_COUNT'
                    );
                }
            }

            $isFree = $lockedEvent->is_free || ((float) $lockedEvent->registration_fee <= 0);
            $status = $isFree ? EventRegistration::STATUS_CONFIRMED : EventRegistration::STATUS_PENDING_PAYMENT;
            $expiresAt = $isFree ? null : Carbon::now()->addMinutes(30);

            $code = 'EVT-'.Carbon::now()->format('Ym').'-'.strtoupper(Str::random(5));
            while (EventRegistration::where('registration_code', $code)->exists()) {
                $code = 'EVT-'.Carbon::now()->format('Ym').'-'.strtoupper(Str::random(5));
            }

            $registration = EventRegistration::create([
                'registration_code' => $code,
                'event_id' => $lockedEvent->id,
                'user_id' => $user->id,
                'participant_name' => $data['participant_name'] ?? $user->name,
                'contact_phone' => $data['contact_phone'] ?? ($user->phone ?: '08123456789'),
                'team_logo_url' => $data['team_logo_url'] ?? null,
                'notes' => $data['notes'] ?? null,
                'fee_amount' => $isFree ? 0 : (float) $lockedEvent->registration_fee,
                'cancel_free_hours_snapshot' => $lockedEvent->cancel_free_hours,
                'cancel_refund_percent_snapshot' => $lockedEvent->cancel_refund_percent,
                'status' => $status,
                'expires_at' => $expiresAt,
                'refund_amount' => 0,
                'refund_status' => EventRegistration::REFUND_NONE,
                'registered_at' => Carbon::now(),
            ]);

            if ($lockedEvent->isTeamEvent()) {
                foreach ($members as $idx => $member) {
                    EventRegistrationMember::create([
                        'registration_id' => $registration->id,
                        'member_name' => $member['member_name'],
                        'member_phone' => $member['member_phone'] ?? null,
                        'jersey_number' => $member['jersey_number'] ?? null,
                        'role_in_team' => $member['role_in_team'] ?? ($idx === 0 ? 'captain' : 'player'),
                    ]);
                }
            }

            $this->notificationService->send(
                $user,
                'event_registered',
                $isFree ? 'Pendaftaran Event Terkonfirmasi' : 'Pendaftaran Event Menunggu Pembayaran',
                $isFree
                    ? "Pendaftaran Anda ({$code}) untuk event '{$lockedEvent->title}' telah terkonfirmasi."
                    : "Pendaftaran Anda ({$code}) untuk event '{$lockedEvent->title}' berhasil dibuat. Selesaikan pembayaran sebelum ".$expiresAt->setTimezone('Asia/Jakarta')->format('H:i').' WIB.'
            );

            return $registration->fresh(['event.venue', 'members', 'user']);
        });
    }

    /**
     * Cancel a participant registration and calculate automatic snapshot refund.
     */
    public function cancelRegistration(User $actor, EventRegistration $registration, ?string $reason = null): EventRegistration
    {
        $registration->loadMissing(['event.venue', 'user']);
        $event = $registration->event;

        $isOwner = $registration->user_id === $actor->id;
        $isVenueManager = $event->venue->owner_id === $actor->id;

        if (! $isOwner && ! $isVenueManager && ! $actor->isAdmin()) {
            throw new EventDomainException('Anda tidak memiliki izin untuk membatalkan pendaftaran ini.', 403, 'FORBIDDEN_ACCESS');
        }

        if (in_array($event->status, [Event::STATUS_ONGOING, Event::STATUS_COMPLETED], true)) {
            throw new EventDomainException(
                'Pendaftaran tidak dapat dibatalkan karena event sudah berjalan atau selesai.',
                409,
                'CANCEL_NOT_PERMITTED'
            );
        }

        if (! in_array($registration->status, [EventRegistration::STATUS_PENDING_PAYMENT, EventRegistration::STATUS_CONFIRMED], true)) {
            throw new EventDomainException(
                "Pendaftaran dengan status {$registration->status} tidak dapat dibatalkan.",
                409,
                'CANCEL_NOT_PERMITTED'
            );
        }

        return DB::transaction(function () use ($registration, $event, $reason) {
            $refundAmount = 0.0;
            $refundStatus = EventRegistration::REFUND_NONE;

            if ($registration->status === EventRegistration::STATUS_CONFIRMED
                && ! $event->is_free
                && (float) $registration->fee_amount > 0
                && $event->is_refundable
            ) {
                $hoursUntilStart = Carbon::now()->diffInHours($event->start_at, false);

                if ($hoursUntilStart >= $registration->cancel_free_hours_snapshot) {
                    $refundAmount = round(((float) $registration->fee_amount * $registration->cancel_refund_percent_snapshot) / 100, 2);
                    if ($refundAmount > 0) {
                        $refundStatus = EventRegistration::REFUND_PENDING;
                    }
                }
            }

            $registration->update([
                'status' => EventRegistration::STATUS_CANCELLED,
                'cancelled_at' => Carbon::now(),
                'cancellation_reason' => $reason ?: 'Dibatalkan oleh peserta.',
                'refund_amount' => $refundAmount,
                'refund_status' => $refundStatus,
            ]);

            $registration->payments()
                ->where('status', EventPayment::STATUS_PENDING)
                ->update(['status' => EventPayment::STATUS_CANCEL]);

            if ($registration->user) {
                $msg = $refundAmount > 0
                    ? "Pendaftaran {$registration->registration_code} dibatalkan. Dana refund sebesar Rp ".number_format($refundAmount, 0, ',', '.').' sedang diproses pengelola.'
                    : "Pendaftaran {$registration->registration_code} pada event '{$event->title}' telah dibatalkan.";

                $this->notificationService->send($registration->user, 'event_registration_cancelled', 'Pendaftaran Event Dibatalkan', $msg);
            }

            return $registration->fresh(['event.venue', 'members', 'payments']);
        });
    }

    /**
     * Pengelola / Admin marks a PENDING_REFUND registration as REFUNDED.
     */
    public function markRefunded(User $actor, EventRegistration $registration, ?string $reference = null): EventRegistration
    {
        $registration->loadMissing(['event.venue', 'user']);
        $this->assertCanManageEvent($actor, $registration->event);

        if ($registration->refund_status !== EventRegistration::REFUND_PENDING) {
            throw new EventDomainException(
                'Pendaftaran ini tidak memiliki antrean refund (status refund: '.$registration->refund_status.').',
                409,
                'REFUND_NOT_PENDING'
            );
        }

        $registration->update([
            'refund_status' => EventRegistration::REFUND_COMPLETED,
            'refunded_at' => Carbon::now(),
            'refund_reference' => $reference,
        ]);

        if ($registration->user) {
            $this->notificationService->send(
                $registration->user,
                'event_refund_completed',
                'Refund Biaya Event Selesai Ditransfer',
                'Pengembalian dana sebesar Rp '.number_format((float) $registration->refund_amount, 0, ',', '.')." untuk {$registration->registration_code} telah diselesaikan.".($reference ? " Ref: {$reference}" : '')
            );
        }

        return $registration->fresh(['event.venue', 'user']);
    }

    /**
     * Create a manual match inside an Event.
     */
    public function createMatch(User $actor, Event $event, array $data): EventMatch
    {
        $this->assertCanManageEvent($actor, $event);

        $participantAId = $data['participant_a_id'] ?? null;
        $participantBId = $data['participant_b_id'] ?? null;

        if ($participantAId && $participantBId && (int) $participantAId === (int) $participantBId) {
            throw new EventDomainException('Peserta A dan Peserta B tidak boleh sama.', 422, 'SAME_PARTICIPANT');
        }

        $nextNumber = ($event->matches()->max('match_number') ?? 0) + 1;

        return EventMatch::create([
            'event_id' => $event->id,
            'court_id' => $data['court_id'] ?? $event->courtSchedules()->first()?->court_id,
            'round_name' => $data['round_name'] ?? 'Babak Penyisihan',
            'round_order' => (int) ($data['round_order'] ?? 1),
            'match_number' => (int) ($data['match_number'] ?? $nextNumber),
            'participant_a_id' => $participantAId,
            'participant_b_id' => $participantBId,
            'scheduled_at' => isset($data['scheduled_at']) ? Carbon::parse($data['scheduled_at'])->utc() : null,
            'status' => EventMatch::STATUS_SCHEDULED,
            'notes' => $data['notes'] ?? null,
        ])->load(['court', 'participantA', 'participantB']);
    }

    /**
     * Auto-generate initial matches from CONFIRMED participants.
     */
    public function generateMatches(User $actor, Event $event): array
    {
        $this->assertCanManageEvent($actor, $event);

        $participants = $event->confirmedRegistrations()->orderBy('registered_at')->get();

        if ($participants->count() < 2) {
            throw new EventDomainException(
                'Minimal 2 peserta terkonfirmasi diperlukan untuk membuat jadwal pertandingan otomatis.',
                409,
                'INSUFFICIENT_PARTICIPANTS'
            );
        }

        return DB::transaction(function () use ($event, $participants) {
            $defaultCourtId = $event->courtSchedules()->first()?->court_id;
            $baseTime = $event->start_at ? $event->start_at->copy() : Carbon::now()->addDay();
            $created = [];
            $matchNum = ($event->matches()->max('match_number') ?? 0) + 1;

            if ($event->competition_format === Event::FORMAT_ROUND_ROBIN) {
                $list = $participants->values();
                $n = $list->count();
                for ($i = 0; $i < $n; $i++) {
                    for ($j = $i + 1; $j < $n; $j++) {
                        $created[] = EventMatch::create([
                            'event_id' => $event->id,
                            'court_id' => $defaultCourtId,
                            'round_name' => 'Fase Liga',
                            'round_order' => 1,
                            'match_number' => $matchNum++,
                            'participant_a_id' => $list[$i]->id,
                            'participant_b_id' => $list[$j]->id,
                            'scheduled_at' => $baseTime->copy()->addMinutes(45 * (count($created))),
                            'status' => EventMatch::STATUS_SCHEDULED,
                        ]);
                    }
                }
            } else {
                // Knockout / Group Knockout / Single Match initial pairing
                $shuffled = $participants->values();
                $roundName = match (true) {
                    $shuffled->count() <= 2 => 'Final',
                    $shuffled->count() <= 4 => 'Semifinal',
                    $shuffled->count() <= 8 => 'Perempat Final',
                    default => 'Babak Penyisihan',
                };

                for ($i = 0; $i < $shuffled->count(); $i += 2) {
                    $pA = $shuffled[$i];
                    $pB = $shuffled[$i + 1] ?? null;

                    $created[] = EventMatch::create([
                        'event_id' => $event->id,
                        'court_id' => $defaultCourtId,
                        'round_name' => $roundName,
                        'round_order' => 1,
                        'match_number' => $matchNum++,
                        'participant_a_id' => $pA->id,
                        'participant_b_id' => $pB?->id,
                        'scheduled_at' => $baseTime->copy()->addMinutes(45 * (count($created))),
                        'status' => $pB ? EventMatch::STATUS_SCHEDULED : EventMatch::STATUS_WALKOVER,
                        'winner_id' => $pB ? null : $pA->id,
                        'notes' => $pB ? null : 'Bye otomatis ke babak berikutnya',
                    ]);
                }
            }

            return $created;
        });
    }

    /**
     * Update match schedule, status, score, and winner.
     */
    public function updateMatchResult(User $actor, EventMatch $match, array $data): EventMatch
    {
        $match->loadMissing('event.venue');
        $this->assertCanManageEvent($actor, $match->event);

        $scoreA = array_key_exists('score_a', $data) ? $data['score_a'] : $match->score_a;
        $scoreB = array_key_exists('score_b', $data) ? $data['score_b'] : $match->score_b;
        $status = $data['status'] ?? $match->status;
        $winnerId = array_key_exists('winner_id', $data) ? $data['winner_id'] : $match->winner_id;

        // Auto-infer winner when FINISHED and winner_id not explicitly passed
        if ($status === EventMatch::STATUS_FINISHED && $winnerId === null && $scoreA !== null && $scoreB !== null) {
            if ((int) $scoreA > (int) $scoreB) {
                $winnerId = $match->participant_a_id;
            } elseif ((int) $scoreB > (int) $scoreA) {
                $winnerId = $match->participant_b_id;
            }
        }

        $match->update([
            'court_id' => array_key_exists('court_id', $data) ? $data['court_id'] : $match->court_id,
            'round_name' => $data['round_name'] ?? $match->round_name,
            'round_order' => isset($data['round_order']) ? (int) $data['round_order'] : $match->round_order,
            'participant_a_id' => array_key_exists('participant_a_id', $data) ? $data['participant_a_id'] : $match->participant_a_id,
            'participant_b_id' => array_key_exists('participant_b_id', $data) ? $data['participant_b_id'] : $match->participant_b_id,
            'scheduled_at' => array_key_exists('scheduled_at', $data)
                ? ($data['scheduled_at'] ? Carbon::parse($data['scheduled_at'])->utc() : null)
                : $match->scheduled_at,
            'score_a' => $scoreA !== null ? (int) $scoreA : null,
            'score_b' => $scoreB !== null ? (int) $scoreB : null,
            'score_detail' => array_key_exists('score_detail', $data) ? $data['score_detail'] : $match->score_detail,
            'winner_id' => $winnerId,
            'status' => $status,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $match->notes,
        ]);

        return $match->fresh(['court', 'participantA', 'participantB', 'winner']);
    }

    /**
     * Delete a match.
     */
    public function deleteMatch(User $actor, EventMatch $match): void
    {
        $match->loadMissing('event.venue');
        $this->assertCanManageEvent($actor, $match->event);
        $match->delete();
    }

    /**
     * Compute standings (league table) and knockout rounds/champion for Results tab.
     */
    public function getStandings(Event $event): array
    {
        $participants = $event->confirmedRegistrations()->get()->keyBy('id');
        $matches = $event->matches()->with(['participantA', 'participantB', 'winner', 'court'])->get();

        $table = [];
        foreach ($participants as $id => $reg) {
            $table[$id] = [
                'registration_id' => $id,
                'registration_code' => $reg->registration_code,
                'participant_name' => $reg->participant_name,
                'group_name' => $reg->group_name,
                'played' => 0,
                'won' => 0,
                'drawn' => 0,
                'lost' => 0,
                'score_for' => 0,
                'score_against' => 0,
                'score_diff' => 0,
                'points' => 0,
            ];
        }

        foreach ($matches as $m) {
            if (! in_array($m->status, [EventMatch::STATUS_FINISHED, EventMatch::STATUS_WALKOVER], true)) {
                continue;
            }
            if (! $m->participant_a_id || ! $m->participant_b_id) {
                continue;
            }
            if (! isset($table[$m->participant_a_id]) || ! isset($table[$m->participant_b_id])) {
                continue;
            }

            $sA = (int) ($m->score_a ?? 0);
            $sB = (int) ($m->score_b ?? 0);

            $table[$m->participant_a_id]['played']++;
            $table[$m->participant_b_id]['played']++;
            $table[$m->participant_a_id]['score_for'] += $sA;
            $table[$m->participant_a_id]['score_against'] += $sB;
            $table[$m->participant_b_id]['score_for'] += $sB;
            $table[$m->participant_b_id]['score_against'] += $sA;

            if ($m->winner_id === $m->participant_a_id || ($m->winner_id === null && $sA > $sB)) {
                $table[$m->participant_a_id]['won']++;
                $table[$m->participant_a_id]['points'] += 3;
                $table[$m->participant_b_id]['lost']++;
            } elseif ($m->winner_id === $m->participant_b_id || ($m->winner_id === null && $sB > $sA)) {
                $table[$m->participant_b_id]['won']++;
                $table[$m->participant_b_id]['points'] += 3;
                $table[$m->participant_a_id]['lost']++;
            } else {
                $table[$m->participant_a_id]['drawn']++;
                $table[$m->participant_b_id]['drawn']++;
                $table[$m->participant_a_id]['points'] += 1;
                $table[$m->participant_b_id]['points'] += 1;
            }
        }

        foreach ($table as &$row) {
            $row['score_diff'] = $row['score_for'] - $row['score_against'];
        }
        unset($row);

        $standings = array_values($table);
        usort($standings, function ($a, $b) {
            return [$b['points'], $b['score_diff'], $b['score_for']]
                <=> [$a['points'], $a['score_diff'], $a['score_for']];
        });

        // Group matches by round for bracket/progression view
        $rounds = $matches->groupBy('round_order')->map(function ($group) {
            return [
                'round_order' => $group->first()->round_order,
                'round_name' => $group->first()->round_name,
                'matches' => $group->values(),
            ];
        })->values();

        // Detect champion from highest round finished match (e.g. Final) or top of league when COMPLETED
        $champion = null;
        $finalMatch = $matches->filter(fn ($m) => in_array($m->status, [EventMatch::STATUS_FINISHED, EventMatch::STATUS_WALKOVER], true) && $m->winner_id)
            ->sortByDesc('round_order')
            ->first();

        if ($event->competition_format === Event::FORMAT_ROUND_ROBIN && $event->status === Event::STATUS_COMPLETED && ! empty($standings)) {
            $champion = [
                'registration_id' => $standings[0]['registration_id'],
                'participant_name' => $standings[0]['participant_name'],
            ];
        } elseif ($finalMatch && (str_contains(strtolower($finalMatch->round_name), 'final') && ! str_contains(strtolower($finalMatch->round_name), 'semi') && ! str_contains(strtolower($finalMatch->round_name), 'perempat'))) {
            $champion = [
                'registration_id' => $finalMatch->winner_id,
                'participant_name' => $finalMatch->winner?->participant_name,
            ];
        }

        return [
            'format' => $event->competition_format,
            'standings' => $standings,
            'rounds' => $rounds,
            'champion' => $champion,
        ];
    }

    protected function assertCanManageEvent(User $actor, Event $event): void
    {
        $event->loadMissing('venue');
        if ($event->venue->owner_id !== $actor->id && ! $actor->isAdmin()) {
            throw new EventDomainException('Anda tidak memiliki wewenang untuk mengelola event ini.', 403, 'FORBIDDEN_ACCESS');
        }
    }

    protected function validateCourtsBelongToVenue(Venue $venue, array $schedules): void
    {
        $courtIds = array_values(array_unique(array_map(fn ($s) => (int) $s['court_id'], $schedules)));
        $validCount = Court::where('venue_id', $venue->id)->whereIn('id', $courtIds)->count();

        if ($validCount !== count($courtIds)) {
            throw new EventDomainException(
                'Satu atau lebih lapangan yang dipilih tidak termasuk dalam venue tersebut.',
                422,
                'INVALID_COURT_OWNERSHIP'
            );
        }
    }

    protected function computeEventWindow(array $schedules, array $data): array
    {
        $starts = array_map(fn ($s) => Carbon::parse($s['start_at'])->utc(), $schedules);
        $ends = array_map(fn ($s) => Carbon::parse($s['end_at'])->utc(), $schedules);

        usort($starts, fn ($a, $b) => $a <=> $b);
        usort($ends, fn ($a, $b) => $b <=> $a);

        $startAt = isset($data['start_at']) ? Carbon::parse($data['start_at'])->utc() : $starts[0];
        $endAt = isset($data['end_at']) ? Carbon::parse($data['end_at'])->utc() : $ends[0];

        return [$startAt, $endAt];
    }

    protected function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'event';
        $slug = $base;
        $counter = 1;

        while (Event::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
