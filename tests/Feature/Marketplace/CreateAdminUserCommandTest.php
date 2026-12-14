<?php

namespace Tests\Feature\Marketplace;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class CreateAdminUserCommandTest extends MarketplaceTestCase
{
    public function test_it_creates_an_admin_non_interactively(): void
    {
        $this->artisan('marketplace:create-admin', [
            'email' => 'owner@example.test',
            '--name' => 'Owner',
            '--password' => 'correct-horse-battery',
        ])->assertSuccessful();

        $admin = User::query()->where('email', 'owner@example.test')->firstOrFail();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('correct-horse-battery', $admin->password));
    }

    public function test_non_interactive_creation_defaults_the_display_name(): void
    {
        $this->artisan('marketplace:create-admin', [
            'email' => 'noname@example.test',
            '--password' => 'correct-horse-battery',
        ])
            ->expectsQuestion('Name', '')
            ->assertSuccessful();

        $this->assertSame(
            'Administrator',
            User::query()->where('email', 'noname@example.test')->firstOrFail()->name
        );
    }

    public function test_it_refuses_to_overwrite_an_existing_email_without_promote(): void
    {
        $customer = $this->makeUser('customer');

        $this->artisan('marketplace:create-admin', [
            'email' => $customer->email,
            '--password' => 'correct-horse-battery',
        ])->assertFailed();

        $this->assertSame(UserRole::Customer, $customer->fresh()->role);
    }

    public function test_promote_grants_admin_and_keeps_the_current_password(): void
    {
        $customer = $this->makeUser('customer', ['is_active' => false]);

        $this->artisan('marketplace:create-admin', [
            'email' => $customer->email,
            '--promote' => true,
        ])
            ->expectsQuestion('New password (leave empty to keep the current one)', '')
            ->assertSuccessful();

        $promoted = $customer->fresh();

        $this->assertSame(UserRole::Admin, $promoted->role);
        $this->assertTrue($promoted->is_active);
        $this->assertSame($customer->name, $promoted->name);
        $this->assertTrue(Hash::check('password', $promoted->password));
    }

    public function test_promote_can_also_set_a_new_password(): void
    {
        $customer = $this->makeUser('customer');

        $this->artisan('marketplace:create-admin', [
            'email' => $customer->email,
            '--promote' => true,
            '--password' => 'a-brand-new-secret',
        ])->assertSuccessful();

        $this->assertTrue(Hash::check('a-brand-new-secret', $customer->fresh()->password));
    }

    public function test_it_rejects_a_password_shorter_than_twelve_characters(): void
    {
        $this->artisan('marketplace:create-admin', [
            'email' => 'weak@example.test',
            '--name' => 'Weak',
            '--password' => 'too-short',
        ])->assertFailed();

        $this->assertNull(User::query()->where('email', 'weak@example.test')->first());
    }
}
