<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Services\EventPaymentService;
use App\Services\EventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EventController extends Controller
{
    public function __construct(
        protected EventService $eventService,
        protected EventPaymentService $eventPaymentService
    ) {}

    /**
     * Public Event Catalog (/events).
     */
    public function index(Request $request): View
    {
        $this->eventService->expireStaleRegistrations();

        $query = Event::with(['venue', 'courtSchedules.court'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->whereIn('status', Event::PUBLIC_STATUSES);

        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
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
            } elseif (in_array($status, Event::PUBLIC_STATUSES, true)) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('sport')) {
            $query->where('sport_type', $request->input('sport'));
        }

        if ($request->filled('participant_type')) {
            $query->where('participant_type', $request->input('participant_type'));
        }

        if ($request->filled('pricing')) {
            if ($request->input('pricing') === 'free') {
                $query->where('is_free', true);
            } elseif ($request->input('pricing') === 'paid') {
                $query->where('is_free', false);
            }
        }

        $events = $query->orderByRaw("CASE status WHEN 'OPEN' THEN 1 WHEN 'ONGOING' THEN 2 WHEN 'REGISTRATION_CLOSED' THEN 3 ELSE 4 END")
            ->orderBy('start_at', 'asc')
            ->paginate(9)
            ->withQueryString();

        $sports = Event::whereIn('status', Event::PUBLIC_STATUSES)
            ->select('sport_type')
            ->distinct()
            ->pluck('sport_type');

        return view('events.index', compact('events', 'sports'));
    }

    /**
     * Public Event Detail with 4 tabs (?tab=info|participants|schedule|results).
     */
    public function show(Request $request, string $slug): View
    {
        $event = Event::with(['venue', 'courtSchedules.court', 'creator'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->where('slug', $slug)
            ->firstOrFail();

        // Non-public events are only viewable by their creator/venue owner or admin
        if (! $event->isPublic()) {
            $user = Auth::user();
            if (! $user || (! $user->isAdmin() && $event->venue->owner_id !== $user->id)) {
                abort(404);
            }
        }

        $this->eventService->expireStaleRegistrations($event->id);
        $event->loadCount(['confirmedRegistrations', 'activeRegistrations']);

        $activeTab = $request->input('tab', 'info');
        if (! in_array($activeTab, ['info', 'participants', 'schedule', 'results'], true)) {
            $activeTab = 'info';
        }

        $participants = $event->confirmedRegistrations()
            ->with('members')
            ->orderBy('registered_at')
            ->get();

        $matches = $event->matches()
            ->with(['court', 'participantA', 'participantB', 'winner'])
            ->get();

        $standingsData = $this->eventService->getStandings($event);

        $userRegistration = null;
        if (Auth::check()) {
            $userRegistration = EventRegistration::with(['members', 'latestPayment'])
                ->where('event_id', $event->id)
                ->where('user_id', Auth::id())
                ->whereIn('status', [EventRegistration::STATUS_CONFIRMED, EventRegistration::STATUS_PENDING_PAYMENT])
                ->first();
        }

        return view('events.show', compact(
            'event',
            'activeTab',
            'participants',
            'matches',
            'standingsData',
            'userRegistration'
        ));
    }

    /**
     * Submit Event Registration (Auth required).
     */
    public function register(Request $request, int $id): RedirectResponse
    {
        $event = Event::findOrFail($id);

        $rules = [
            'participant_name' => [$event->isTeamEvent() ? 'required' : 'nullable', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($event->isTeamEvent()) {
            $rules['members'] = ['required', 'array', "min:{$event->min_team_members}", "max:{$event->max_team_members}"];
            $rules['members.*.member_name'] = ['required', 'string', 'max:255'];
            $rules['members.*.member_phone'] = ['nullable', 'string', 'max:30'];
            $rules['members.*.jersey_number'] = ['nullable', 'string', 'max:10'];
            $rules['members.*.role_in_team'] = ['nullable', 'string', 'in:captain,player,official'];
        }

        $validated = $request->validate($rules);

        try {
            $registration = $this->eventService->registerParticipant(Auth::user(), $event, $validated);

            if ($registration->status === EventRegistration::STATUS_PENDING_PAYMENT) {
                return redirect()->route('event.registrations.checkout', $registration->id)
                    ->with('success', 'Pendaftaran berhasil dibuat! Selesaikan pembayaran dalam 30 menit untuk mengunci kursi peserta.');
            }

            return redirect()->route('my.events')
                ->with('success', "Selamat! Pendaftaran Anda ({$registration->registration_code}) pada event '{$event->title}' telah terkonfirmasi.");
        } catch (EventDomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * User's registered events history & refund tracker (/my-events).
     */
    public function myEvents(): View
    {
        $this->eventService->expireStaleRegistrations();

        $registrations = EventRegistration::with(['event.venue', 'members', 'latestPayment'])
            ->where('user_id', Auth::id())
            ->latest('registered_at')
            ->get();

        return view('events.my-events', compact('registrations'));
    }

    /**
     * Checkout page for Paid Event Registration.
     */
    public function checkout(int $id): View|RedirectResponse
    {
        $registration = EventRegistration::with(['event.venue', 'members', 'latestPayment'])
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        if ($registration->status === EventRegistration::STATUS_CONFIRMED) {
            return redirect()->route('my.events')->with('success', 'Pendaftaran ini sudah lunas & terkonfirmasi.');
        }

        $payment = null;
        if ($registration->status === EventRegistration::STATUS_PENDING_PAYMENT) {
            try {
                $payment = $this->eventPaymentService->createSnapTransaction($registration);
            } catch (EventDomainException $e) {
                return redirect()->route('my.events')->with('error', $e->getMessage());
            }
        }

        return view('events.checkout', compact('registration', 'payment'));
    }

    /**
     * Sandbox payment simulation button on Checkout page.
     */
    public function simulatePay(Request $request, int $id): RedirectResponse
    {
        $registration = EventRegistration::with(['latestPayment'])
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        $payment = $registration->latestPayment;
        if (! $payment) {
            return back()->with('error', 'Tagihan pembayaran belum tersedia.');
        }

        $serverKey = (string) config('midtrans.server_key');
        $statusCode = '200';
        $grossAmount = number_format((float) $payment->amount, 2, '.', '');
        $signature = hash('sha512', $payment->order_id.$statusCode.$grossAmount.$serverKey);

        $this->eventPaymentService->handleWebhook([
            'order_id' => $payment->order_id,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
            'transaction_id' => 'evt-sim-'.time(),
        ]);

        return redirect()->route('my.events')
            ->with('success', "Simulasi pembayaran berhasil! Pendaftaran {$registration->registration_code} kini CONFIRMED.");
    }

    /**
     * Cancel own Event Registration (with automatic snapshot refund calculation).
     */
    public function cancelRegistration(Request $request, int $id): RedirectResponse
    {
        $registration = EventRegistration::with('event.venue')->findOrFail($id);

        try {
            $updated = $this->eventService->cancelRegistration(
                Auth::user(),
                $registration,
                $request->input('reason')
            );

            $msg = (float) $updated->refund_amount > 0
                ? 'Pendaftaran dibatalkan. Anda berhak atas refund sebesar Rp '.number_format((float) $updated->refund_amount, 0, ',', '.').' (Status: Menunggu Pengembalian Pengelola).'
                : 'Pendaftaran berhasil dibatalkan.';

            return back()->with('success', $msg);
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
