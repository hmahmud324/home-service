<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Service;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages: landing, service search, service detail. */
class CatalogueController
{
    public function home(): Response
    {
        $categories = Category::query()->active()
            ->withCount(['services as services_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (Category $c) => [
                'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug,
                'description' => $c->description, 'services_count' => $c->services_count,
            ]);

        $featured = Service::query()->bookable()->with('category:id,name,slug')
            ->orderBy('id')->limit(6)->get()->map(fn (Service $s) => self::card($s));

        return Inertia::render('marketplace/Home', [
            'categories' => $categories,
            'featured' => $featured,
        ]);
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $categorySlug = (string) $request->query('category', '');

        $services = Service::query()->bookable()->with('category:id,name,slug')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($w) => $w->where('services.name', 'ILIKE', $like)->orWhere('services.description', 'ILIKE', $like));
            })
            ->when($categorySlug !== '', fn ($query) => $query->whereHas('category', fn ($c) => $c->where('slug', $categorySlug)))
            ->orderBy('services.name')
            ->paginate(12)->withQueryString()
            ->through(fn (Service $s) => self::card($s));

        return Inertia::render('marketplace/services/Index', [
            'services' => $services,
            'categories' => Category::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']),
            'filters' => ['q' => $search, 'category' => $categorySlug],
        ]);
    }

    public function show(Service $service): Response
    {
        $service->load('category:id,name,slug,is_active');

        abort_unless($service->is_active && $service->category?->is_active, 404);

        return Inertia::render('marketplace/services/Show', [
            'service' => self::card($service),
        ]);
    }

    public static function card(Service $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'slug' => $s->slug,
            'description' => $s->description,
            'base_price' => $s->base_price,
            'visiting_fee' => $s->visiting_fee,
            'estimated_duration_minutes' => $s->estimated_duration_minutes,
            'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name, 'slug' => $s->category->slug] : null,
        ];
    }
}
