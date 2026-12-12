<?php

declare(strict_types=1);

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Exceptions\BookingException;
use App\Exceptions\CouponException;
use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = (string) config('database.default');
$database = (string) config("database.connections.{$connection}.database");

if (! $app->environment('testing') || $connection !== 'pgsql' || ! str_contains(strtolower($database), 'test')) {
    fwrite(STDERR, "Refusing to run concurrency worker against non-test database '{$database}' on '{$connection}'.\n");
    exit(2);
}

$raw = stream_get_contents(STDIN);
$input = json_decode($raw ?: '', true);

if (! is_array($input) || ! isset($input['action'])) {
    fwrite(STDERR, "Invalid JSON payload for concurrency worker.\n");
    exit(2);
}

// Open the PostgreSQL connection before the barrier so all workers hit the lock together.
DB::connection('pgsql')->getPdo();

$startAtUs = (int) ($input['start_at_us'] ?? 0);

while ($startAtUs > 0) {
    $nowUs = (int) (microtime(true) * 1_000_000);
    $remainingUs = $startAtUs - $nowUs;

    if ($remainingUs <= 0) {
        break;
    }

    usleep(min($remainingUs, 50_000));
}

try {
    $result = match ($input['action']) {
        'place_booking' => (function () use ($input): array {
            /** @var User $customer */
            $customer = User::query()->findOrFail((int) $input['user_id']);
            /** @var array<string, mixed> $payload */
            $payload = (array) ($input['payload'] ?? []);
            $order = app(PlaceBooking::class)->handle($customer, $payload);

            return [
                'status' => 'ok',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'order_status' => $order->status->value,
            ];
        })(),
        'assign_provider' => (function () use ($input): array {
            /** @var array<string, mixed> $payload */
            $payload = (array) ($input['payload'] ?? []);
            /** @var User $actor */
            $actor = User::query()->findOrFail((int) $input['user_id']);
            /** @var Order $order */
            $order = Order::query()->findOrFail((int) $payload['order_id']);
            /** @var Provider $provider */
            $provider = Provider::query()->findOrFail((int) $payload['provider_id']);
            $updated = app(OrderWorkflow::class)->assignProvider($order, $provider, $actor);

            return [
                'status' => 'ok',
                'order_id' => $updated->id,
                'order_number' => $updated->order_number,
                'order_status' => $updated->status->value,
                'provider_id' => $updated->provider_id,
            ];
        })(),
        default => throw new InvalidArgumentException('Unsupported concurrency worker action.'),
    };

    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (BookingException|CouponException $e) {
    echo json_encode([
        'status' => 'rejected',
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode([
        'status' => 'error',
        'exception' => $e::class,
        'message' => $e->getMessage(),
    ], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
