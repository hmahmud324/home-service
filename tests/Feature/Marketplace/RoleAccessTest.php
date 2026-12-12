<?php

namespace Tests\Feature\Marketplace;

use App\Enums\UserRole;
use App\Models\User;

class RoleAccessTest extends MarketplaceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/dashboard', '/customer', '/provider', '/admin', '/book'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_customer_cannot_open_provider_or_admin_areas(): void
    {
        $customer = $this->makeUser('customer');

        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($customer)->get('/provider')->assertForbidden();
        $this->actingAs($customer)->get('/customer')->assertOk();
    }

    public function test_provider_cannot_open_customer_or_admin_areas(): void
    {
        $this->makeProvider([], []);
        $provider = User::query()->where('role', 'provider')->firstOrFail();

        $this->actingAs($provider)->get('/admin')->assertForbidden();
        $this->actingAs($provider)->get('/customer')->assertForbidden();
        $this->actingAs($provider)->get('/book')->assertForbidden();
        $this->actingAs($provider)->get('/provider')->assertOk();
    }

    public function test_admin_can_open_admin_area_but_not_book(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/orders')->assertOk();
        $this->actingAs($admin)->get('/book')->assertForbidden();
    }

    public function test_dashboard_redirects_each_role_home(): void
    {
        $this->actingAs($this->makeUser('customer'))->get('/dashboard')->assertRedirect(route('customer.dashboard'));
        $this->actingAs($this->makeUser('admin'))->get('/dashboard')->assertRedirect(route('admin.dashboard'));
    }

    public function test_new_users_default_to_customer(): void
    {
        $user = User::factory()->create();

        $this->assertSame(UserRole::Customer, $user->fresh()->role);
    }

    public function test_public_registration_cannot_create_a_privileged_account(): void
    {
        $this->post('/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.test',
            'phone' => '01712345678',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
            'role' => 'admin',
        ]);

        $this->assertSame(UserRole::Customer, User::query()->where('email', 'sneaky@example.test')->firstOrFail()->role);
    }
}
