<?php

namespace App\Support;

final class SupportedLocale
{
    public const DEFAULT = 'en';

    /** @var list<string> */
    public const ALL = ['en', 'bn'];

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && in_array($locale, self::ALL, true);
    }

    public static function resolve(mixed $locale): string
    {
        return self::isSupported($locale) ? $locale : self::DEFAULT;
    }
}
