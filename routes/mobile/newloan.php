<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Every route needs its own can:dhiran.* middleware; money/record-creating writes also
// need throttle + App\Http\Middleware\Mobile\MobileSubmitOnce (see routes/mobile/loans.php for the pattern).

use App\Http\Controllers\Mobile\NewLoanController;
use App\Http\Middleware\Mobile\MobileSubmitOnce;

// The server's live numbers while the form is filled (nothing is saved), and the borrower picker.
Route::get('/new-loan/options', [NewLoanController::class, 'options'])->middleware(['can:dhiran.create', 'throttle:60,1,mobile-new-loan-options']);
Route::post('/loans/preview', [NewLoanController::class, 'preview'])->middleware(['can:dhiran.create', 'throttle:120,1,mobile-loan-preview']);
Route::get('/borrowers/search', [NewLoanController::class, 'borrowers'])->middleware(['can:dhiran.create', 'throttle:60,1,mobile-borrower-search']);

// Create: permission first (an unauthorised caller never burns a key), then a per-user throttle, then submit-once.
Route::post('/loans', [NewLoanController::class, 'store'])->middleware(['can:dhiran.create', 'throttle:20,1,mobile-new-loan', MobileSubmitOnce::class]);

// Form drafts (raw whitelisted form fields only; the web controller drops anything else, so never a customer, PAN or ID).
Route::prefix('drafts')->middleware(['can:dhiran.create', 'throttle:120,1,mobile-drafts'])->where(['form' => 'new-loan|new-borrower'])->group(function () {
    Route::get('/{form}', [NewLoanController::class, 'showDraft']);
    Route::put('/{form}', [NewLoanController::class, 'saveDraft']);
    Route::delete('/{form}', [NewLoanController::class, 'deleteDraft']);
});
