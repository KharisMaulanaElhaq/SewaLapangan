<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Exceptions\EventDomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminEventController extends Controller
{
    public function __construct(
        protected EventService $eventService
    ) {}

    /**
     * List all events across venues (GET /api/v1/admin/events).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Event::with(['venue', 'creator', 'courtSchedules.court'])
            ->withCount(['confirmedRegistrations', 'activeRegistrations'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->input('status')));
        }

        return response()->json([
            'status' => 'success',
            'data' => EventResource::collection($query->get()),
        ]);
    }

    /**
     * Approve a PENDING_REVIEW event (PATCH /api/v1/admin/events/{id}/approve).
     */
    public function approve(Request $request, int $id): JsonResponse
    {
        $event = Event::with(['venue', 'courtSchedules'])->find($id);
        if (! $event) {
            return response()->json([
                'status' => 'error',
                'message' => 'Event tidak ditemukan.',
                'code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        }

        try {
            $approved = $this->eventService->approveEvent($request->user(), $event);

            return response()->json([
                'status' => 'success',
                'message' => 'Event berhasil disetujui, tayang di publik, dan jadwal lapangan otomatis diblokir.',
                'data' => new EventResource($approved),
            ]);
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
     * Reject a PENDING_REVIEW event with reason (PATCH /api/v1/admin/events/{id}/reject).
     */
    public function reject(Request $request, int $id): JsonResponse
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
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Alasan penolakan event wajib diisi (minimal 5 karakter).',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $rejected = $this->eventService->rejectEvent($request->user(), $event, $request->input('rejection_reason'));

            return response()->json([
                'status' => 'success',
                'message' => 'Pengajuan event telah ditolak.',
                'data' => new EventResource($rejected),
            ]);
        } catch (EventDomainException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }
}
