<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Add routes here; each needs its own can:dhiran.* middleware.

use App\Http\Controllers\Mobile\CustomerController;

Route::get('/customers', [CustomerController::class, 'index'])->middleware('can:dhiran.view');
Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('can:dhiran.view');
