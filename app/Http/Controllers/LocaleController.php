<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SupportedLocale;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon as SupportCarbon;
use Illuminate\Support\Facades\App;

class LocaleController
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', SupportedLocale::ALL)],
        ]);

        $locale = $data['locale'];
        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['preferred_locale' => $locale])->save();
        }

        App::setLocale($locale);
        SupportCarbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return back()->withCookie(cookie(
            'locale',
            $locale,
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));
    }
}
