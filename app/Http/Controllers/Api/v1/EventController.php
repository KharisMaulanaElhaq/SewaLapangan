<?php

namespace App\Http\Controllers\Api\v1;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventMatchResource;
use App\Http\Resources\EventRegistrationResource;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventPaymentService;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class EventController extends Controller
{
    public function __construct(
        protected EventService $eventService,
        protected EventPaymentService $eventPaymentService
    ) {}

    /**
     * Public Event Catalog with filters & pagination (GET /api/v1/events).
     */
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:OPEN,REGISTRATION_CLOSED,ONGOING,COMPLETED'],
            'sport' => ['nullable', 'string', 'max:50'],
            'participant_type' => ['nullable', 'string', 'in:individual,team'],
            'is_free' => ['nullable', 'boolean'],
            'city' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'in:start_at,-start_at,created_at,-created_at,registration_fee,-registration_fee'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter pencarian event tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $this->eventService->expireStaleRegistrations();

        $query = Event::with(['venue', 'courtSchedules.court'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->whereIn('status', Event::PUBLIC_STATUSES);

        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%")
                    ->orWhereHas('venue', fn ($vq) => $vq->where('name', 'like', "%{$q}%")->orWhere('city', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('status')) {
            $status = strtoupper((string) $request->input('status'));
            if ($status === Event::STATUS_ONGOING) {
                $query->whereIn('status', [Event::STATUS_ONGOING, Event::STATUS_REGISTRATION_CLOSED]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('sport')) {
            $query->where('sport_type', $request->input('sport'));
        }

        if ($request->filled('participant_type')) {
            $query->where('participant_type', $request->input('participant_type'));
        }

        if ($request->has('is_free') && $request->input('is_free') !== null && $request->input('is_free') !== '') {
            $query->where('is_free', filter_var($request->input('is_free'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('city')) {
            $city = $request->input('city');
            $query->whereHas('venue', fn ($vq) => $vq->where('city', 'like', "%{$city}%"));
        }

        $sort = $request->input('sort', 'start_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        $perPage = min(100, max(1, (int) $request->input('per_page', 12)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => EventResource::collection($paginator->items()),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /**
     * Public Event Detail (GET /api/v1/events/{idOrSlug}).
     */
    public function show(string $idOrSlug): JsonResponse
    {
        $event = $this->findPublicEvent($idOrSlug);

        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $this->eventService->expireStaleRegistrations($event->id);
        $event->load(['venue', 'courtSchedules.court'])->loadCount(['confirmedRegistrations', 'activeRegistrations']);

        return response()->json([
            'status' => 'success',
            'data' => new EventResource($event),
        ]);
    }

    /**
     * Public Event Participants (GET /api/v1/events/{idOrSlug}/participants).
     */
    public function participants(string $idOrSlug): JsonResponse
    {
        $event = $this->findPublicEvent($idOrSlug);

        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $participants = $event->confirmedRegistrations()
            ->with('members')
            ->orderBy('registered_at')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => EventRegistrationResource::collection($participants),
            'meta' => [
                'total_confirmed' => $participants->count(),
                'max_participants' => $event->max_participants,
            ],
        ]);
    }

    /**
     * Public Event Matches (GET /api/v1/events/{idOrSlug}/matches).
     */
    public function matches(Request $request, string $idOrSlug): JsonResponse
    {
        $event = $this->findPublicEvent($idOrSlug);

        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $query = $event->matches()->with(['court', 'participantA', 'participantB', 'winner']);

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }
        if ($request->filled('round')) {
            $query->where('round_name', 'like', '%'.$request->input('round').'%');
        }

        return response()->json([
            'status' => 'success',
            'data' => EventMatchResource::collection($query->get()),
        ]);
    }

    /**
     * Public Event Standings & Bracket Progress (GET /api/v1/events/{idOrSlug}/standings).
     */
    public function standings(string $idOrSlug): JsonResponse
    {
        $event = $this->findPublicEvent($idOrSlug);

        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $data = $this->eventService->getStandings($event);

        return response()->json([
            'status' => 'success',
            'data' => [
                'format' => $data['format'],
                'champion' => $data['champion'],
                'standings' => $data['standings'],
                'rounds' => $data['rounds']->map(fn ($r) => [
                    'round_order' => $r['round_order'],
                    'round_name' => $r['round_name'],
                    'matches' => EventMatchResource::collection($r['matches']),
                ])->values(),
            ],
        ]);
    }

    /**
     * Authenticated user's Event Registrations (GET /api/v1/my-events).
     */
    public function myEvents(Request $request): JsonResponse
    {
        $this->eventService->expireStaleRegistrations();

        $registrations = EventRegistration::with(['event.venue', 'members', 'latestPayment'])
            ->where('user_id', $request->user()->id)
            ->latest('registered_at')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => EventRegistrationResource::collection($registrations),
        ]);
    }

    /**
     * Register for an Event (POST /api/v1/events/{id}/register) — Requires Login.
     */
    public function register(Request $request, int $id): JsonResponse
    {
        $event = Event::find($id);

        if (! $event || ! $event->isPublic()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        $rules = [
            'participant_name' => [$event->isTeamEvent() ? 'required' : 'nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($event->isTeamEvent()) {
            $rules['members'] = ['required', 'array', "min:{$event->min_team_members}", "max:{$event->max_team_members}"];
            $rules['members.*.member_name'] = ['required', 'string', 'max:255'];
            $rules['members.*.member_phone'] = ['nullable', 'string', 'max:30'];
            $rules['members.*.jersey_number'] = ['nullable', 'string', 'max:10'];
            $rules['members.*.role_in_team'] = ['nullable', 'string', 'in:captain,player,official'];
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pendaftaran event tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $registration = $this->eventService->registerParticipant(
                $request->user(),
                $event,
                $validator->validated()
            );

            return response()->json([
                'status' => 'success',
                'message' => $registration->status === EventRegistration::STATUS_CONFIRMED
                    ? 'Pendaftaran event berhasil dan langsung terkonfirmasi.'
                    : 'Pendaftaran event berhasil dibuat. Silakan selesaikan pembayaran dalam 30 menit.',
                'data' => new EventRegistrationResource($registration),
            ], 201)->header('Location', "/api/v1/my-events/{$registration->id}");
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    /**
     * Initiate Midtrans Snap payment for paid Event registration (POST /api/v1/event-registrations/{id}/pay).
     */
    public function pay(Request $request, int $id): JsonResponse
    {
        $registration = EventRegistration::with(['event.venue', 'user'])->find($id);

        if (! $registration) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pendaftaran event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        if ($registration->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak berwenang membayar pendaftaran ini.',
                'code' => 'FORBIDDEN_ACCESS',
            ], 403);
        }

        try {
            $payment = $this->eventPaymentService->createSnapTransaction($registration);

            return response()->json([
                'status' => 'success',
                'message' => 'Token pembayaran event Midtrans Snap berhasil diterbitkan.',
                'data' => [
                    'registration_id' => $registration->id,
                    'registration_code' => $registration->registration_code,
                    'order_id' => $payment->order_id,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'snap_token' => $payment->snap_token,
                    'redirect_url' => $payment->snap_redirect_url,
                ],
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
     * Cancel own Event registration + snapshot refund calculation (POST /api/v1/event-registrations/{id}/cancel).
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $registration = EventRegistration::with(['event.venue'])->find($id);

        if (! $registration) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data pendaftaran event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $updated = $this->eventService->cancelRegistration(
                $request->user(),
                $registration,
                $request->input('reason')
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Pendaftaran event berhasil dibatalkan.',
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

    protected function findPublicEvent(string $idOrSlug): ?Event
    {
        $query = Event::whereIn('status', Event::PUBLIC_STATUSES);

        if (ctype_digit($idOrSlug)) {
            return $query->where('id', (int) $idOrSlug)->first();
        }

        return $query->where('slug', $idOrSlug)->first();
    }
}
