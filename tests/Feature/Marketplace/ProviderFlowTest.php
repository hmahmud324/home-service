<?php

namespace Tests\Feature\Marketplace;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Models\User;
use App\Services\ProviderEligibility;
use Illuminate\Support\Facades\DB;

class ProviderFlowTest extends MarketplaceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_public_application_always_creates_a_pending_provider(): void
    {
        $this->post('/become-a-provider', [
            'name' => 'Rahim', 'email' => 'rahim@example.test', 'phone' => '01712345678',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
            'role' => 'admin', 'verification_status' => 'approved', // must be ignored
        ])->assertRedirect(route('provider.profile.edit'));

        $user = User::query()->where('email', 'rahim@example.test')->firstOrFail();
        $this->assertSame(UserRole::Provider, $user->role);
        $this->assertSame(VerificationStatus::Pending, $user->serviceProvider->verification_status);
    }

    public function test_provider_cannot_approve_themselves_and_nid_is_encrypted(): void
    {
        $service = $this->makeService();
        $area = $this->makeArea();
        $provider = $this->makeProvider([], [], 'pending');
        $provider->forceFill(['nid_encrypted' => null, 'nid_last4' => null])->save();

        $this->actingAs($provider->user)->put('/provider/profile', [
            'bio' => 'Ten years of AC work',
            'experience_years' => 10,
            'nid' => '1234567890123',
            'service_ids' => [$service->id],
            'area_ids' => [$area->id],
            'verification_status' => 'approved', // must be ignored
        ])->assertSessionHasNoErrors();

        $fresh = $provider->fresh();
        $this->assertSame(VerificationStatus::Pending, $fresh->verification_status);
        $this->assertSame('0123', $fresh->nid_last4);
        $this->assertSame('1234567890123', $fresh->nid_encrypted);                                  // decrypted by the cast
        $this->assertNotSame('1234567890123', DB::table('service_providers')->where('id', $provider->id)->value('nid_encrypted')); // ciphertext at rest
        $this->assertSame([$service->id], $fresh->services()->pluck('services.id')->all());
    }

    public function test_bad_nid_is_rejected(): void
    {
        $provider = $this->makeProvider([], [], 'pending');

        $this->actingAs($provider->user)->put('/provider/profile', ['nid' => '12345'])->assertSessionHasErrors('nid');
    }

    public function test_admin_can_approve_a_provider_who_submitted_an_nid(): void
    {
        $admin = $this->makeUser('admin');
        $provider = $this->makeProvider([], [], 'pending');

        $this->actingAs($admin)->post("/admin/providers/{$provider->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();

        $fresh = $provider->fresh();
        $this->assertSame(VerificationStatus::Approved, $fresh->verification_status);
        $this->assertSame($admin->id, (int) $fresh->reviewed_by);
    }

    public function test_rejection_requires_a_note_and_approval_requires_an_nid(): void
    {
        $admin = $this->makeUser('admin');
        $provider = $this->makeProvider([], [], 'pending');

        $this->actingAs($admin)->post("/admin/providers/{$provider->id}/status", ['status' => 'rejected'])->assertSessionHasErrors('notes');

        $provider->forceFill(['nid_encrypted' => null, 'nid_last4' => null])->save();
        $this->actingAs($admin)->post("/admin/providers/{$provider->id}/status", ['status' => 'approved'])->assertSessionHasErrors('status');
    }

    public function test_non_admins_cannot_change_verification(): void
    {
        $provider = $this->makeProvider([], [], 'pending');

        $this->actingAs($provider->user)->post("/admin/providers/{$provider->id}/status", ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->makeUser('customer'))->post("/admin/providers/{$provider->id}/status", ['status' => 'approved'])->assertForbidden();
        $this->assertSame(VerificationStatus::Pending, Provider::query()->findOrFail($provider->id)->verification_status);
    }

    public function test_suspended_providers_are_not_eligible_for_new_jobs(): void
    {
        $admin = $this->makeUser('admin');
        $service = $this->makeService();
        $area = $this->makeArea();
        $provider = $this->makeProvider([$service->id], [$area->id]);
        $slot = $this->makeSlot();
        $eligibility = app(ProviderEligibility::class);
        $date = $this->dateFromToday(1);

        $this->assertTrue($eligibility->isEligible($provider, [$service->id], $area->id, $date, $slot->id));

        $this->actingAs($admin)->post("/admin/providers/{$provider->id}/status", ['status' => 'suspended', 'notes' => 'Complaint under review']);

        $this->assertFalse($eligibility->isEligible($provider->fresh(), [$service->id], $area->id, $date, $slot->id));
    }
}
