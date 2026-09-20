<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Latest notifications for the header bell dropdown (JSON, polled). */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->latest()->take(10)->get()
            ->map(fn ($n) => [
                'id'         => $n->id,
                'icon'       => $n->data['icon'] ?? 'fa-solid fa-bell',
                'title'      => $n->data['title'] ?? '',
                'body'       => $n->data['body'] ?? null,
                'url'        => $n->data['url'] ?? null,
                'is_read'    => $n->read_at !== null,
                'created_at' => $n->created_at->diffForHumans(),
            ]);

        return response()->json([
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'notifications' => $notifications,
        ]);
    }

    /** Mark one notification read, then redirect to its target URL. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url'] ?? route('dashboard'));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['ok' => true]);
    }
}
