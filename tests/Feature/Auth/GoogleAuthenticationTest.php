<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
    }

    public function test_google_buttons_can_render_when_oauth_is_not_configured(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
            'services.google.redirect' => null,
        ]);

        $this->get(route('login'))
            ->assertInertia(fn ($page) => $page
                ->component('auth/Login')
                ->where('googleAuthAvailable', false));

        $this->get(route('register'))
            ->assertInertia(fn ($page) => $page
                ->component('auth/Register')
                ->where('googleAuthAvailable', false));
    }

    public function test_new_google_users_must_provide_a_phone_number_to_register(): void
    {
        Socialite::fake('google', $this->googleUser());

        $this->get(route('google.callback'))
            ->assertRedirect(route('google.register'));

        $this->get(route('google.register'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('auth/GooglePhone')
                ->where('email', 'google@example.com'));

        $this->assertGuest();

        $this->post(route('google.register.complete'), [
            'phone' => '+880 1712345678',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Google Customer',
            'email' => 'google@example.com',
            'phone' => '+8801712345678',
            'google_id' => 'google-user-1',
            'role' => UserRole::Customer->value,
        ]);
        $this->assertNotNull(User::query()->where('email', 'google@example.com')->firstOrFail()->email_verified_at);
    }

    public function test_google_sign_in_links_an_existing_account_by_verified_email(): void
    {
        $user = User::factory()->create(['email' => 'google@example.com']);
        Socialite::fake('google', $this->googleUser());

        $this->get(route('google.callback'))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-user-1', $user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_google_sign_in_rejects_an_unverified_email(): void
    {
        Socialite::fake('google', $this->googleUser(['email_verified' => false]));

        $this->get(route('google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'google@example.com']);
    }

    public function test_google_sign_in_still_requires_two_factor_authentication(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);
        $user = User::factory()
            ->withTwoFactor()
            ->create(['email' => 'google@example.com']);
        Socialite::fake('google', $this->googleUser());

        $this->get(route('google.callback'))
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->assertSame($user->id, session('login.id'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function googleUser(array $attributes = []): GoogleUser
    {
        return GoogleUser::fake(array_merge([
            'id' => 'google-user-1',
            'name' => 'Google Customer',
            'email' => 'google@example.com',
            'email_verified' => true,
        ], $attributes));
    }
}
