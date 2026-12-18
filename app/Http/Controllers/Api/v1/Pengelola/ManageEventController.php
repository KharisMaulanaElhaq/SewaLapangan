<?php

namespace App\Http\Controllers\Api\v1\Pengelola;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventMatchResource;
use App\Http\Resources\EventRegistrationResource;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\EventMatch;
use App\Models\EventRegistration;
use App\Services\EventService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class ManageEventController extends Controller
{
    public function __construct(
        protected EventService $eventService
    ) {}

    /**
     * List events owned by the authenticated pengelola (GET /api/v1/manage/events).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Event::with(['venue', 'courtSchedules.court'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->latest();

        if (! $user->isAdmin()) {
            $query->whereHas('venue', fn ($q) => $q->where('owner_id', $user->id));
        }

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        return response()->json([
            'status' => 'success',
            'data' => EventResource::collection($query->get()),
        ]);
    }

    /**
     * Create Event (POST /api/v1/manage/events).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'title' => ['required', 'string', 'max:255'],
            'sport_type' => ['required', 'string', 'max:50'],
            'event_type' => ['nullable', 'string', 'in:tournament,league,competition,sparring,coaching_clinic'],
            'competition_format' => ['nullable', 'string', 'in:knockout,round_robin,group_knockout,single_match'],
            'participant_type' => ['required', 'string', 'in:individual,team'],
            'min_team_members' => ['nullable', 'integer', 'min:1', 'max:30'],
            'max_team_members' => ['nullable', 'integer', 'min:1', 'max:30'],
            'description' => ['required', 'string'],
            'rules' => ['nullable', 'string'],
            'prize_info' => ['nullable', 'string'],
            'banner_url' => ['nullable', 'string', 'max:500'],
            'is_free' => ['nullable', 'boolean'],
            'registration_fee' => ['nullable', 'numeric', 'min:0'],
            'is_refundable' => ['nullable', 'boolean'],
            'cancel_free_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'cancel_refund_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_participants' => ['required', 'integer', 'min:2', 'max:512'],
            'registration_open_at' => ['nullable', 'date'],
            'registration_close_at' => ['required', 'date'],
            'status' => ['nullable', 'string', 'in:DRAFT,PENDING_REVIEW,OPEN'],
            'court_schedules' => ['required', 'array', 'min:1'],
            'court_schedules.*.court_id' => ['required', 'integer', 'exists:courts,id'],
            'court_schedules.*.start_at' => ['required', 'date'],
            'court_schedules.*.end_at' => ['required', 'date', 'after:court_schedules.*.start_at'],
            'court_schedules.*.session_label' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data event tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $event = $this->eventService->createEvent($request->user(), $validator->validated());

            return response()->json([
                'status' => 'success',
                'message' => $event->status === Event::STATUS_PENDING_REVIEW
                    ? 'Event berhasil dibuat dan diajukan untuk persetujuan Admin.'
                    : 'Event berhasil dibuat.',
                'data' => new EventResource($event),
            ], 201)->header('Location', "/api/v1/manage/events/{$event->id}");
        } catch (EventDomainException $e) {
            $payload = [
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ];
            if (! empty($e->context)) {
                $payload['details'] = $e->context;
            }

            return response()->json($payload, $e->statusCode);
        }
    }

    /**
     * Update Event (PUT /api/v1/manage/events/{id}).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'title' => ['sometimes', 'string', 'max:255'],
            'sport_type' => ['sometimes', 'string', 'max:50'],
            'event_type' => ['sometimes', 'string', 'in:tournament,league,competition,sparring,coaching_clinic'],
            'competition_format' => ['sometimes', 'string', 'in:knockout,round_robin,group_knockout,single_match'],
            'participant_type' => ['sometimes', 'string', 'in:individual,team'],
            'min_team_members' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'max_team_members' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'description' => ['sometimes', 'string'],
            'rules' => ['nullable', 'string'],
            'prize_info' => ['nullable', 'string'],
            'banner_url' => ['nullable', 'string', 'max:500'],
            'is_free' => ['sometimes', 'boolean'],
            'registration_fee' => ['sometimes', 'numeric', 'min:0'],
            'is_refundable' => ['sometimes', 'boolean'],
            'cancel_free_hours' => ['sometimes', 'integer', 'min:0', 'max:720'],
            'cancel_refund_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'max_participants' => ['sometimes', 'integer', 'min:2', 'max:512'],
            'registration_close_at' => ['sometimes', 'date'],
            'court_schedules' => ['sometimes', 'array', 'min:1'],
            'court_schedules.*.court_id' => ['required_with:court_schedules', 'integer', 'exists:courts,id'],
            'court_schedules.*.start_at' => ['required_with:court_schedules', 'date'],
            'court_schedules.*.end_at' => ['required_with:court_schedules', 'date', 'after:court_schedules.*.start_at'],
            'court_schedules.*.session_label' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pembaruan event tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->eventService->updateEvent($request->user(), $event, $validator->validated());

            return response()->json([
                'status' => 'success',
                'message' => 'Event berhasil diperbarui.',
                'data' => new EventResource($updated),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Submit DRAFT / REJECTED event for Admin approval (POST /api/v1/manage/events/{id}/submit-review).
     */
    public function submitReview(Request $request, int $id): JsonResponse
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $updated = $this->eventService->submitForReview($request->user(), $event);

            return response()->json([
                'status' => 'success',
                'message' => 'Event berhasil diajukan ke Admin untuk persetujuan.',
                'data' => new EventResource($updated),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Update operational status (PATCH /api/v1/manage/events/{id}/status).
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', 'string', 'in:PENDING_REVIEW,OPEN,REGISTRATION_CLOSED,ONGOING,COMPLETED,CANCELLED'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Status event tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->eventService->updateOperationalStatus(
                $request->user(),
                $event,
                $request->input('status'),
                $request->input('reason')
            );

            return response()->json([
                'status' => 'success',
                'message' => "Status event berhasil diubah menjadi {$updated->status}.",
                'data' => new EventResource($updated),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Delete Event (DELETE /api/v1/manage/events/{id}).
     */
    public function destroy(Request $request, int $id): JsonResponse|Response
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $this->eventService->deleteEvent($request->user(), $event);

            return response()->noContent();
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Mark a PENDING_REFUND registration as REFUNDED (PATCH /api/v1/manage/event-registrations/{id}/refund).
     */
    public function markRefunded(Request $request, int $id): JsonResponse
    {
        $registration = EventRegistration::with('event.venue')->find($id);
        if (! $registration) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pendaftaran event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'refund_reference' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Referensi refund tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->eventService->markRefunded(
                $request->user(),
                $registration,
                $request->input('refund_reference')
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Status refund peserta berhasil ditandai selesai (REFUNDED).',
                'data' => new EventRegistrationResource($updated),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Create Match (POST /api/v1/manage/events/{id}/matches).
     */
    public function storeMatch(Request $request, int $id): JsonResponse
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'court_id' => ['nullable', 'integer', 'exists:courts,id'],
            'round_name' => ['required', 'string', 'max:100'],
            'round_order' => ['nullable', 'integer', 'min:1'],
            'match_number' => ['nullable', 'integer', 'min:1'],
            'participant_a_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'participant_b_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'scheduled_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pertandingan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $match = $this->eventService->createMatch($request->user(), $event, $validator->validated());

            return response()->json([
                'status' => 'success',
                'message' => 'Jadwal pertandingan berhasil ditambahkan.',
                'data' => new EventMatchResource($match),
            ], 201);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Auto-generate matches (POST /api/v1/manage/events/{id}/matches/generate).
     */
    public function generateMatches(Request $request, int $id): JsonResponse
    {
        $event = Event::with('venue')->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $matches = $this->eventService->generateMatches($request->user(), $event);
            $eloquentMatches = (new Collection($matches))
                ->load(['court', 'participantA', 'participantB']);

            return response()->json([
                'status' => 'success',
                'message' => count($matches).' jadwal pertandingan berhasil digenerate.',
                'data' => EventMatchResource::collection($eloquentMatches),
            ], 201);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Update match score / status (PATCH /api/v1/manage/event-matches/{matchId}).
     */
    public function updateMatch(Request $request, int $matchId): JsonResponse
    {
        $match = EventMatch::with('event.venue')->find($matchId);
        if (! $match) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pertandingan tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'court_id' => ['nullable', 'integer', 'exists:courts,id'],
            'round_name' => ['sometimes', 'string', 'max:100'],
            'round_order' => ['sometimes', 'integer', 'min:1'],
            'participant_a_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'participant_b_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'scheduled_at' => ['nullable', 'date'],
            'score_a' => ['nullable', 'integer', 'min:0'],
            'score_b' => ['nullable', 'integer', 'min:0'],
            'score_detail' => ['nullable', 'string', 'max:100'],
            'winner_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'status' => ['sometimes', 'string', 'in:SCHEDULED,LIVE,FINISHED,WALKOVER,POSTPONED'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data skor pertandingan tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->eventService->updateMatchResult($request->user(), $match, $validator->validated());

            return response()->json([
                'status' => 'success',
                'message' => 'Hasil pertandingan berhasil diperbarui.',
                'data' => new EventMatchResource($updated),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Delete match (DELETE /api/v1/manage/event-matches/{matchId}).
     */
    public function destroyMatch(Request $request, int $matchId): JsonResponse|Response
    {
        $match = EventMatch::with('event.venue')->find($matchId);
        if (! $match) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pertandingan tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $this->eventService->deleteMatch($request->user(), $match);

            return response()->noContent();
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }
}
