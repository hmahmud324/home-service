<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\CompleteGoogleRegistration;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController
{
    public function redirect(): SymfonyRedirectResponse
    {
        if (! $this->googleIsConfigured()) {
            return $this->loginError(__('Google sign-in is not configured yet.'));
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->googleIsConfigured()) {
            return $this->loginError(__('Google sign-in is not configured yet.'));
        }

        if ($request->filled('error')) {
            return $this->loginError(__('Google sign-in was cancelled or denied.'));
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return $this->loginError(__('Google sign-in could not be verified. Please try again.'));
        }

        if (! $googleUser instanceof AbstractUser) {
            return $this->loginError(__('Google returned an unsupported account response.'));
        }

        $googleId = $googleUser->getId();
        $email = $googleUser->getEmail();
        $profile = $googleUser->getRaw();

        if (trim($googleId) === ''
            || ! is_string($email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($profile['email_verified'] ?? false) !== true) {
            return $this->loginError(__('Google did not provide a verified email address.'));
        }

        $email = Str::lower($email);
        $user = User::query()->where('google_id', $googleId)->first();

        if (! $user) {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($user && $user->google_id !== null && $user->google_id !== $googleId) {
                return $this->loginError(__('This Google account cannot be linked to that email address.'));
            }
        }

        if ($user) {
            if (! $user->is_active) {
                return $this->loginError(__('This account is unavailable.'));
            }

            if ($user->google_id === null) {
                $user->forceFill([
                    'google_id' => $googleId,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
            }

            if ($user->hasEnabledTwoFactorAuthentication()) {
                $request->session()->put([
                    'login.id' => $user->getKey(),
                    'login.remember' => false,
                ]);
                TwoFactorAuthenticationChallenged::dispatch($user);

                return redirect()->route('two-factor.login');
            }

            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard', absolute: false));
        }

        $name = trim((string) $googleUser->getName());
        $request->session()->put('google_registration', [
            'google_id' => $googleId,
            'email' => $email,
            'name' => $name !== '' ? $name : Str::before($email, '@'),
            'started_at' => now()->timestamp,
        ]);

        return to_route('google.register');
    }

    public function register(Request $request): Response|RedirectResponse
    {
        $registration = $this->pendingRegistration($request);

        if (! $registration || $registration['started_at'] < now()->subMinutes(10)->timestamp) {
            $request->session()->forget('google_registration');

            return $this->loginError(__('Your Google sign-up expired. Please start again.'));
        }

        return Inertia::render('auth/GooglePhone', [
            'email' => $registration['email'],
        ]);
    }

    public function complete(Request $request, CompleteGoogleRegistration $complete): RedirectResponse
    {
        $registration = $this->pendingRegistration($request);

        if (! $registration || $registration['started_at'] < now()->subMinutes(10)->timestamp) {
            $request->session()->forget('google_registration');

            return $this->loginError(__('Your Google sign-up expired. Please start again.'));
        }

        $request->merge([
            'phone' => PhoneNumber::normalize((string) $request->input('phone')),
        ]);

        $data = $request->validate([
            'phone' => [
                'required',
                'string',
                'max:30',
                'regex:/^\+?[0-9]{7,20}$/',
                Rule::unique(User::class, 'phone'),
            ],
        ]);

        $user = $complete->handle(
            $registration['google_id'],
            $registration['email'],
            $registration['name'],
            $data['phone'],
        );

        $request->session()->forget('google_registration');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * @return array{google_id: string, email: string, name: string, started_at: int}|null
     */
    private function pendingRegistration(Request $request): ?array
    {
        $registration = $request->session()->get('google_registration');

        if (! is_array($registration)
            || ! is_string($registration['google_id'] ?? null)
            || ! is_string($registration['email'] ?? null)
            || ! is_string($registration['name'] ?? null)
            || ! is_int($registration['started_at'] ?? null)) {
            return null;
        }

        return [
            'google_id' => $registration['google_id'],
            'email' => $registration['email'],
            'name' => $registration['name'],
            'started_at' => $registration['started_at'],
        ];
    }

    private function googleIsConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    private function loginError(string $message): RedirectResponse
    {
        return to_route('login')->withErrors(['email' => $message]);
    }
}
