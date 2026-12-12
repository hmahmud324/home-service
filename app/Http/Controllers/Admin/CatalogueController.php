<?php

namespace App\Http\Controllers\Admin;

use App\Models\Category;
use App\Models\Service;
use App\Models\ServiceArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Admin master data: categories, services and service areas.
 * Nothing is deleted: rows with history are deactivated instead (spec 8.1).
 * Price changes never touch existing orders because order_items hold snapshots.
 */
class CatalogueController
{
    public function index(): Response
    {
        return Inertia::render('marketplace/admin/Catalogue', [
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'description' => $c->description,
                    'image_url' => $c->imageUrl(),
                    'sort_order' => $c->sort_order,
                    'is_active' => $c->is_active,
                ]),
            'services' => Service::query()->with('category:id,name')->orderBy('name')->get()
                ->map(fn (Service $s) => [
                    'id' => $s->id,
                    'category_id' => $s->category_id,
                    'name' => $s->name,
                    'slug' => $s->slug,
                    'description' => $s->description,
                    'image_url' => $s->imageUrl(),
                    'base_price' => $s->base_price,
                    'visiting_fee' => $s->visiting_fee,
                    'estimated_duration_minutes' => $s->estimated_duration_minutes,
                    'is_active' => $s->is_active,
                    'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name] : null,
                ]),
            'areas' => ServiceArea::query()->orderBy('name')->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        Category::create($this->categoryData($request));

        return back()->with('success', 'Category created.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->categoryData($request, $category));

        return back()->with('success', 'Category updated.');
    }

    public function storeService(Request $request): RedirectResponse
    {
        Service::create($this->serviceData($request));

        return back()->with('success', 'Service created.');
    }

    public function updateService(Request $request, Service $service): RedirectResponse
    {
        $service->update($this->serviceData($request, $service));

        return back()->with('success', 'Service updated. Existing orders keep their booked prices.');
    }

    public function storeArea(Request $request): RedirectResponse
    {
        ServiceArea::create($this->areaData($request));

        return back()->with('success', 'Service area created.');
    }

    public function updateArea(Request $request, ServiceArea $area): RedirectResponse
    {
        $area->update($this->areaData($request, $area));

        return back()->with('success', 'Service area updated.');
    }

    /** @return array<string, mixed> */
    private function categoryData(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('categories', 'slug')->ignore($category)],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'between:-1000,1000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean'],
        ]);

        unset($data['image'], $data['remove_image']);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['image_path'] = $this->resolveImagePath($request, 'categories', $category?->image_path);

        return $data;
    }

    /** @return array<string, mixed> */
    private function serviceData(Request $request, ?Service $service = null): array
    {
        $money = ['required', 'numeric', 'min:0', 'max:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'];

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('services', 'slug')->ignore($service)],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_price' => $money,
            'visiting_fee' => $money,
            'estimated_duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean'],
        ]);

        unset($data['image'], $data['remove_image']);
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);
        $data['image_path'] = $this->resolveImagePath($request, 'services', $service?->image_path);

        return $data;
    }

    private function resolveImagePath(Request $request, string $folder, ?string $currentPath): ?string
    {
        if ($request->hasFile('image')) {
            $this->deleteStoredUpload($currentPath);

            $path = $request->file('image')->store("marketplace/{$folder}", 'public');

            if ($path === false) {
                throw new RuntimeException("Could not store the uploaded image in marketplace/{$folder}.");
            }

            return $path;
        }

        if ($request->boolean('remove_image')) {
            $this->deleteStoredUpload($currentPath);

            return null;
        }

        return $currentPath;
    }

    private function deleteStoredUpload(?string $path): void
    {
        // Keep seeded assets under public/images/ intact; only remove user uploads on the public disk.
        if ($path && ! Str::startsWith($path, ['http://', 'https://', '/', 'images/'])) {
            Storage::disk('public')->delete($path);
        }
    }

    /** @return array<string, mixed> */
    private function areaData(Request $request, ?ServiceArea $area = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('service_areas', 'code')->ignore($area)],
            'city' => ['nullable', 'string', 'max:120'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
