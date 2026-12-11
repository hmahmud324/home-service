<?php

/*
|--------------------------------------------------------------------------
| Home Service Marketplace settings
|--------------------------------------------------------------------------
| Every value marked DECISION REQUIRED is a development default taken from
| docs/HOME_SERVICE_MARKETPLACE_PROJECT_SPEC.md section 15. Confirm the real
| business rule, record it in DECISIONS.md, then change it here (or in .env).
*/

return [
    'currency' => env('MARKETPLACE_CURRENCY', 'BDT'),
    'timezone' => env('MARKETPLACE_TIMEZONE', 'Asia/Dhaka'),

    // DECISION REQUIRED: commission rate (percent) and basis. Snapshotted on each order.
    'commission_rate' => env('MARKETPLACE_COMMISSION_RATE', '15.00'),

    // DECISION REQUIRED: must a provider accept an assignment? false = admin assignment auto-accepts.
    'provider_acceptance_required' => env('MARKETPLACE_PROVIDER_ACCEPTANCE', true),

    // DECISION REQUIRED: require verified email before marketplace activity.
    'require_verified_email' => env('MARKETPLACE_REQUIRE_VERIFIED_EMAIL', false),

    'booking' => [
        'max_days_ahead' => 30,
        'max_items' => 10,
        'max_quantity' => 10,
    ],

    // DECISION REQUIRED: do coupons discount the visiting fee too?
    'coupon_applies_to_visiting_fee' => false,

    // DECISION REQUIRED: cancellation windows, fees, refunds. Only the basics exist so far.
    'cancellation' => [
        'customer_cancellable_statuses' => ['pending', 'assigned', 'accepted'],
        'restore_coupon_before_work_starts' => true,
    ],
];
