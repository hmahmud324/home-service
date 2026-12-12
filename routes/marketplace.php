<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\Customer;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Provider;
use App\Http\Controllers\SslCommerzController;
use App\Http\Middleware\AdminActivityAudit;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ShareMarketplaceProps;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Home Service Marketplace routes
|--------------------------------------------------------------------------
| Loaded from routes/web.php with:  require __DIR__.'/marketplace.php';
| This file defines "/" (home) and "/dashboard" itself, so delete the starter kit's
| versions of those two routes from routes/web.php (see docs/SETUP_WINDOWS.md).
*/

$authed = config('marketplace.require_verified_email') ? ['auth', 'verified'] : ['auth'];

Route::middleware([ShareMarketplaceProps::class])->group(function () use ($authed) {

    Route::post('/payments/sslcommerz/success', [SslCommerzController::class, 'success'])
        ->middleware('throttle:30,1')->name('payments.sslcommerz.success');
    Route::post('/payments/sslcommerz/fail', [SslCommerzController::class, 'fail'])
        ->middleware('throttle:30,1')->name('payments.sslcommerz.fail');
    Route::post('/payments/sslcommerz/cancel', [SslCommerzController::class, 'cancel'])
        ->middleware('throttle:30,1')->name('payments.sslcommerz.cancel');
    Route::post('/payments/sslcommerz/ipn', [SslCommerzController::class, 'ipn'])
        ->middleware('throttle:60,1')->name('payments.sslcommerz.ipn');

    // ---- Public
    Route::get('/', [CatalogueController::class, 'home'])->name('home');
    Route::get('/services', [CatalogueController::class, 'index'])->name('services.index');
    Route::get('/services/{service:slug}', [CatalogueController::class, 'show'])->name('services.show');

    Route::middleware('guest')->group(function () {
        Route::get('/become-a-provider', [Provider\ApplicationController::class, 'create'])->name('provider.apply');
        Route::post('/become-a-provider', [Provider\ApplicationController::class, 'store'])
            ->middleware('throttle:5,1')->name('provider.apply.store');
    });

    // ---- Signed in
    Route::middleware($authed)->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        // Shared inbox: every signed-in role reads only their own notifications.
        Route::middleware(EnsureRole::class.':customer,provider,admin')->group(function () {
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
        });

        // Customer
        Route::middleware(EnsureRole::class.':customer')->group(function () {
            Route::get('/customer', Customer\DashboardController::class)->name('customer.dashboard');

            Route::get('/customer/addresses', [Customer\AddressController::class, 'index'])->name('customer.addresses.index');
            Route::post('/customer/addresses', [Customer\AddressController::class, 'store'])->name('customer.addresses.store');
            Route::put('/customer/addresses/{address}', [Customer\AddressController::class, 'update'])->name('customer.addresses.update');
            Route::delete('/customer/addresses/{address}', [Customer\AddressController::class, 'destroy'])->name('customer.addresses.destroy');
            Route::post('/customer/addresses/{address}/default', [Customer\AddressController::class, 'setDefault'])->name('customer.addresses.default');

            Route::get('/book', [Customer\BookingController::class, 'create'])->name('customer.book');
            Route::post('/book/quote', [Customer\BookingController::class, 'quote'])->middleware('throttle:60,1')->name('customer.book.quote');
            Route::post('/book', [Customer\BookingController::class, 'store'])->middleware('throttle:10,1')->name('customer.book.store');

            Route::get('/customer/orders', [Customer\OrderController::class, 'index'])->name('customer.orders.index');
            Route::get('/customer/orders/{order:order_number}', [Customer\OrderController::class, 'show'])->name('customer.orders.show');
            Route::post('/customer/orders/{order:order_number}/cancel', [Customer\OrderController::class, 'cancel'])->name('customer.orders.cancel');
            Route::post('/customer/orders/{order:order_number}/payment', [Customer\OrderController::class, 'pay'])->middleware('throttle:10,1')->name('customer.orders.payment');
            Route::post('/customer/orders/{order:order_number}/review', [Customer\OrderController::class, 'review'])->name('customer.orders.review');
            Route::post('/customer/orders/{order:order_number}/disputes', [Customer\OrderController::class, 'submitDispute'])
                ->middleware('throttle:5,1')->name('customer.orders.disputes.store');
        });

        // Provider
        Route::middleware(EnsureRole::class.':provider')->prefix('provider')->name('provider.')->group(function () {
            Route::get('/', Provider\DashboardController::class)->name('dashboard');
            Route::get('/profile', [Provider\ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profile', [Provider\ProfileController::class, 'update'])->name('profile.update');

            Route::get('/availability', [Provider\AvailabilityController::class, 'index'])->name('availability.index');
            Route::post('/availability', [Provider\AvailabilityController::class, 'store'])->name('availability.store');
            Route::delete('/availability/{block}', [Provider\AvailabilityController::class, 'destroy'])->name('availability.destroy');
            Route::get('/wallet', Provider\WalletController::class)->name('wallet.index');

            Route::get('/jobs/{order:order_number}', [Provider\JobController::class, 'show'])->name('jobs.show');
            Route::post('/jobs/{order:order_number}/accept', [Provider\JobController::class, 'accept'])->name('jobs.accept');
            Route::post('/jobs/{order:order_number}/reject', [Provider\JobController::class, 'reject'])->name('jobs.reject');
            Route::post('/jobs/{order:order_number}/start', [Provider\JobController::class, 'start'])->name('jobs.start');
            Route::post('/jobs/{order:order_number}/complete', [Provider\JobController::class, 'complete'])->name('jobs.complete');
        });

        // Admin
        Route::middleware([EnsureRole::class.':admin', AdminActivityAudit::class])->prefix('admin')->name('admin.')->group(function () {
            Route::get('/', Admin\DashboardController::class)->name('dashboard');
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
            Route::get('/activity-log', [Admin\ActivityLogController::class, 'index'])->name('activity-log.index');

            Route::get('/providers', [Admin\ProviderController::class, 'index'])->name('providers.index');
            Route::get('/providers/{provider}', [Admin\ProviderController::class, 'show'])->name('providers.show');
            Route::post('/providers/{provider}/status', [Admin\ProviderController::class, 'updateStatus'])->name('providers.status');
            Route::post('/providers/{provider}/wallet/settlements', [Admin\ProviderController::class, 'settleCommission'])->name('providers.wallet.settlements');
            Route::post('/providers/{provider}/payouts', [Admin\ProviderController::class, 'initiatePayout'])->middleware('throttle:20,1')->name('providers.payouts.store');
            Route::post('/providers/{provider}/payouts/{payout}/status', [Admin\ProviderController::class, 'updatePayout'])->name('providers.payouts.status');
            Route::post('/providers/{provider}/payouts/{payout}/returns', [Admin\ProviderController::class, 'recordPayoutReturn'])->middleware('throttle:20,1')->name('providers.payouts.returns.store');

            Route::get('/orders', [Admin\OrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/{order:order_number}', [Admin\OrderController::class, 'show'])->name('orders.show');
            Route::post('/orders/{order:order_number}/assign', [Admin\OrderController::class, 'assign'])->name('orders.assign');
            Route::post('/orders/{order:order_number}/reassign', [Admin\OrderController::class, 'reassign'])->name('orders.reassign');
            Route::post('/orders/{order:order_number}/cancel', [Admin\OrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('/orders/{order:order_number}/disputes', [Admin\DisputeController::class, 'store'])->name('orders.disputes.store');
            Route::post('/orders/{order:order_number}/refunds', [Admin\RefundController::class, 'store'])->name('orders.refunds.store');
            Route::post('/orders/{order:order_number}/refunds/{gatewayRefundAttempt}/reconcile', [Admin\RefundController::class, 'reconcile'])->name('orders.refunds.reconcile');

            Route::get('/disputes', [Admin\DisputeController::class, 'index'])->name('disputes.index');
            Route::get('/disputes/{dispute}', [Admin\DisputeController::class, 'show'])->name('disputes.show');
            Route::get('/disputes/{dispute}/evidence/{evidence}', [Admin\DisputeController::class, 'evidence'])->name('disputes.evidence');
            Route::put('/disputes/{dispute}', [Admin\DisputeController::class, 'update'])->name('disputes.update');

            Route::get('/catalogue', [Admin\CatalogueController::class, 'index'])->name('catalogue');
            Route::post('/categories', [Admin\CatalogueController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [Admin\CatalogueController::class, 'updateCategory'])->name('categories.update');
            Route::post('/services', [Admin\CatalogueController::class, 'storeService'])->name('services.store');
            Route::put('/services/{service}', [Admin\CatalogueController::class, 'updateService'])->name('services.update');
            Route::post('/areas', [Admin\CatalogueController::class, 'storeArea'])->name('areas.store');
            Route::put('/areas/{area}', [Admin\CatalogueController::class, 'updateArea'])->name('areas.update');

            Route::get('/time-slots', [Admin\TimeSlotController::class, 'index'])->name('time-slots.index');
            Route::post('/time-slots', [Admin\TimeSlotController::class, 'store'])->name('time-slots.store');
            Route::put('/time-slots/{timeSlot}', [Admin\TimeSlotController::class, 'update'])->name('time-slots.update');

            Route::get('/coupons', [Admin\CouponController::class, 'index'])->name('coupons.index');
            Route::post('/coupons', [Admin\CouponController::class, 'store'])->name('coupons.store');
            Route::put('/coupons/{coupon}', [Admin\CouponController::class, 'update'])->name('coupons.update');
        });
    });
});
