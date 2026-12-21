<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\VenueReview;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class VenueReviewController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Customer submits a verified review for a COMPLETED booking.
     */
    public function store(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $booking = Booking::with('court.venue')->findOrFail($id);

        if ($booking->user_id !== $user->id) {
            abort(403, 'Anda hanya dapat memberikan ulasan pada transaksi booking milik Anda sendiri.');
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        if ($booking->status !== Booking::STATUS_COMPLETED) {
            return back()->with('error', 'Ulasan hanya dapat diberikan setelah jadwal bermain selesai (COMPLETED).');
        }

        $review = DB::transaction(function () use ($booking, $user, $validated) {
            Booking::where('id', $booking->id)->lockForUpdate()->first();

            if (VenueReview::where('booking_id', $booking->id)->exists()) {
                return null;
            }

            return VenueReview::create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'venue_id' => $booking->court->venue_id,
                'court_id' => $booking->court_id,
                'rating' => (int) $validated['rating'],
                'comment' => trim($validated['comment']),
                'is_visible' => true,
            ]);
        });

        if (! $review) {
            return back()->with('error', 'Transaksi booking ini sudah pernah diberikan ulasan.');
        }

        $review->load(['user', 'court', 'venue.owner']);
        $this->notificationService->notifyVenueReviewed($review);

        return back()->with('success', 'Terima kasih! Rating dan ulasan terverifikasi Anda berhasil dipublikasikan.');
    }

    /**
     * Pengelola (venue owner) or Admin replies to a review.
     */
    public function reply(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $review = VenueReview::with(['venue', 'user', 'court'])->findOrFail($id);

        if ($review->venue->owner_id !== $user->id && ! $user->isAdmin()) {
            abort(403, 'Anda tidak memiliki wewenang untuk membalas ulasan pada venue ini.');
        }

        $validated = $request->validate([
            'owner_reply' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $review->update([
            'owner_reply' => trim($validated['owner_reply']),
            'replied_at' => now(),
        ]);

        $this->notificationService->notifyReviewReplied($review);

        return back()->with('success', 'Balasan resmi pengelola berhasil disimpan.');
    }

    /**
     * Admin moderation delete review.
     */
    public function destroy(int $id): RedirectResponse
    {
        $review = VenueReview::findOrFail($id);
        $review->delete();

        return back()->with('success', 'Ulasan berhasil dihapus oleh moderator admin.');
    }
}
