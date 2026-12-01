<?php

use App\Http\Controllers\Mobile\OldLoanController;
use App\Http\Middleware\Mobile\MobileSubmitOnce;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Web old-loans routes are gated by can:dhiran.create (list included), so these are too.
Route::get('/old-loans', [OldLoanController::class, 'index'])->middleware('can:dhiran.create');
Route::post('/old-loans', [OldLoanController::class, 'store'])->middleware(['can:dhiran.create', 'throttle:20,1,mobile-old-loan', MobileSubmitOnce::class]);
