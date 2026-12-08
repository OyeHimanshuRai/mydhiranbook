<?php

use App\Http\Controllers\Mobile\AccountController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Every route needs its own can:dhiran.* middleware; money/record-creating writes also
// need throttle + App\Http\Middleware\Mobile\MobileSubmitOnce (see routes/mobile/loans.php for the pattern).
Route::get('/referral', [AccountController::class, 'referral'])->middleware('can:dhiran.view');
Route::get('/access', [AccountController::class, 'access'])->middleware('can:dhiran.view');
// Own devices only (scoped to the caller in the controller), so no dhiran.* permission: any signed-in user may see and end their own sessions.
Route::get('/sessions', [AccountController::class, 'sessions']);
// Not a record-creating write (ending your own session is naturally repeatable), so throttle only, no idempotency key.
Route::delete('/sessions/{id}', [AccountController::class, 'revoke'])->middleware('throttle:20,1,mobile-session-revoke')->whereNumber('id');
