<?php

use App\Actions\Orders\OrderWorkflow;
use App\Models\Order;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    Order::query()
        ->where('payment_method', 'sslcommerz')
        ->where('status', 'pending')
        ->where('created_at', '<=', now()->subMinutes((int) config('sslcommerz.hold_minutes')))
        ->whereHas('payment', fn ($query) => $query->where('status', 'pending'))
        ->orderBy('id')
        ->limit(100)
        ->get()
        ->each(fn (Order $order) => app(OrderWorkflow::class)->expireUnpaidOrder($order));
})->everyMinute()->name('expire-unpaid-sslcommerz-payments')->withoutOverlapping(2);
