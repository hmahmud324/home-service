<?php

namespace App\Http\Middleware;

use App\Support\SupportedLocale;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon as SupportCarbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $cookieLocale = $request->cookie('locale');
        $accountLocale = $request->user()?->preferred_locale;
        $locale = is_string($cookieLocale) && SupportedLocale::isSupported($cookieLocale)
            ? $cookieLocale
            : SupportedLocale::resolve($accountLocale);

        App::setLocale($locale);
        SupportCarbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return $next($request);
    }
}
