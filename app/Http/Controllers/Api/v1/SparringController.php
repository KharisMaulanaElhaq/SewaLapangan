<?php

namespace App\Http\Controllers\Api\v1;

use App\Exceptions\SparringDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideSparringParticipantRequest;
use App\Http\Requests\JoinSparringRequest;
use App\Http\Requests\StoreSparringRequest;
use App\Http\Resources\SparringParticipantResource;
use App\Http\Resources\SparringPostResource;
use App\Models\Booking;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Services\SparringService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SparringController extends Controller
{
    public function __construct(
        protected SparringService $sparringService
    ) {}

    /**
     * Public catalog of open sparring / open match invitations (GET /api/v1/sparrings).
     * Filters: city, sport_type, skill_level, match_type, status, q, page, per_page.
     */
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'city' => ['nullable', 'string', 'max:100'],
            'sport_type' => ['nullable', 'string', 'in:futsal,badminton,basketball,mini_soccer,tennis'],
            'skill_level' => ['nullable', 'string', 'in:'.implode(',', SparringPost::ALLOWED_SKILL_LEVELS)],
            'match_type' => ['nullable', 'string', 'in:'.implode(',', SparringPost::ALLOWED_MATCH_TYPES)],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_merge(SparringPost::ALLOWED_STATUSES, ['ALL']))],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter filter katalog sparring tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $query = SparringPost::with([
            'host',
            'booking.court.venue',
            'booking.bookingSlots',
            'acceptedParticipants.user',
        ]);

        $statusFilter = $request->input('status', SparringPost::STATUS_OPEN);
        if ($statusFilter !== 'ALL') {
            $query->where('status', $statusFilter);
        }

        // Only display future matches when listing OPEN catalog by default
        if ($statusFilter === SparringPost::STATUS_OPEN) {
            $query->whereHas('booking', function ($bookingQuery) {
                $bookingQuery->where('status', Booking::STATUS_CONFIRMED)
                    ->whereHas('bookingSlots', function ($slotQuery) {
                        $slotQuery->where('slot_start', '>', Carbon::now());
                    });
            });
        }

        if ($request->filled('city')) {
            $city = trim((string) $request->city);
            $query->whereHas('booking.court.venue', function ($venueQuery) use ($city) {
                $venueQuery->where('city', 'like', "%{$city}%");
            });
        }

        if ($request->filled('sport_type')) {
            $sportType = $request->sport_type;
            $query->whereHas('booking.court', function ($courtQuery) use ($sportType) {
                $courtQuery->where('sport_type', $sportType);
            });
        }

        if ($request->filled('skill_level')) {
            $query->where('skill_level', $request->skill_level);
        }

        if ($request->filled('match_type')) {
            $query->where('match_type', $request->match_type);
        }

        if ($request->filled('q')) {
            $keyword = trim((string) $request->q);
            $query->where(function ($sub) use ($keyword) {
                $sub->where('title', 'like', "%{$keyword}%")
                    ->orWhere('description', 'like', "%{$keyword}%")
                    ->orWhereHas('booking.court.venue', function ($venueQuery) use ($keyword) {
                        $venueQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('city', 'like', "%{$keyword}%");
                    });
            });
        }

        $perPage = (int) $request->input('per_page', 15);
        $posts = $query->orderByDesc('created_at')->paginate($perPage)->withQueryString();

        return response()->json([
            'status' => 'success',
            'data' => SparringPostResource::collection($posts),
            'links' => [
                'first' => $posts->url(1),
                'last' => $posts->url($posts->lastPage()),
                'prev' => $posts->previousPageUrl(),
                'next' => $posts->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $posts->currentPage(),
                'per_page' => $posts->perPage(),
                'from' => $posts->firstItem(),
                'to' => $posts->lastItem(),
                'total' => $posts->total(),
                'last_page' => $posts->lastPage(),
            ],
        ]);
    }

    /**
     * Show detail of a sparring invitation (GET /api/v1/sparrings/{id}).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $post = SparringPost::with([
            'host',
            'booking.court.venue',
            'booking.bookingSlots',
            'acceptedParticipants.user',
            'acceptedParticipants.sparringPost',
            'participants.user',
            'participants.sparringPost',
        ])->find($id);

        if (! $post) {
            return response()->json([
                'status' => 'error',
                'message' => 'Undangan sparring tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => new SparringPostResource($post),
        ]);
    }

    /**
     * Create a sparring invitation from a CONFIRMED booking (POST /api/v1/bookings/{id}/sparring).
     */
    public function store(StoreSparringRequest $request, int $id): JsonResponse
    {
        $booking = Booking::with(['court.venue', 'bookingSlots'])->find($id);

        if (! $booking) {
            return response()->json([
                'status' => 'error',
                'message' => 'Transaksi booking tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $post = $this->sparringService->createSparringPost(
                booking: $booking,
                host: $request->user(),
                data: $request->validated()
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Undangan sparring berhasil dipublikasikan ke bursa publik.',
                'data' => new SparringPostResource($post),
            ], 201)->header('Location', '/api/v1/sparrings/'.$post->id);
        } catch (SparringDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getErrorCode(),
            ], $e->getHttpStatus());
        }
    }

    /**
     * Request to join an OPEN sparring post (POST /api/v1/sparrings/{id}/join).
     */
    public function join(JoinSparringRequest $request, int $id): JsonResponse
    {
        $post = SparringPost::find($id);

        if (! $post) {
            return response()->json([
                'status' => 'error',
                'message' => 'Undangan sparring tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $participant = $this->sparringService->joinSparring(
                post: $post,
                user: $request->user(),
                data: $request->validated()
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Permintaan bergabung berhasil dikirim. Menunggu konfirmasi dari Host.',
                'data' => new SparringParticipantResource($participant),
            ], 201)->header('Location', '/api/v1/sparrings/'.$post->id);
        } catch (SparringDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getErrorCode(),
            ], $e->getHttpStatus());
        }
    }

    /**
     * Host accepts or rejects a participant join request (PATCH /api/v1/sparrings/{id}/participants/{pid}).
     */
    public function decideParticipant(DecideSparringParticipantRequest $request, int $id, int $pid): JsonResponse
    {
        $post = SparringPost::find($id);
        if (! $post) {
            return response()->json([
                'status' => 'error',
                'message' => 'Undangan sparring tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $participant = SparringParticipant::find($pid);
        if (! $participant || (int) $participant->sparring_post_id !== (int) $post->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pendaftar tidak ditemukan pada undangan sparring ini.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $updated = $this->sparringService->decideParticipant(
                post: $post,
                participant: $participant,
                host: $request->user(),
                decision: $request->validated()['status']
            );

            $statusMessage = $updated->isAccepted()
                ? 'Pendaftar berhasil diterima.'
                : 'Pendaftar telah ditolak.';

            return response()->json([
                'status' => 'success',
                'message' => $statusMessage,
                'data' => new SparringParticipantResource($updated),
                'sparring' => [
                    'id' => $updated->sparringPost->id,
                    'status' => $updated->sparringPost->status,
                    'filled_slots' => (int) $updated->sparringPost->filled_slots,
                    'needed_slots' => (int) $updated->sparringPost->needed_slots,
                ],
            ]);
        } catch (SparringDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getErrorCode(),
            ], $e->getHttpStatus());
        }
    }

    /**
     * Host manually closes a sparring invitation (PATCH /api/v1/sparrings/{id}/close).
     */
    public function close(Request $request, int $id): JsonResponse
    {
        $post = SparringPost::find($id);

        if (! $post) {
            return response()->json([
                'status' => 'error',
                'message' => 'Undangan sparring tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $closed = $this->sparringService->closeSparring($post, $request->user());

            return response()->json([
                'status' => 'success',
                'message' => 'Undangan sparring berhasil ditutup.',
                'data' => new SparringPostResource($closed),
            ]);
        } catch (SparringDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getErrorCode(),
            ], $e->getHttpStatus());
        }
    }
}
