<?php

namespace App\Http\Controllers\Provider;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public "become a provider" form. The role and the pending status are fixed on the server;
 * nothing the browser sends can choose a role or approve the provider (spec 4.1 / 4.2).
 * A pending provider can only fill in their profile until an admin approves them.
 */
class ApplicationController
{
    public function create(): Response
    {
        return Inertia::render('marketplace/provider/Apply');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'phone' => PhoneNumber::normalize((string) $request->input('phone')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => [
                'required',
                'string',
                'max:30',
                'regex:/^\+?[0-9]{7,20}$/',
                Rule::unique(User::class, 'phone'),
            ],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Hash::make($data['password']),
                'role' => UserRole::Provider->value,
            ])->save();

            $profile = new Provider;
            $profile->forceFill([
                'user_id' => $user->id,
                'verification_status' => VerificationStatus::Pending->value,
            ])->save();

            return $user;
        });

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('provider.profile.edit')
            ->with('success', 'Account created. Complete your profile so an admin can verify you.');
    }
}
