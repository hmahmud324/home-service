<?php

namespace App\Http\Middleware;

use App\Models\ServiceArea;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Adds flash messages and display settings to every marketplace Inertia page. */
class ShareMarketplaceProps
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share([
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            // Unread badge in the navigation; zero for guests and for accounts without notifications.
            'inbox' => function () use ($request): array {
                $user = $request->user();

                return ['unread' => $user instanceof User ? $user->unreadNotifications()->count() : 0];
            },
            'marketplace' => [
                'currency' => config('marketplace.currency'),
                'timezone' => config('marketplace.timezone'),
                'areas' => fn () => ServiceArea::query()
                    ->active()
                    ->orderBy('name')
                    ->get(['id', 'name', 'code'])
                    ->map(fn (ServiceArea $area) => [
                        'id' => $area->id,
                        'name' => $area->name,
                        'code' => $area->code,
                    ])
                    ->values()
                    ->all(),
            ],
        ]);

        return $next($request);
    }
}
