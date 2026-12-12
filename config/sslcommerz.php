<?php

return [
    'store_id' => env('SSLCOMMERZ_STORE_ID'),
    'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
    'mode' => env('SSLCOMMERZ_MODE', 'sandbox'),
    'hold_minutes' => 15,
    'minimum_amount' => '10.00',
    'maximum_amount' => '500000.00',
];
