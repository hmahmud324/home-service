<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage in routes: ->middleware(EnsureRole::class.':admin')
 * Server-side role gate. Hiding menu items in Vue is not security.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $role = $user?->role instanceof UserRole ? $user->role->value : (string) ($user?->role ?? '');

        abort_unless($user && in_array($role, $roles, true), 403, 'You do not have access to this area.');

        return $next($request);
    }
}
