<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminEventController extends Controller
{
    public function __construct(
        protected EventService $eventService
    ) {}

    public function approve(int $id): RedirectResponse
    {
        $event = Event::with(['venue', 'courtSchedules'])->findOrFail($id);

        try {
            $this->eventService->approveEvent(Auth::user(), $event);

            return back()->with('success', "Event '{$event->title}' berhasil disetujui, tayang di publik, dan jadwal lapangan otomatis diblokir.");
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $event = Event::with('venue')->findOrFail($id);

        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $this->eventService->rejectEvent(Auth::user(), $event, $request->input('rejection_reason'));

            return back()->with('success', "Pengajuan event '{$event->title}' telah ditolak.");
        } catch (EventDomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
