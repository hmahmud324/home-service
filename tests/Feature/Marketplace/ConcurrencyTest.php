<?php

namespace Tests\Feature\Marketplace;

use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Exceptions\CouponException;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMarketplaceData;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    use CreatesMarketplaceData;
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        if (config('database.default') === 'pgsql' && str_contains(strtolower((string) config('database.connections.pgsql.database')), 'test')) {
            $this->truncateTablesForAllConnections();
        }

        parent::tearDown();
    }

    public function test_competing_bookings_for_limited_slot_capacity_allow_only_one(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $this->makeProvider([$service->id], [$area->id]);

        $tasks = [];

        for ($i = 0; $i < 4; $i++) {
            $customer = $this->makeUser('customer');
            $address = $this->makeAddress($customer, $area);
            $tasks[] = [
                'action' => 'place_booking',
                'user_id' => $customer->id,
                'payload' => $this->bookingPayload($service, $address, $slot, [
                    'idempotency_key' => (string) Str::uuid(),
                ]),
            ];
        }

        $outcomes = $this->runConcurrentWorkers($tasks);

        $this->assertCount(1, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $rejected = array_values(array_filter($outcomes, fn (array $row) => $row['status'] === 'rejected'));
        $this->assertCount(3, $rejected);

        foreach ($rejected as $failure) {
            $this->assertSame(BookingException::class, $failure['exception']);
        }

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame(1, OrderStatusLog::query()->count());
    }

    public function test_competing_bookings_enforce_global_coupon_usage_limit(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');

        for ($i = 0; $i < 4; $i++) {
            $this->makeProvider([$service->id], [$area->id]);
        }

        Coupon::create([
            'code' => 'ONCE',
            'discount_type' => 'percentage',
            'discount_value' => '10.00',
            'minimum_order_amount' => '0.00',
            'global_usage_limit' => 1,
            'per_customer_usage_limit' => null,
            'is_active' => true,
        ]);

        $tasks = [];

        for ($i = 0; $i < 4; $i++) {
            $customer = $this->makeUser('customer');
            $address = $this->makeAddress($customer, $area);
            $tasks[] = [
                'action' => 'place_booking',
                'user_id' => $customer->id,
                'payload' => $this->bookingPayload($service, $address, $slot, [
                    'coupon_code' => 'ONCE',
                    'idempotency_key' => (string) Str::uuid(),
                ]),
            ];
        }

        $outcomes = $this->runConcurrentWorkers($tasks);

        $this->assertCount(1, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $rejected = array_values(array_filter($outcomes, fn (array $row) => $row['status'] === 'rejected'));
        $this->assertCount(3, $rejected);

        foreach ($rejected as $failure) {
            $this->assertSame(CouponException::class, $failure['exception']);
        }

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame(1, OrderStatusLog::query()->count());
        $this->assertSame(1, CouponUsage::query()->count());
    }

    public function test_competing_bookings_enforce_per_customer_coupon_usage_limit(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');

        for ($i = 0; $i < 4; $i++) {
            $this->makeProvider([$service->id], [$area->id]);
        }

        Coupon::create([
            'code' => 'SOLO',
            'discount_type' => 'fixed',
            'discount_value' => '150.00',
            'minimum_order_amount' => '0.00',
            'global_usage_limit' => null,
            'per_customer_usage_limit' => 1,
            'is_active' => true,
        ]);

        $customer = $this->makeUser('customer');
        $address = $this->makeAddress($customer, $area);
        $tasks = [];

        for ($day = 1; $day <= 4; $day++) {
            $tasks[] = [
                'action' => 'place_booking',
                'user_id' => $customer->id,
                'payload' => $this->bookingPayload($service, $address, $slot, [
                    'scheduled_date' => $this->dateFromToday($day),
                    'coupon_code' => 'SOLO',
                    'idempotency_key' => (string) Str::uuid(),
                ]),
            ];
        }

        $outcomes = $this->runConcurrentWorkers($tasks);

        $this->assertCount(1, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $rejected = array_values(array_filter($outcomes, fn (array $row) => $row['status'] === 'rejected'));
        $this->assertCount(3, $rejected);

        foreach ($rejected as $failure) {
            $this->assertSame(CouponException::class, $failure['exception']);
        }

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame(1, OrderStatusLog::query()->count());
        $this->assertSame(1, CouponUsage::query()->count());
    }

    public function test_competing_assignments_to_the_same_provider_and_slot_allow_only_one(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $provider = $this->makeProvider([$service->id], [$area->id]);
        $admin = $this->makeUser('admin');
        $date = $this->dateFromToday(1);

        $orderA = $this->createPendingOrder($this->makeUser('customer'), $area, $slot, $service, $date);
        $orderB = $this->createPendingOrder($this->makeUser('customer'), $area, $slot, $service, $date);

        $outcomes = $this->runConcurrentWorkers([
            [
                'action' => 'assign_provider',
                'user_id' => $admin->id,
                'payload' => ['order_id' => $orderA->id, 'provider_id' => $provider->id],
            ],
            [
                'action' => 'assign_provider',
                'user_id' => $admin->id,
                'payload' => ['order_id' => $orderB->id, 'provider_id' => $provider->id],
            ],
        ]);

        $this->assertCount(1, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $rejected = array_values(array_filter($outcomes, fn (array $row) => $row['status'] === 'rejected'));
        $this->assertCount(1, $rejected);
        $this->assertSame(BookingException::class, $rejected[0]['exception']);

        $this->assertSame(1, OrderAssignment::query()->count());
        $this->assertSame(1, Order::query()->where('status', OrderStatus::Assigned->value)->count());
        $this->assertSame(1, Order::query()->where('status', OrderStatus::Pending->value)->count());
        $this->assertSame(3, OrderStatusLog::query()->count());
    }

    public function test_competing_assignments_to_the_same_order_allow_only_one_provider(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $providerA = $this->makeProvider([$service->id], [$area->id]);
        $providerB = $this->makeProvider([$service->id], [$area->id]);
        $admin = $this->makeUser('admin');
        $order = $this->createPendingOrder($this->makeUser('customer'), $area, $slot, $service, $this->dateFromToday(1));

        $outcomes = $this->runConcurrentWorkers([
            [
                'action' => 'assign_provider',
                'user_id' => $admin->id,
                'payload' => ['order_id' => $order->id, 'provider_id' => $providerA->id],
            ],
            [
                'action' => 'assign_provider',
                'user_id' => $admin->id,
                'payload' => ['order_id' => $order->id, 'provider_id' => $providerB->id],
            ],
        ]);

        $this->assertCount(1, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $rejected = array_values(array_filter($outcomes, fn (array $row) => $row['status'] === 'rejected'));
        $this->assertCount(1, $rejected);
        $this->assertSame(BookingException::class, $rejected[0]['exception']);

        $this->assertSame(1, OrderAssignment::query()->count());
        $this->assertSame(2, OrderStatusLog::query()->count());
    }

    public function test_duplicate_booking_requests_with_same_idempotency_key_return_the_original_order(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $this->makeProvider([$service->id], [$area->id]);
        $this->makeProvider([$service->id], [$area->id]);

        $customer = $this->makeUser('customer');
        $address = $this->makeAddress($customer, $area);
        $key = (string) Str::uuid();
        $payload = $this->bookingPayload($service, $address, $slot, ['idempotency_key' => $key]);

        $outcomes = $this->runConcurrentWorkers([
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
        ]);

        $this->assertCount(3, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $orderIds = array_values(array_unique(array_column($outcomes, 'order_id')));
        $this->assertCount(1, $orderIds);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame(1, OrderStatusLog::query()->count());
    }

    public function test_duplicate_booking_requests_at_capacity_and_coupon_limit_still_return_the_original_order(): void
    {
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $this->makeProvider([$service->id], [$area->id]);

        Coupon::create([
            'code' => 'LAST1',
            'discount_type' => 'percentage',
            'discount_value' => '10.00',
            'minimum_order_amount' => '0.00',
            'global_usage_limit' => 1,
            'per_customer_usage_limit' => 1,
            'is_active' => true,
        ]);

        $customer = $this->makeUser('customer');
        $address = $this->makeAddress($customer, $area);
        $key = (string) Str::uuid();
        $payload = $this->bookingPayload($service, $address, $slot, [
            'coupon_code' => 'LAST1',
            'idempotency_key' => $key,
        ]);

        $outcomes = $this->runConcurrentWorkers([
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
            ['action' => 'place_booking', 'user_id' => $customer->id, 'payload' => $payload],
        ]);

        $this->assertCount(3, array_filter($outcomes, fn (array $row) => $row['status'] === 'ok'));
        $orderIds = array_values(array_unique(array_column($outcomes, 'order_id')));
        $this->assertCount(1, $orderIds);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderItem::query()->count());
        $this->assertSame(1, OrderStatusLog::query()->count());
        $this->assertSame(1, CouponUsage::query()->count());
    }

    private function createPendingOrder(
        User $customer,
        ServiceArea $area,
        TimeSlot $slot,
        Service $service,
        string $date,
    ): Order {
        $address = $this->makeAddress($customer, $area);

        $order = Order::forceCreate([
            'order_number' => 'HS-CONC-'.Str::upper(Str::random(6)),
            'customer_id' => $customer->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $area->id,
            'address_snapshot' => $address->snapshot(),
            'time_slot_id' => $slot->id,
            'scheduled_date' => $date,
            'status' => OrderStatus::Pending->value,
            'currency' => config('marketplace.currency'),
            'discount_amount' => '0.00',
            'commission_rate_snapshot' => config('marketplace.commission_rate'),
        ]);

        OrderItem::forceCreate([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'quantity' => 1,
            'unit_price_snapshot' => $service->base_price,
            'visiting_fee_snapshot' => $service->visiting_fee,
        ]);

        return $order->refresh();
    }

    /**
     * @param  array<int, array{action: string, user_id: int, payload: array<string, mixed>}>  $tasks
     * @return array<int, array<string, mixed>>
     */
    private function runConcurrentWorkers(array $tasks): array
    {
        $worker = base_path('tests/bin/concurrency_worker.php');
        $startAtUs = (int) (microtime(true) * 1_000_000) + 400_000;
        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'CACHE_STORE' => 'array',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'BROADCAST_CONNECTION' => 'null',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
            'NIGHTWATCH_ENABLED' => 'false',
        ];

        $results = Process::pool(function (Pool $pool) use ($tasks, $worker, $startAtUs, $env): void {
            foreach ($tasks as $task) {
                $payload = json_encode($task + ['start_at_us' => $startAtUs], JSON_THROW_ON_ERROR);

                $pool->path(base_path())
                    ->env($env)
                    ->timeout(30)
                    ->input($payload)
                    ->command([PHP_BINARY, $worker]);
            }
        })->wait();

        $decoded = [];

        foreach ($results as $result) {
            $this->assertTrue(
                $result->successful(),
                "Concurrency worker failed ({$result->exitCode()}): {$result->errorOutput()} {$result->output()}",
            );

            $line = trim($result->output());
            $data = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $this->assertIsArray($data);
            $decoded[] = $data;
        }

        return $decoded;
    }
}
