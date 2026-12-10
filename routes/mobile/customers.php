<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Add routes here; each needs its own can:dhiran.* middleware.

use App\Http\Controllers\Mobile\CustomerController;
use App\Http\Controllers\Mobile\CustomerWriteController;

Route::get('/customers', [CustomerController::class, 'index'])->middleware('can:dhiran.view');
Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('can:dhiran.view')->whereNumber('customer');

// Writes: permission first (an unauthorised caller never burns a key), then a per-user throttle, then submit-once (idempotency_key).
Route::middleware(['can:dhiran.create', 'throttle:20,1,mobile-customer-write', \App\Http\Middleware\Mobile\MobileSubmitOnce::class])->group(function () {
    Route::post('/customers', [CustomerWriteController::class, 'store']);
    Route::put('/customers/{customer}', [CustomerWriteController::class, 'update'])->whereNumber('customer');
});
// The edit form's data (first / last name, masked KYC); needs the same right as saving it.
Route::get('/customers/{customer}/edit', [CustomerWriteController::class, 'edit'])->middleware(['can:dhiran.create', 'throttle:60,1,mobile-customer-edit'])->whereNumber('customer');
// The photo is a private file: uploaded as multipart, read with the same signed-in token (never a token in a URL).
Route::post('/customers/{customer}/photo', [CustomerWriteController::class, 'photoStore'])->middleware(['can:dhiran.create', 'throttle:20,1,mobile-customer-photo'])->whereNumber('customer');
Route::get('/customers/{customer}/photo', [CustomerWriteController::class, 'photoShow'])->middleware(['can:dhiran.view', 'throttle:240,1,mobile-customer-photo-read'])->whereNumber('customer');
