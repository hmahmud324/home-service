<?php

namespace App\Support;

class PhoneNumber
{
    public static function normalize(string $phone): string
    {
        return preg_replace('/[\s-]+/', '', trim($phone)) ?? '';
    }
}
