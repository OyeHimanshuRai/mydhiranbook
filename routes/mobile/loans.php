<?php

use App\Http\Controllers\Mobile\LoanController;
use App\Http\Controllers\Mobile\LoanDetailController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1).
Route::get('/loans', [LoanController::class, 'index'])->middleware('can:dhiran.view');
Route::get('/loans/{loan}', [LoanDetailController::class, 'show'])->middleware('can:dhiran.view')->whereNumber('loan');
