<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** /dashboard sends each role to its own home. (Fortify redirects here after login.) */
class DashboardController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->isAdmin() => redirect()->route('admin.dashboard'),
            $user->isProvider() => redirect()->route('provider.dashboard'),
            default => redirect()->route('customer.dashboard'),
        };
    }
}
