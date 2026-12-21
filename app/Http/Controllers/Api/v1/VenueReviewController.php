<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VenueReviewResource;
use App\Models\Booking;
use App\Models\Venue;
use App\Models\VenueReview;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VenueReviewController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * List visible reviews for a venue with rating summary & star distribution (GET /api/v1/venues/{id}/reviews).
     */
    public function index(Request $request, string|int $id): JsonResponse
    {
        $venue = is_numeric($id)
            ? Venue::find((int) $id)
            : Venue::where('slug', $id)->first();

        if (! $venue) {
            return response()->json([
                'status' => 'error',
                'message' => 'Venue olahraga tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'court_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter filter ulasan venue tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $baseVisible = VenueReview::where('venue_id', $venue->id)->where('is_visible', true);
        $reviewsCount = (clone $baseVisible)->count();
        $avgRating = $reviewsCount > 0 ? round((float) (clone $baseVisible)->avg('rating'), 2) : null;

        $rawCounts = (clone $baseVisible)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = [];
        for ($star = 5; $star >= 1; $star--) {
            $distribution[(string) $star] = (int) ($rawCounts[$star] ?? 0);
        }

        $query = (clone $baseVisible)->with(['user', 'court'])->latest();

        if ($request->filled('rating')) {
            $query->where('rating', (int) $request->rating);
        }

        if ($request->filled('court_id')) {
            $query->where('court_id', (int) $request->court_id);
        }

        $perPage = (int) $request->input('per_page', 15);
        $reviews = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'status' => 'success',
            'summary' => [
                'venue_id' => $venue->id,
                'avg_rating' => $avgRating,
                'reviews_count' => $reviewsCount,
                'distribution' => $distribution,
            ],
            'data' => VenueReviewResource::collection($reviews),
            'links' => [
                'first' => $reviews->url(1),
                'last' => $reviews->url($reviews->lastPage()),
                'prev' => $reviews->previousPageUrl(),
                'next' => $reviews->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $reviews->currentPage(),
                'per_page' => $reviews->perPage(),
                'from' => $reviews->firstItem(),
                'to' => $reviews->lastItem(),
                'total' => $reviews->total(),
                'last_page' => $reviews->lastPage(),
            ],
        ]);
    }

    /**
     * Submit a verified review for a COMPLETED booking (POST /api/v1/bookings/{id}/review).
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $booking = Booking::with('court.venue')->find($id);

        if (! $booking) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi booking tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        if ($booking->user_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda hanya dapat memberikan ulasan pada transaksi booking milik Anda sendiri.',
                'code' => 'FORBIDDEN_ACCESS',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data rating atau komentar ulasan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($booking->status !== Booking::STATUS_COMPLETED) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ulasan hanya dapat diberikan setelah jadwal bermain selesai (status booking COMPLETED).',
                'code' => 'REVIEW_NOT_ELIGIBLE',
            ], 409);
        }

        $review = DB::transaction(function () use ($booking, $user, $request) {
            Booking::where('id', $booking->id)->lockForUpdate()->first();

            if (VenueReview::where('booking_id', $booking->id)->exists()) {
                return null;
            }

            return VenueReview::create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'venue_id' => $booking->court->venue_id,
                'court_id' => $booking->court_id,
                'rating' => (int) $request->rating,
                'comment' => trim((string) $request->comment),
                'is_visible' => true,
            ]);
        });

        if (! $review) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi booking ini sudah pernah diberikan ulasan.',
                'code' => 'ALREADY_REVIEWED',
            ], 409);
        }

        $review->load(['user', 'court', 'venue.owner']);
        $this->notificationService->notifyVenueReviewed($review);

        return response()->json([
            'status' => 'success',
            'message' => 'Terima kasih! Ulasan terverifikasi Anda berhasil disimpan.',
            'data' => new VenueReviewResource($review),
        ], 201)->header('Location', '/api/v1/venues/'.$review->venue_id.'/reviews');
    }

    /**
     * Venue owner replies to a customer review (PATCH /api/v1/manage/reviews/{id}/reply).
     */
    public function reply(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $review = VenueReview::with(['venue', 'user', 'court'])->find($id);

        if (! $review) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data ulasan tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        if ($review->venue->owner_id !== $user->id && ! $user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki wewenang untuk membalas ulasan pada venue ini.',
                'code' => 'FORBIDDEN_ACCESS',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'owner_reply' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Isi balasan ulasan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $review->update([
            'owner_reply' => trim((string) $request->owner_reply),
            'replied_at' => now(),
        ]);

        $this->notificationService->notifyReviewReplied($review);

        return response()->json([
            'status' => 'success',
            'message' => 'Balasan resmi pengelola berhasil disimpan.',
            'data' => new VenueReviewResource($review),
        ]);
    }

    /**
     * Admin moderation to remove abusive/spam review (DELETE /api/v1/admin/reviews/{id}).
     */
    public function destroy(int $id): JsonResponse|Response
    {
        $review = VenueReview::find($id);

        if (! $review) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data ulasan tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $review->delete();

        return response()->noContent();
    }
}
