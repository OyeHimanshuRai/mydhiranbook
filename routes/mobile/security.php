<?php

use App\Http\Controllers\Mobile\CustomerWriteController;
use App\Http\Controllers\Mobile\SecurityController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1).
// The person's own password and name: no dhiran.* permission (any signed-in user), like the devices list. Throttled hard; the password route also
// has its own wrong-guess lockout in the controller.
Route::post('/account/password', [SecurityController::class, 'changePassword'])->middleware('throttle:10,1,mobile-password-change');
Route::patch('/account/profile', [SecurityController::class, 'updateProfile'])->middleware('throttle:10,1,mobile-profile-update');

// Remove a customer's photo: same right as the web route (DELETE /borrowers/{customer}/photo).
Route::delete('/customers/{customer}/photo', [CustomerWriteController::class, 'photoDestroy'])->middleware(['can:dhiran.create', 'throttle:20,1,mobile-customer-photo'])->whereNumber('customer');

// The loan's whole activity log (the loan page only carries the newest lines): same right as the web log (dhiran.audit). No export on the phone.
Route::get('/loans/{loan}/activity', [SecurityController::class, 'activity'])->middleware(['can:dhiran.audit', 'throttle:60,1,mobile-loan-activity'])->whereNumber('loan');
