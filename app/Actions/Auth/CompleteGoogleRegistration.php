<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompleteGoogleRegistration
{
    public function handle(string $googleId, string $email, string $name, string $phone): User
    {
        return DB::transaction(function () use ($googleId, $email, $name, $phone): User {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'google_id' => $googleId,
                'password' => Str::random(64),
                'role' => UserRole::Customer->value,
                'email_verified_at' => now(),
                'preferred_locale' => app()->getLocale(),
            ])->save();

            return $user;
        });
    }
}
