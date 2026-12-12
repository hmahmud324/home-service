<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * In-app notification list. Every signed-in role uses the same page; only the rows that
 * belong to the current user are queried, and the policy guards direct id access.
 */
class NotificationController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $notifications = $user->notifications()
            ->orderByDesc('created_at')
            ->paginate(20)
            ->through(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? 'Notification',
                'message' => $notification->data['message'] ?? '',
                'url' => $notification->data['url'] ?? null,
                'event' => $notification->data['event'] ?? null,
                'read' => $notification->read_at !== null,
                'created_at' => $notification->created_at?->toIso8601String(),
            ]);

        return Inertia::render('marketplace/Notifications', [
            'notifications' => $notifications,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAsRead(string $notification): RedirectResponse
    {
        // The primary key is a UUID; reject anything else before PostgreSQL casts the value.
        abort_unless(Str::isUuid($notification), 404);

        $record = DatabaseNotification::query()->findOrFail($notification);
        Gate::authorize('markAsRead', $record);
        $record->markAsRead();

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        // MorphMany is already scoped to this user, so no row of somebody else is touched.
        $request->user()->unreadNotifications()->get()->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }
}
