<?php

namespace Tests\Feature\Marketplace;

use App\Enums\UserRole;
use App\Exceptions\BookingException;
use App\Models\AdminActivityLog;
use App\Models\User;
use App\Services\AdminUserManagementService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

class AdminUserManagementTest extends MarketplaceTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin');
    }

    public function test_admin_can_manage_user_roles_and_account_access_with_audit_history(): void
    {
        $target = $this->makeUser('customer');

        $this->actingAs($this->admin)
            ->get('/admin/users')
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/admin/Users')
                ->has('users.data', 2));

        $this->actingAs($this->admin)
            ->put("/admin/users/{$target->id}", [
                'role' => UserRole::Admin->value,
                'is_active' => false,
            ])
            ->assertRedirect();

        $target->refresh();
        $this->assertSame(UserRole::Admin, $target->role);
        $this->assertFalse($target->is_active);
        $log = AdminActivityLog::query()->sole();
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_admin_id' => $this->admin->id,
            'action' => 'admin.users.update',
            'subject_type' => 'User',
            'subject_id' => $target->id,
            'method' => 'PUT',
            'response_status' => 302,
        ]);
        $this->assertEquals([
            'old_role' => 'customer',
            'new_role' => 'admin',
            'old_is_active' => true,
            'new_is_active' => false,
        ], $log->details);

        $this->actingAs($this->admin)
            ->get('/admin/activity-log')
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/admin/ActivityLog')
                ->where('logs.data.0.action', 'admin.users.update'));
    }

    public function test_inactive_accounts_cannot_log_in_or_continue_using_an_existing_session(): void
    {
        $user = $this->makeUser('customer', ['is_active' => false]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)
            ->get('/customer')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_cannot_change_own_access_or_remove_the_last_active_admin(): void
    {
        $this->actingAs($this->admin)
            ->put("/admin/users/{$this->admin->id}", [
                'role' => UserRole::Customer->value,
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertSame(UserRole::Admin, $this->admin->fresh()->role);
    }

    public function test_provider_role_requires_a_provider_profile(): void
    {
        $target = $this->makeUser('customer');

        $this->expectException(BookingException::class);
        app(AdminUserManagementService::class)->update(
            $this->admin,
            $target,
            UserRole::Provider,
            true,
        );
    }

    public function test_customers_cannot_manage_users_or_read_admin_activity(): void
    {
        $customer = $this->makeUser('customer');

        $this->actingAs($customer)->get('/admin/users')->assertForbidden();
        $this->actingAs($customer)->get('/admin/activity-log')->assertForbidden();
        $this->assertSame(0, AdminActivityLog::query()->count());
    }

    public function test_admin_activity_history_is_append_only(): void
    {
        $target = $this->makeUser('customer');
        $this->actingAs($this->admin)
            ->put("/admin/users/{$target->id}", [
                'role' => UserRole::Customer->value,
                'is_active' => false,
            ])
            ->assertRedirect();

        $log = AdminActivityLog::query()->sole();

        try {
            DB::table('admin_activity_logs')->where('id', $log->id)->update(['action' => 'edited']);
            $this->fail('Admin activity history should be append-only.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }
}
