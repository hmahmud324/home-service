<?php

namespace Tests\Feature\Marketplace;

use App\Models\Category;
use App\Models\Service;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

class CatalogueImageTest extends MarketplaceTestCase
{
    public function test_public_catalogue_pages_include_image_urls(): void
    {
        $category = Category::create([
            'name' => 'AC repair',
            'slug' => 'ac-repair',
            'image_path' => 'images/marketplace/categories/ac-repair.jpg',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $service = Service::create([
            'category_id' => $category->id,
            'name' => 'AC servicing (split)',
            'slug' => 'ac-servicing-split',
            'image_path' => 'images/marketplace/services/ac-servicing-split.jpg',
            'base_price' => '1200.00',
            'visiting_fee' => '150.00',
            'estimated_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/Home')
                ->where('categories.0.image_url', '/images/marketplace/categories/ac-repair.jpg')
                ->where('featured.0.image_url', '/images/marketplace/services/ac-servicing-split.jpg'));

        $this->get('/services/'.$service->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/services/Show')
                ->where('service.image_url', '/images/marketplace/services/ac-servicing-split.jpg'));
    }

    public function test_admin_can_upload_replace_and_remove_a_service_image(): void
    {
        Storage::fake('public');

        $admin = $this->makeUser('admin');
        $category = Category::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true, 'sort_order' => 0]);

        $firstFile = UploadedFile::fake()->image('clean.jpg', 800, 600);

        $this->actingAs($admin)->post('/admin/services', [
            'category_id' => $category->id,
            'name' => 'Sofa cleaning',
            'base_price' => '1500.00',
            'visiting_fee' => '100.00',
            'estimated_duration_minutes' => 90,
            'is_active' => true,
            'image' => $firstFile,
        ])->assertSessionHasNoErrors();

        $service = Service::query()->where('name', 'Sofa cleaning')->sole();
        $firstPath = $service->image_path;

        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $secondFile = UploadedFile::fake()->image('sofa.png', 800, 600);

        $this->actingAs($admin)->put("/admin/services/{$service->id}", [
            'category_id' => $category->id,
            'name' => 'Sofa cleaning',
            'base_price' => '1500.00',
            'visiting_fee' => '100.00',
            'estimated_duration_minutes' => 90,
            'is_active' => true,
            'image' => $secondFile,
        ])->assertSessionHasNoErrors();

        $secondPath = $service->fresh()->image_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->actingAs($admin)->put("/admin/services/{$service->id}", [
            'category_id' => $category->id,
            'name' => 'Sofa cleaning',
            'base_price' => '1500.00',
            'visiting_fee' => '100.00',
            'estimated_duration_minutes' => 90,
            'is_active' => true,
            'remove_image' => true,
        ])->assertSessionHasNoErrors();

        $this->assertNull($service->fresh()->image_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_non_image_upload_is_rejected_and_customers_are_forbidden(): void
    {
        Storage::fake('public');

        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');
        $category = Category::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true, 'sort_order' => 0]);

        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');

        $this->actingAs($admin)->post('/admin/services', [
            'category_id' => $category->id,
            'name' => 'Pipe fix',
            'base_price' => '500.00',
            'visiting_fee' => '100.00',
            'estimated_duration_minutes' => 45,
            'is_active' => true,
            'image' => $badFile,
        ])->assertSessionHasErrors('image');

        $this->actingAs($customer)->post('/admin/categories', [
            'name' => 'Hack',
            'is_active' => true,
        ])->assertForbidden();
    }
}
