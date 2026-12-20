<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Mark a single notification as read from the web navbar.
     */
    public function markAsRead(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $notification = NotificationLog::findOrFail($id);

        if ((int) $notification->user_id !== (int) Auth::id()) {
            abort(403, 'Anda tidak memiliki akses ke notifikasi ini.');
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        if ($request->expectsJson()) {
            $unreadCount = NotificationLog::query()
                ->where('user_id', Auth::id())
                ->unread()
                ->count();

            return response()->json([
                'status' => 'success',
                'unread_count' => $unreadCount,
                'action_url' => $notification->action_url,
            ]);
        }

        if ($notification->action_url) {
            return redirect($notification->action_url);
        }

        return back()->with('success', 'Notifikasi ditandai telah dibaca.');
    }

    /**
     * Mark all unread notifications as read from the web navbar.
     */
    public function markAllAsRead(Request $request): RedirectResponse|JsonResponse
    {
        NotificationLog::query()
            ->where('user_id', Auth::id())
            ->unread()
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'Seluruh notifikasi telah ditandai dibaca.');
    }
}
