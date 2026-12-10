<?php

use App\Http\Controllers\Mobile\NewLoanController;
use App\Http\Controllers\Mobile\OldLoanController;
use App\Http\Controllers\Mobile\OldLoanImportController;
use App\Http\Middleware\Mobile\MobileSubmitOnce;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Web old-loans routes are gated by can:dhiran.import (list included), so these are too.
Route::get('/old-loans', [OldLoanController::class, 'index'])->middleware('can:dhiran.import');
// The old-loan form needs the same read-only numbers and borrower picker as a new loan, but under the import permission
// (a role can bring in paper loans without being allowed to give new ones).
Route::get('/old-loans/options', [NewLoanController::class, 'options'])->middleware(['can:dhiran.import', 'throttle:60,1,mobile-new-loan-options']);
Route::get('/old-loans/borrowers', [NewLoanController::class, 'borrowers'])->middleware(['can:dhiran.import', 'throttle:60,1,mobile-borrower-search']);
Route::post('/old-loans', [OldLoanController::class, 'store'])->middleware(['can:dhiran.import', 'throttle:20,1,mobile-old-loan', MobileSubmitOnce::class]);

// CSV import (the web's template, preview and bring-in). Template is read-only; the preview keeps a private file; only the confirm writes (idempotent, one file = one confirm).
Route::get('/old-loans/import/template', [OldLoanImportController::class, 'template'])->middleware(['can:dhiran.import', 'throttle:30,1,mobile-old-import-template']);
Route::post('/old-loans/import', [OldLoanImportController::class, 'preview'])->middleware(['can:dhiran.import', 'throttle:10,1,mobile-old-import']);
Route::post('/old-loans/import/{token}', [OldLoanImportController::class, 'confirm'])->whereUuid('token')->middleware(['can:dhiran.import', 'throttle:10,1,mobile-old-import-confirm', MobileSubmitOnce::class]);
