<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Every route needs its own can:dhiran.* middleware; money/record-creating writes also
// need throttle + App\Http\Middleware\Mobile\MobileSubmitOnce (see routes/mobile/loans.php for the pattern).

// Any signed-in shop user may register their own phone (the daily push itself only goes to people holding dhiran.view).
Route::post('/devices/push-token', [\App\Http\Controllers\Mobile\DeviceController::class, 'storePushToken'])->middleware('throttle:10,1,mobile-push-token');
Route::delete('/devices/push-token', [\App\Http\Controllers\Mobile\DeviceController::class, 'clearPushToken'])->middleware('throttle:10,1,mobile-push-token-clear');
