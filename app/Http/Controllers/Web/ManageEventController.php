<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventMatch;
use App\Models\EventPayment;
use App\Models\EventRegistration;
use App\Models\Venue;
use App\Services\EventService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ManageEventController extends Controller
{
    public function __construct(
        protected EventService $eventService
    ) {}

    /**
     * Pengelola Event Management Dashboard (/dashboard/pengelola/events).
     */
    public function index(): View
    {
        $user = Auth::user();
        $venuesQuery = Venue::with('courts');
        if (! $user->isAdmin()) {
            $venuesQuery->where('owner_id', $user->id);
        }
        $venues = $venuesQuery->get();

        $eventsQuery = Event::with(['venue', 'courtSchedules.court'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->latest();

        if (! $user->isAdmin()) {
            $eventsQuery->whereHas('venue', fn ($q) => $q->where('owner_id', $user->id));
        }

        $events = $eventsQuery->get();
        $eventIds = $events->pluck('id');

        $totalEvents = $events->count();
        $activeEvents = $events->whereIn('status', [Event::STATUS_OPEN, Event::STATUS_ONGOING])->count();
        $totalParticipants = EventRegistration::whereIn('event_id', $eventIds)
            ->where('status', EventRegistration::STATUS_CONFIRMED)
            ->count();
        $eventRevenue = EventPayment::whereHas('registration', fn ($q) => $q->whereIn('event_id', $eventIds))
            ->where('status', EventPayment::STATUS_SETTLEMENT)
            ->sum('amount');

        return view('dashboard.pengelola-events', compact(
            'venues',
            'events',
            'totalEvents',
            'activeEvents',
            'totalParticipants',
            'eventRevenue'
        ));
    }

    /**
     * Store new Event (DRAFT or PENDING_REVIEW).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'venue_id' => ['required', 'integer', 'exists:venues,id'],
            'title' => ['required', 'string', 'max:255'],
            'sport_type' => ['required', 'string', 'max:50'],
            'event_type' => ['required', 'string', 'in:tournament,league,competition,sparring,coaching_clinic'],
            'competition_format' => ['required', 'string', 'in:knockout,round_robin,group_knockout,single_match'],
            'participant_type' => ['required', 'string', 'in:individual,team'],
            'min_team_members' => ['nullable', 'integer', 'min:1', 'max:30'],
            'max_team_members' => ['nullable', 'integer', 'min:1', 'max:30'],
            'description' => ['required', 'string'],
            'rules' => ['nullable', 'string'],
            'prize_info' => ['nullable', 'string'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'is_free' => ['nullable', 'boolean'],
            'registration_fee' => ['nullable', 'numeric', 'min:0'],
            'is_refundable' => ['nullable', 'boolean'],
            'cancel_free_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'cancel_refund_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_participants' => ['required', 'integer', 'min:2', 'max:512'],
            'registration_close_at' => ['required', 'date'],
            'action_status' => ['nullable', 'string', 'in:DRAFT,PENDING_REVIEW'],
            'court_schedules' => ['required', 'array', 'min:1'],
            'court_schedules.*.court_id' => ['required', 'integer', 'exists:courts,id'],
            'court_schedules.*.start_at' => ['required', 'date'],
            'court_schedules.*.end_at' => ['required', 'date', 'after:court_schedules.*.start_at'],
            'court_schedules.*.session_label' => ['nullable', 'string', 'max:100'],
        ]);

        if ($request->hasFile('banner')) {
            $path = $request->file('banner')->store('events', 'public');
            $validated['banner_url'] = '/storage/'.$path;
        }

        $validated['is_free'] = $request->boolean('is_free');
        $validated['is_refundable'] = $request->boolean('is_refundable', true);
        $validated['status'] = $request->input('action_status', Event::STATUS_PENDING_REVIEW);

        // Parse Asia/Jakarta local datetime inputs from HTML datetime-local into UTC via EventService
        $validated['registration_close_at'] = Carbon::parse($validated['registration_close_at'], 'Asia/Jakarta')->utc();
        foreach ($validated['court_schedules'] as &$sched) {
            $sched['start_at'] = Carbon::parse($sched['start_at'], 'Asia/Jakarta')->utc();
            $sched['end_at'] = Carbon::parse($sched['end_at'], 'Asia/Jakarta')->utc();
        }
        unset($sched);

        try {
            $event = $this->eventService->createEvent(Auth::user(), $validated);

            $msg = $event->status === Event::STATUS_PENDING_REVIEW
                ? "Event '{$event->title}' berhasil dibuat & diajukan untuk persetujuan Admin!"
                : "Draf event '{$event->title}' berhasil disimpan.";

            return redirect()->route('pengelola.events.manage', $event->id)->with('success', $msg);
        } catch (EventDomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Committee Panel for a specific Event (/dashboard/pengelola/events/{id}).
     */
    public function manage(int $id): View
    {
        $user = Auth::user();
        $event = Event::with([
            'venue.courts',
            'courtSchedules.court',
            'registrations.members',
            'registrations.user',
            'registrations.latestPayment',
            'matches.court',
            'matches.participantA',
            'matches.participantB',
            'matches.winner',
        ])->findOrFail($id);

        if ($event->venue->owner_id !== $user->id && ! $user->isAdmin()) {
            abort(403, 'Anda tidak berwenang mengelola event ini.');
        }

        $this->eventService->expireStaleRegistrations($event->id);
        $event->refresh()->load([
            'venue.courts',
            'courtSchedules.court',
            'registrations.members',
            'registrations.user',
            'registrations.latestPayment',
            'matches.court',
            'matches.participantA',
            'matches.participantB',
            'matches.winner',
        ]);

        $confirmedParticipants = $event->registrations->where('status', EventRegistration::STATUS_CONFIRMED)->values();
        $pendingRefunds = $event->registrations->where('refund_status', EventRegistration::REFUND_PENDING)->values();
        $standingsData = $this->eventService->getStandings($event);

        return view('dashboard.pengelola-event-manage', compact(
            'event',
            'confirmedParticipants',
            'pendingRefunds',
            'standingsData'
        ));
    }

    /**
     * Submit DRAFT or REJECTED event for Admin Review.
     */
    public function submitReview(int $id): RedirectResponse
    {
        $event = Event::with('venue')->findOrFail($id);

        try {
            $this->eventService->submitForReview(Auth::user(), $event);

            return back()->with('success', 'Event berhasil diajukan ke Admin Platform untuk peninjauan & persetujuan.');
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Update operational status (REGISTRATION_CLOSED, ONGOING, COMPLETED, CANCELLED).
     */
    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $event = Event::with('venue')->findOrFail($id);
        $request->validate([
            'status' => ['required', 'string', 'in:OPEN,REGISTRATION_CLOSED,ONGOING,COMPLETED,CANCELLED'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $updated = $this->eventService->updateOperationalStatus(
                Auth::user(),
                $event,
                $request->input('status'),
                $request->input('reason')
            );

            return back()->with('success', "Status event berhasil diperbarui menjadi {$updated->status_label}.");
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Mark PENDING_REFUND registration as REFUNDED.
     */
    public function markRefunded(Request $request, int $registrationId): RedirectResponse
    {
        $registration = EventRegistration::with('event.venue')->findOrFail($registrationId);

        $request->validate([
            'refund_reference' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $this->eventService->markRefunded(Auth::user(), $registration, $request->input('refund_reference'));

            return back()->with('success', "Refund untuk {$registration->registration_code} berhasil ditandai selesai (REFUNDED).");
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Create manual match.
     */
    public function storeMatch(Request $request, int $id): RedirectResponse
    {
        $event = Event::with('venue')->findOrFail($id);
        $validated = $request->validate([
            'court_id' => ['nullable', 'integer', 'exists:courts,id'],
            'round_name' => ['required', 'string', 'max:100'],
            'round_order' => ['required', 'integer', 'min:1'],
            'participant_a_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'participant_b_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'scheduled_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($validated['scheduled_at'])) {
            $validated['scheduled_at'] = Carbon::parse($validated['scheduled_at'], 'Asia/Jakarta')->utc();
        }

        try {
            $this->eventService->createMatch(Auth::user(), $event, $validated);

            return back()->with('success', 'Jadwal pertandingan berhasil ditambahkan.');
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Auto-generate matches from confirmed participants.
     */
    public function generateMatches(int $id): RedirectResponse
    {
        $event = Event::with('venue')->findOrFail($id);

        try {
            $matches = $this->eventService->generateMatches(Auth::user(), $event);

            return back()->with('success', count($matches).' jadwal pertandingan berhasil digenerate otomatis.');
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Update match score / status.
     */
    public function updateMatch(Request $request, int $matchId): RedirectResponse
    {
        $match = EventMatch::with('event.venue')->findOrFail($matchId);

        $validated = $request->validate([
            'score_a' => ['nullable', 'integer', 'min:0'],
            'score_b' => ['nullable', 'integer', 'min:0'],
            'score_detail' => ['nullable', 'string', 'max:100'],
            'status' => ['required', 'string', 'in:SCHEDULED,LIVE,FINISHED,WALKOVER,POSTPONED'],
            'winner_id' => ['nullable', 'integer', 'exists:event_registrations,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->eventService->updateMatchResult(Auth::user(), $match, $validated);

            return back()->with('success', 'Hasil pertandingan berhasil disimpan.');
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Delete match.
     */
    public function destroyMatch(int $matchId): RedirectResponse
    {
        $match = EventMatch::with('event.venue')->findOrFail($matchId);

        try {
            $this->eventService->deleteMatch(Auth::user(), $match);

            return back()->with('success', 'Pertandingan berhasil dihapus.');
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
