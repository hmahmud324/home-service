<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Provider;
use Illuminate\Http\Request;

trait ResolvesProvider
{
    /** The provider profile of the signed-in provider user; 403 if there is none. */
    protected function provider(Request $request): Provider
    {
        $provider = $request->user()?->serviceProvider;

        abort_unless($provider !== null, 403, 'No provider profile found for this account.');

        return $provider;
    }
}
