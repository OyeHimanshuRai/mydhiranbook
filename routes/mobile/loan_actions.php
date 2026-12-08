<?php

use App\Http\Controllers\Mobile\LoanActionController as A;
use App\Http\Middleware\Mobile\MobileSubmitOnce;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Same permissions as routes/dhiran.php; each write gets the permission
// first (an unauthorised caller never burns a key), then a per-user throttle, then submit-once (idempotency_key).
Route::get('/loans/{loan}/release-preview', [A::class, 'releasePreview'])->middleware(['can:dhiran.release', 'throttle:60,1,mobile-release-preview'])->whereNumber('loan');
Route::get('/loans/{loan}/renew-preview', [A::class, 'renewPreview'])->middleware(['can:dhiran.renew', 'throttle:60,1,mobile-renew-preview'])->whereNumber('loan');

Route::post('/loans/{loan}/release-item', [A::class, 'releaseItem'])->middleware(['can:dhiran.release', 'throttle:20,1,mobile-release', MobileSubmitOnce::class])->whereNumber('loan');
Route::post('/loans/{loan}/renew', [A::class, 'renew'])->middleware(['can:dhiran.renew', 'throttle:20,1,mobile-renew', MobileSubmitOnce::class])->whereNumber('loan');
Route::post('/loans/{loan}/cancel', [A::class, 'cancel'])->middleware(['can:dhiran.cancel', 'throttle:20,1,mobile-loan-status', MobileSubmitOnce::class])->whereNumber('loan');
Route::post('/loans/{loan}/activate', [A::class, 'activate'])->middleware(['can:dhiran.create', 'throttle:20,1,mobile-loan-status', MobileSubmitOnce::class])->whereNumber('loan');
Route::middleware(['can:dhiran.forfeit', 'throttle:20,1,mobile-forfeit', MobileSubmitOnce::class])->whereNumber('loan')->group(function () {
    Route::post('/loans/{loan}/send-notice', [A::class, 'sendNotice']);
    Route::post('/loans/{loan}/forfeit', [A::class, 'forfeit']);
});
