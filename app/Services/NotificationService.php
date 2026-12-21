<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\VenueReview;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Send notification when booking is created (pending payment).
     */
    public function notifyBookingCreated(Booking $booking): void
    {
        $user = $booking->user;
        $venue = $booking->court->venue;
        $owner = $venue->owner;

        // Log for customer
        $this->createLog(
            userId: $user->id,
            type: 'booking_created',
            title: "Booking Baru Dibuat: {$booking->code}",
            message: "Booking Anda untuk {$booking->court->name} di {$venue->name} telah dibuat. Silakan lakukan pembayaran DP sebesar Rp ".number_format($booking->dp_amount, 0, ',', '.').' sebelum '.Carbon::parse($booking->expires_at)->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB.',
            actionUrl: "/booking/{$booking->id}"
        );

        // Log for venue owner
        if ($owner) {
            $this->createLog(
                userId: $owner->id,
                type: 'pengelola_new_booking',
                title: "Pemesanan Baru: {$booking->code}",
                message: "Pelanggan {$user->name} membuat pemesanan di lapangan {$booking->court->name}. Menunggu pembayaran DP.",
                actionUrl: '/dashboard/pengelola'
            );
        }
    }

    /**
     * Send notification when payment settlement is received.
     */
    public function notifyPaymentSuccess(Booking $booking): void
    {
        $user = $booking->user;
        $venue = $booking->court->venue;
        $owner = $venue->owner;

        // Customer
        $this->createLog(
            userId: $user->id,
            type: 'payment_success',
            title: "Pembayaran Berhasil! Booking Terkonfirmasi: {$booking->code}",
            message: 'Pembayaran DP sebesar Rp '.number_format($booking->dp_amount, 0, ',', '.').' telah kami terima. Jadwal lapangan Anda telah terkonfirmasi.',
            actionUrl: "/booking/{$booking->id}"
        );

        // Pengelola
        if ($owner) {
            $this->createLog(
                userId: $owner->id,
                type: 'payment_settlement_pengelola',
                title: "DP Diterima: {$booking->code}",
                message: 'Pembayaran DP Rp '.number_format($booking->dp_amount, 0, ',', '.')." untuk pemesanan {$booking->code} ({$booking->court->name}) telah lunas/settled.",
                actionUrl: '/dashboard/pengelola'
            );
        }
    }

    /**
     * Send notification when the remaining balance (pelunasan sisa DP) is settled.
     */
    public function notifySettlementSuccess(Booking $booking, float $amount): void
    {
        $booking->loadMissing(['user', 'court.venue.owner']);
        $owner = $booking->court->venue->owner;

        $this->createLog(
            userId: $booking->user_id,
            type: 'settlement_success',
            title: "Pelunasan Berhasil: {$booking->code}",
            message: 'Pelunasan sisa tagihan sebesar Rp '.number_format($amount, 0, ',', '.').' telah kami terima. Booking Anda kini berstatus LUNAS.'
        );

        if ($owner) {
            $this->createLog(
                userId: $owner->id,
                type: 'settlement_pengelola',
                title: "Pelunasan Diterima: {$booking->code}",
                message: 'Pelanggan telah melunasi sisa tagihan Rp '.number_format($amount, 0, ',', '.')." untuk pemesanan {$booking->code} ({$booking->court->name})."
            );
        }
    }

    /**
     * Send notification when booking expired without payment.
     */
    public function notifyBookingExpired(Booking $booking): void
    {
        $this->createLog(
            userId: $booking->user_id,
            type: 'booking_expired',
            title: "Booking Kedaluwarsa: {$booking->code}",
            message: "Batas waktu pembayaran DP untuk booking {$booking->code} telah habis. Slot telah dilepaskan kembali ke publik.",
            actionUrl: '/my-bookings'
        );
    }

    /**
     * Send notification when booking is cancelled.
     */
    public function notifyBookingCancelled(Booking $booking): void
    {
        $msg = "Booking {$booking->code} telah dibatalkan.";
        if ($booking->refund_amount > 0) {
            $msg .= ' Pengembalian dana (refund) sebesar Rp '.number_format($booking->refund_amount, 0, ',', '.').' diproses sesuai kebijakan venue.';
        } else {
            $msg .= ' Tidak ada pengembalian dana berdasarkan ketentuan batas waktu pembatalan.';
        }

        $this->createLog(
            userId: $booking->user_id,
            type: 'booking_cancelled',
            title: "Booking Dibatalkan: {$booking->code}",
            message: $msg,
            actionUrl: '/my-bookings'
        );
    }

    /**
     * Send notification to Host when a new participant requests to join a sparring post.
     */
    public function notifySparringJoinRequested(SparringPost $post, SparringParticipant $participant): void
    {
        $this->createLog(
            userId: $post->host_user_id,
            type: 'sparring_join_requested',
            title: "Permintaan Join Sparring: {$post->title}",
            message: "{$participant->participant_name} ({$participant->contact_phone}) mengajukan bergabung ke undangan sparring \"{$post->title}\". Silakan tinjau dan setujui/tolak permintaan tersebut."
        );
    }

    /**
     * Send notification to Participant when Host accepts or rejects their join request.
     */
    public function notifySparringParticipantDecided(SparringPost $post, SparringParticipant $participant): void
    {
        $isAccepted = $participant->status === SparringParticipant::STATUS_ACCEPTED;
        $statusLabel = $isAccepted ? 'DITERIMA' : 'DITOLAK';

        $this->createLog(
            userId: $participant->user_id,
            type: $isAccepted ? 'sparring_join_accepted' : 'sparring_join_rejected',
            title: "Pengajuan Sparring {$statusLabel}: {$post->title}",
            message: $isAccepted
                ? "Selamat! Permintaan Anda ({$participant->participant_name}) untuk bergabung pada sparring \"{$post->title}\" telah DITERIMA oleh Host."
                : "Mohon maaf, permintaan Anda ({$participant->participant_name}) untuk bergabung pada sparring \"{$post->title}\" belum dapat diterima oleh Host."
        );
    }

    /**
     * Send notification to Sparring participants when parent booking is cancelled.
     */
    public function notifySparringCancelled(SparringPost $post, SparringParticipant $participant): void
    {
        $this->createLog(
            userId: $participant->user_id,
            type: 'sparring_cancelled',
            title: "Sparring Dibatalkan: {$post->title}",
            message: "Undangan sparring \"{$post->title}\" otomatis dibatalkan karena jadwal booking lapangan induk telah dibatalkan oleh pemilik booking."
        );
    }

    /**
     * Send notification to venue owner when a customer submits a verified review.
     */
    public function notifyVenueReviewed(VenueReview $review): void
    {
        $review->loadMissing(['user', 'venue.owner', 'court']);
        $owner = $review->venue?->owner;

        if ($owner) {
            $this->createLog(
                userId: $owner->id,
                type: 'venue_review_received',
                title: "Ulasan Baru ({$review->rating}/5) di {$review->venue->name}",
                message: "{$review->user->name} memberikan rating {$review->rating}/5 untuk {$review->court->name}: \"{$review->comment}\".",
                actionUrl: "/venues/{$review->venue_id}#reviews"
            );
        }
    }

    /**
     * Send notification to customer when the venue owner replies to their review.
     */
    public function notifyReviewReplied(VenueReview $review): void
    {
        $review->loadMissing(['venue']);

        $this->createLog(
            userId: $review->user_id,
            type: 'venue_review_replied',
            title: "Balasan Pengelola: {$review->venue->name}",
            message: "Pengelola {$review->venue->name} membalas ulasan Anda: \"{$review->owner_reply}\".",
            actionUrl: "/venues/{$review->venue_id}#reviews"
        );
    }

    /**
     * Store record in notifications_log and log to system logger.
     */
    protected function createLog(
        int $userId,
        string $type,
        string $title,
        string $message,
        string $channel = 'email',
        ?string $actionUrl = null
    ): NotificationLog {
        Log::info("[Notification] [{$channel}] [User {$userId}] {$title}: {$message}");

        return NotificationLog::create([
            'user_id' => $userId,
            'channel' => $channel,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'status' => 'sent',
            'sent_at' => Carbon::now(),
        ]);
    }
}
