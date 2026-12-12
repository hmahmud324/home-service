<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])
        ->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('google.callback');
    Route::get('/register/google/phone', [GoogleAuthController::class, 'register'])
        ->name('google.register');
    Route::post('/register/google/phone', [GoogleAuthController::class, 'complete'])
        ->name('google.register.complete');
});
