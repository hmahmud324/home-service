<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_can_choose_a_supported_language(): void
    {
        $response = $this->post('/locale', ['locale' => 'bn']);

        $response->assertRedirect();
        $this->assertNotNull($response->getCookie('locale'));
    }

    public function test_csrf_token_is_shared_with_inertia_pages(): void
    {
        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('csrfToken', csrf_token()));
    }

    public function test_authenticated_language_choice_is_saved_and_shared_with_inertia(): void
    {
        $user = User::factory()->create(['preferred_locale' => 'en']);

        $this->actingAs($user)
            ->post('/locale', ['locale' => 'bn'])
            ->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'preferred_locale' => 'bn',
        ]);

        $this->actingAs($user->fresh())
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->post('/locale', ['locale' => 'fr'])
            ->assertSessionHasErrors('locale');
    }

    public function test_bengali_validation_messages_are_available(): void
    {
        $message = trans('validation.required', [
            'attribute' => trans('validation.attributes.phone', [], 'bn'),
        ], 'bn');

        $this->assertSame('ফোন নম্বর ঘরটি পূরণ করা আবশ্যক।', $message);
    }
}
