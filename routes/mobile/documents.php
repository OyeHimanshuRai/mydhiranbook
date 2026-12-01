<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Every route needs its own can:dhiran.* middleware; money/record-creating writes also
// need throttle + App\Http\Middleware\Mobile\MobileSubmitOnce (see routes/mobile/loans.php for the pattern).

use App\Http\Controllers\Mobile\DocumentController;

// Receipts and certificates: the web's own printable pages (same views, same permission, same activity-log line), served to the app as self-contained HTML. The app turns them into a PDF.
Route::middleware(['can:dhiran.view', 'throttle:60,1,mobile-documents'])->whereNumber('loan')->group(function () {
    Route::get('/loans/{loan}/documents', [DocumentController::class, 'index']);
    Route::get('/loans/{loan}/documents/payment_receipt/{payment}', [DocumentController::class, 'paymentReceipt'])->whereNumber('payment');
    Route::get('/loans/{loan}/documents/{key}', [DocumentController::class, 'show'])->whereIn('key', ['pledge_receipt', 'closure_certificate', 'forfeiture_notice', 'item_tag']);
});
