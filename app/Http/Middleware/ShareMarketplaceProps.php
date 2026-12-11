<?php

namespace App\Http\Middleware;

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
            'marketplace' => [
                'currency' => config('marketplace.currency'),
                'timezone' => config('marketplace.timezone'),
            ],
        ]);

        return $next($request);
    }
}
