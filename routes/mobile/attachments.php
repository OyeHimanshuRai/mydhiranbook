<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Every route needs its own can:dhiran.* middleware; money/record-creating writes also
// need throttle + App\Http\Middleware\Mobile\MobileSubmitOnce (see routes/mobile/loans.php for the pattern).

use App\Http\Controllers\Mobile\AttachmentController;

// Evidence files. Delete works only before the loan is approved. The file stream is behind the same auth as everything else (no public URL).
Route::get('/loans/{loan}/attachments', [AttachmentController::class, 'index'])->middleware('can:dhiran.view')->whereNumber('loan');
Route::post('/loans/{loan}/attachments', [AttachmentController::class, 'store'])->middleware(['can:dhiran.create', 'throttle:60,1,mobile-upload'])->whereNumber('loan');
Route::delete('/loans/{loan}/attachments/{attachment}', [AttachmentController::class, 'destroy'])->middleware(['can:dhiran.create', 'throttle:30,1,mobile-attachment-delete'])->whereNumber('loan')->whereNumber('attachment');
Route::get('/attachments/{attachment}/file', [AttachmentController::class, 'file'])->middleware(['can:dhiran.view', 'throttle:240,1,mobile-file'])->whereNumber('attachment');
