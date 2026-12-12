<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

require __DIR__.'/settings.php';
require __DIR__.'/social_auth.php';
require __DIR__.'/marketplace.php';
