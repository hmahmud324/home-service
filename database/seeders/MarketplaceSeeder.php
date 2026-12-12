<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fake DEVELOPMENT data only. Safe to run repeatedly (everything is keyed on a unique column).
 *   php artisan db:seed --class=MarketplaceSeeder
 * Demo accounts (all use the password "password") are created ONLY in local/testing environments.
 * Never seed real NIDs, real people or production-like secrets.
 */
class MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        $areas = $this->areas();
        $this->timeSlots();
        $services = $this->catalogue();
        $this->coupons();

        if (app()->environment(['local', 'testing'])) {
            $this->demoUsers($areas, $services);
            $this->command?->info('Demo logins (password: password): admin@example.test, customer@example.test, provider1@example.test, provider2@example.test, provider3@example.test, newpro@example.test');
        }
    }

    /** @return array<string, ServiceArea> keyed by code */
    private function areas(): array
    {
        $out = [];

        foreach (['GUL' => 'Gulshan', 'BAN' => 'Banani', 'DHA' => 'Dhanmondi', 'UTT' => 'Uttara', 'MIR' => 'Mirpur'] as $code => $name) {
            $out[$code] = ServiceArea::updateOrCreate(['code' => $code], ['name' => $name, 'city' => 'Dhaka', 'is_active' => true]);
        }

        return $out;
    }

    private function timeSlots(): void
    {
        $slots = [
            ['Morning', '09:00', '11:00'],
            ['Late morning', '11:00', '13:00'],
            ['Afternoon', '14:00', '16:00'],
            ['Evening', '16:00', '18:00'],
        ];

        foreach ($slots as $i => [$label, $from, $to]) {
            TimeSlot::updateOrCreate(['label' => $label], ['starts_at' => $from, 'ends_at' => $to, 'is_active' => true, 'sort_order' => $i]);
        }
    }

    /** @return array<string, Service> keyed by slug */
    private function catalogue(): array
    {
        $data = [
            'AC repair' => ['Servicing, gas refilling and installation for split and window ACs.', [
                ['AC servicing (split)', '1200.00', '150.00', 60],
                ['AC gas refill', '2500.00', '150.00', 90],
                ['AC installation', '3500.00', '200.00', 180],
            ]],
            'Home cleaning' => ['Deep cleaning for the whole home or a single room.', [
                ['Full home deep clean', '5500.00', '0.00', 240],
                ['Kitchen deep clean', '1800.00', '100.00', 120],
            ]],
            'Plumbing' => ['Leaks, blockages, fittings and tank cleaning.', [
                ['Leak repair', '700.00', '200.00', 60],
                ['Water tank cleaning', '1500.00', '100.00', 90],
            ]],
            'Electrical' => ['Fans, lights, switchboards and wiring checks.', [
                ['Fan or light installation', '500.00', '150.00', 45],
                ['Switchboard repair', '600.00', '150.00', 60],
            ]],
        ];

        $categoryImages = [
            'ac-repair' => 'images/marketplace/categories/ac-repair.jpg',
            'home-cleaning' => 'images/marketplace/categories/home-cleaning.jpg',
            'plumbing' => 'images/marketplace/categories/plumbing.svg',
            'electrical' => 'images/marketplace/categories/electrical.svg',
        ];

        $serviceImages = [
            'ac-servicing-split' => 'images/marketplace/services/ac-servicing-split.jpg',
            'ac-gas-refill' => 'images/marketplace/services/ac-gas-refill.svg',
            'ac-installation' => 'images/marketplace/services/ac-installation.svg',
            'full-home-deep-clean' => 'images/marketplace/services/full-home-deep-clean.jpg',
            'kitchen-deep-clean' => 'images/marketplace/services/kitchen-deep-clean.svg',
            'leak-repair' => 'images/marketplace/services/leak-repair.svg',
            'water-tank-cleaning' => 'images/marketplace/services/water-tank-cleaning.jpg',
            'fan-or-light-installation' => 'images/marketplace/services/fan-or-light-installation.svg',
            'switchboard-repair' => 'images/marketplace/services/switchboard-repair.svg',
        ];

        $services = [];
        $order = 0;

        foreach ($data as $name => [$description, $items]) {
            $categorySlug = Str::slug($name);
            $category = Category::updateOrCreate(
                ['slug' => $categorySlug],
                [
                    'name' => $name,
                    'description' => $description,
                    'image_path' => $categoryImages[$categorySlug] ?? null,
                    'is_active' => true,
                    'sort_order' => $order++,
                ]
            );

            foreach ($items as [$serviceName, $price, $fee, $minutes]) {
                $serviceSlug = Str::slug($serviceName);
                $service = Service::updateOrCreate(
                    ['slug' => $serviceSlug],
                    [
                        'category_id' => $category->id,
                        'name' => $serviceName,
                        'description' => "{$serviceName} by a verified professional.",
                        'image_path' => $serviceImages[$serviceSlug] ?? null,
                        'base_price' => $price,
                        'visiting_fee' => $fee,
                        'estimated_duration_minutes' => $minutes,
                        'is_active' => true,
                    ]
                );
                $services[$service->slug] = $service;
            }
        }

        return $services;
    }

    private function coupons(): void
    {
        Coupon::updateOrCreate(['code' => 'WELCOME10'], [
            'description' => '10% off services, up to 500',
            'discount_type' => 'percentage', 'discount_value' => '10.00',
            'minimum_order_amount' => '1000.00', 'maximum_discount_amount' => '500.00',
            'per_customer_usage_limit' => 1, 'is_active' => true,
        ]);

        Coupon::updateOrCreate(['code' => 'FLAT200'], [
            'description' => '200 off services over 2000',
            'discount_type' => 'fixed', 'discount_value' => '200.00',
            'minimum_order_amount' => '2000.00', 'global_usage_limit' => 100, 'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, ServiceArea>  $areas
     * @param  array<string, Service>  $services
     */
    private function demoUsers(array $areas, array $services): void
    {
        $this->user('admin@example.test', 'Demo Admin', UserRole::Admin);
        $this->user('customer@example.test', 'Demo Customer', UserRole::Customer);

        $this->provider('provider1@example.test', 'Rahim AC Works', '1000000001', VerificationStatus::Approved,
            ['ac-servicing-split', 'ac-gas-refill', 'ac-installation'], ['GUL', 'BAN'], $areas, $services);
        $this->provider('provider2@example.test', 'Karim Plumbing & Electric', '1000000002', VerificationStatus::Approved,
            ['leak-repair', 'water-tank-cleaning', 'fan-or-light-installation', 'switchboard-repair'], ['GUL', 'DHA'], $areas, $services);
        $this->provider('provider3@example.test', 'Sparkle Cleaners', '1000000003', VerificationStatus::Approved,
            ['full-home-deep-clean', 'kitchen-deep-clean'], ['GUL', 'BAN', 'DHA', 'UTT', 'MIR'], $areas, $services);

        // Waiting in the admin verification queue.
        $this->provider('newpro@example.test', 'New Pro (pending)', '1000000099', VerificationStatus::Pending,
            ['leak-repair'], ['MIR'], $areas, $services);
    }

    private function user(string $email, string $name, UserRole $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => Hash::make('password'),
            'role' => $role->value,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * @param  list<string>  $serviceSlugs
     * @param  list<string>  $areaCodes
     * @param  array<string, ServiceArea>  $areas
     * @param  array<string, Service>  $services
     */
    private function provider(string $email, string $name, string $fakeNid, VerificationStatus $status, array $serviceSlugs, array $areaCodes, array $areas, array $services): void
    {
        $user = $this->user($email, $name, UserRole::Provider);

        $profile = Provider::query()->firstOrNew(['user_id' => $user->id]);
        $profile->forceFill([
            'verification_status' => $status->value,
            'nid_encrypted' => $fakeNid, // fake, encrypted by the model cast
            'nid_last4' => substr($fakeNid, -4),
            'bio' => 'Demo provider profile (fake data).',
            'experience_years' => 5,
            'submitted_at' => now(),
            'reviewed_at' => $status === VerificationStatus::Approved ? now() : null,
        ])->save();

        $profile->services()->sync(collect($serviceSlugs)->mapWithKeys(fn ($slug) => [$services[$slug]->id => ['is_active' => true]])->all());
        $profile->areas()->sync(collect($areaCodes)->mapWithKeys(fn ($code) => [$areas[$code]->id => ['is_active' => true]])->all());
    }
}
