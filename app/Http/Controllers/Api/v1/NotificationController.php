<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\NotificationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * List in-app notifications for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 50);

        $query = NotificationLog::query()
            ->where('user_id', $user->id)
            ->latest('id');

        if ($request->boolean('unread_only')) {
            $query->unread();
        }

        $paginator = $query->paginate($perPage);
        $unreadCount = NotificationLog::query()
            ->where('user_id', $user->id)
            ->unread()
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => NotificationResource::collection($paginator->items()),
            'meta' => [
                'unread_count' => $unreadCount,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Mark a single notification owned by the authenticated user as read.
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = NotificationLog::find($id);

        if (! $notification) {
            return response()->json([
                'status' => 'error',
                'message' => 'Notifikasi tidak ditemukan.',
            ], 404);
        }

        if ((int) $notification->user_id !== (int) $request->user()->id) {
            return response()->json([
                'status' => 'forbidden',
                'message' => 'Anda tidak memiliki akses ke notifikasi ini.',
            ], 403);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        $unreadCount = NotificationLog::query()
            ->where('user_id', $request->user()->id)
            ->unread()
            ->count();

        return response()->json([
            'status' => 'success',
            'message' => 'Notifikasi ditandai telah dibaca.',
            'data' => new NotificationResource($notification->fresh()),
            'meta' => [
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    /**
     * Mark all unread notifications for the authenticated user as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $updatedCount = NotificationLog::query()
            ->where('user_id', $request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json([
            'status' => 'success',
            'message' => 'Seluruh notifikasi ditandai telah dibaca.',
            'data' => [
                'updated_count' => $updatedCount,
            ],
            'meta' => [
                'unread_count' => 0,
            ],
        ]);
    }
}
