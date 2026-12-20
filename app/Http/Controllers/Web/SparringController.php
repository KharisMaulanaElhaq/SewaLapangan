<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\SparringDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideSparringParticipantRequest;
use App\Http\Requests\JoinSparringRequest;
use App\Http\Requests\StoreSparringRequest;
use App\Models\Booking;
use App\Models\SparringParticipant;
use App\Models\SparringPost;
use App\Models\Venue;
use App\Services\SparringService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SparringController extends Controller
{
    public function __construct(
        protected SparringService $sparringService
    ) {}

    /**
     * Public Sparring / Open Match catalog page (/sparrings).
     */
    public function index(Request $request): View
    {
        $query = SparringPost::with([
            'host',
            'booking.court.venue',
            'booking.bookingSlots',
            'acceptedParticipants.user',
        ]);

        $statusFilter = $request->input('status', SparringPost::STATUS_OPEN);
        if ($statusFilter && $statusFilter !== 'ALL') {
            $query->where('status', $statusFilter);
        }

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
            $query->whereHas('booking.court', function ($courtQuery) use ($request) {
                $courtQuery->where('sport_type', $request->sport_type);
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

        $sparrings = $query->orderByDesc('created_at')->paginate(9)->withQueryString();
        $cities = Venue::query()->select('city')->distinct()->orderBy('city')->pluck('city');

        $myHostedSparrings = collect();
        $myJoinedSparrings = collect();
        if (Auth::check()) {
            $myHostedSparrings = SparringPost::with(['booking.court.venue', 'booking.bookingSlots', 'pendingParticipants'])
                ->where('host_user_id', Auth::id())
                ->latest()
                ->take(5)
                ->get();

            $myJoinedSparrings = SparringParticipant::with(['sparringPost.booking.court.venue', 'sparringPost.booking.bookingSlots'])
                ->where('user_id', Auth::id())
                ->latest()
                ->take(5)
                ->get();
        }

        return view('sparrings.index', compact(
            'sparrings',
            'cities',
            'statusFilter',
            'myHostedSparrings',
            'myJoinedSparrings'
        ));
    }

    /**
     * Sparring detail page with Join form and Host management panel (/sparrings/{id}).
     */
    public function show(int $id): View
    {
        $sparring = SparringPost::with([
            'host',
            'booking.court.venue',
            'booking.bookingSlots',
            'acceptedParticipants.user',
            'participants.user',
        ])->findOrFail($id);

        $user = Auth::user();
        $isHost = $user && (int) $user->id === (int) $sparring->host_user_id;
        $myParticipation = $user
            ? $sparring->participants->firstWhere('user_id', $user->id)
            : null;

        $slots = $sparring->booking?->bookingSlots?->sortBy('slot_start')->values() ?? collect();
        $firstSlot = $slots->first();
        $lastSlot = $slots->last();

        return view('sparrings.show', compact(
            'sparring',
            'isHost',
            'myParticipation',
            'slots',
            'firstSlot',
            'lastSlot'
        ));
    }

    /**
     * Create a sparring invitation from a CONFIRMED booking (POST /bookings/{id}/sparring).
     */
    public function store(StoreSparringRequest $request, int $id): RedirectResponse
    {
        $booking = Booking::with(['court.venue', 'bookingSlots'])->findOrFail($id);

        try {
            $post = $this->sparringService->createSparringPost(
                booking: $booking,
                host: Auth::user(),
                data: $request->validated()
            );

            return redirect()
                ->route('sparrings.show', $post->id)
                ->with('success', 'Undangan sparring berhasil dibuka dan kini tayang di bursa Cari Lawan / Sparring.');
        } catch (SparringDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Submit join request to a sparring post (POST /sparrings/{id}/join).
     */
    public function join(JoinSparringRequest $request, int $id): RedirectResponse
    {
        $post = SparringPost::findOrFail($id);

        try {
            $this->sparringService->joinSparring(
                post: $post,
                user: Auth::user(),
                data: $request->validated()
            );

            return redirect()
                ->route('sparrings.show', $post->id)
                ->with('success', 'Permintaan bergabung berhasil dikirim! Host akan meninjau pengajuan Anda.');
        } catch (SparringDomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Host accepts or rejects a participant join request (PATCH /sparrings/{id}/participants/{pid}).
     */
    public function decideParticipant(DecideSparringParticipantRequest $request, int $id, int $pid): RedirectResponse
    {
        $post = SparringPost::findOrFail($id);
        $participant = SparringParticipant::findOrFail($pid);

        try {
            $updated = $this->sparringService->decideParticipant(
                post: $post,
                participant: $participant,
                host: Auth::user(),
                decision: $request->validated()['status']
            );

            $msg = $updated->isAccepted()
                ? "Pendaftar {$updated->participant_name} berhasil diterima."
                : "Pendaftar {$updated->participant_name} telah ditolak.";

            return back()->with('success', $msg);
        } catch (SparringDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Host manually closes a sparring invitation (PATCH /sparrings/{id}/close).
     */
    public function close(int $id): RedirectResponse
    {
        $post = SparringPost::findOrFail($id);

        try {
            $this->sparringService->closeSparring($post, Auth::user());

            return redirect()
                ->route('sparrings.show', $post->id)
                ->with('success', 'Lowongan sparring berhasil ditutup secara manual.');
        } catch (SparringDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
