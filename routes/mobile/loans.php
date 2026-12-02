<?php

use App\Http\Controllers\Mobile\LoanController;
use App\Http\Controllers\Mobile\LoanDetailController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1).
Route::get('/loans', [LoanController::class, 'index'])->middleware('can:dhiran.view');
Route::get('/loans/{loan}', [LoanDetailController::class, 'show'])->middleware('can:dhiran.view')->whereNumber('loan');

// Money actions: permission first (so an unauthorised caller never burns a key), then a per-user throttle, then submit-once (idempotency_key).
Route::get('/loans/{loan}/interest-preview', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'interestPreview'])->middleware(['can:dhiran.pay', 'throttle:60,1,mobile-pay-preview'])->whereNumber('loan');
Route::get('/loans/{loan}/pre-close-preview', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'preClosePreview'])->middleware(['can:dhiran.pay', 'throttle:60,1,mobile-pay-preview'])->whereNumber('loan');
Route::middleware(['can:dhiran.pay', 'throttle:20,1,mobile-pay', \App\Http\Middleware\Mobile\MobileSubmitOnce::class])->whereNumber('loan')->group(function () {
    Route::post('/loans/{loan}/pay-interest', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'payInterest']);
    Route::post('/loans/{loan}/pay-installment', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'payInstallment']);
    Route::post('/loans/{loan}/repay', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'repay']);
    Route::post('/loans/{loan}/pre-close', [\App\Http\Controllers\Mobile\LoanPaymentController::class, 'preClose']);
});
