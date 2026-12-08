<?php
use Illuminate\Support\Facades\Route;
    Route::middleware(['auth','dhiran.verified','shop.exists','shop','can:dhiran.view'])->get('/dhiran',[\App\Http\Controllers\DhiranController::class,'dashboard'])->name('dhiran.dashboard');
    Route::prefix('dhiran')->name('dhiran.')->middleware(['shop', 'throttle:dhiran-work'])->group(function () {
        // Dashboard & Activation — no dhiran.enabled check (dashboard shows activation page)
        Route::post('/activate', [\App\Http\Controllers\DhiranController::class, 'activate'])->middleware('can:dhiran.settings')->name('activate');
        Route::get('/referrals', [\App\Http\Controllers\DhiranReferralController::class, 'index'])->middleware('can:dhiran.view')->name('referrals');

        // All remaining routes require dhiran to be enabled
        Route::middleware(['dhiran.enabled'])->group(function () {
            // Loan CRUD — create permission
            Route::get('/create', [\App\Http\Controllers\DhiranController::class, 'create'])->middleware('can:dhiran.create')->name('create');
            Route::post('/', [\App\Http\Controllers\DhiranController::class, 'store'])->middleware('can:dhiran.create')->name('store');
            Route::post('/preview', [\App\Http\Controllers\DhiranPreviewController::class, 'create'])->middleware('can:dhiran.create')->name('preview');
            Route::prefix('drafts')->middleware('can:dhiran.create')->group(function () {
                Route::get('/{form}', [\App\Http\Controllers\DhiranDraftController::class, 'show'])->whereIn('form', ['new-loan', 'new-borrower'])->name('drafts.show');
                Route::put('/{form}', [\App\Http\Controllers\DhiranDraftController::class, 'save'])->whereIn('form', ['new-loan', 'new-borrower'])->name('drafts.save');
                Route::delete('/{form}', [\App\Http\Controllers\DhiranDraftController::class, 'destroy'])->whereIn('form', ['new-loan', 'new-borrower'])->name('drafts.destroy');
            });

            // Inline borrower creation from the New Loan page (Dhiran-scoped).
            Route::post('/customers', [\App\Http\Controllers\DhiranController::class, 'storeCustomer'])->middleware('can:dhiran.create')->name('customers.store');
            // New Loan borrower picker: at most 8 active matches for what was typed (declared before /borrowers/{customer}).
            Route::get('/borrowers/search', [\App\Http\Controllers\DhiranController::class, 'searchBorrowers'])->middleware(['can:dhiran.create', 'throttle:60,1'])->name('borrowers.search');
            // Command palette (Ctrl K): this shop's loans and customers by what was typed, 6 of each at most.
            Route::get('/palette', \App\Http\Controllers\DhiranPaletteController::class)->middleware(['can:dhiran.view', 'throttle:60,1,palette'])->name('palette');
            // Save a customer's details without a loan (declared before /borrowers/{customer}).
            Route::get('/borrowers/create', [\App\Http\Controllers\DhiranController::class, 'createCustomer'])->middleware('can:dhiran.create')->name('borrowers.create');
            // Correct a customer's details (shop-scoped binding; audited in the controller).
            Route::get('/borrowers/{customer}/edit', [\App\Http\Controllers\DhiranController::class, 'editCustomer'])->middleware('can:dhiran.create')->name('borrowers.edit');
            Route::put('/borrowers/{customer}', [\App\Http\Controllers\DhiranController::class, 'updateCustomer'])->middleware(['can:dhiran.create', 'throttle:30,1,customer-update'])->name('borrowers.update');

            // Private evidence attachments (item photos, ID proof, loan documents).
            Route::post('/attachments', [\App\Http\Controllers\DhiranController::class, 'storeAttachment'])->middleware('can:dhiran.create')->name('attachments.store');
            Route::get('/attachments/{attachment}', [\App\Http\Controllers\DhiranController::class, 'showAttachment'])->middleware('can:dhiran.view')->name('attachments.show');
            Route::delete('/loans/{loan}/attachments/{attachment}', [\App\Http\Controllers\DhiranController::class, 'destroyAttachment'])->middleware(['can:dhiran.create', 'throttle:30,1,attachment-delete'])->name('attachments.destroy');

            // Loan listing & detail — view permission
            Route::get('/loans', [\App\Http\Controllers\DhiranController::class, 'loans'])->middleware(['can:dhiran.view', 'report.password:export'])->name('loans');
            // Bulk item tags for the loans ticked on the Loans list (declared before /loans/{loan} so 'tags' is never taken for a loan).
            Route::get('/loans/tags', [\App\Http\Controllers\DhiranController::class, 'tags'])->middleware(['can:dhiran.view', 'throttle:30,1,bulk-tags'])->name('tags.bulk');
            Route::get('/loans/{loan}', [\App\Http\Controllers\DhiranController::class, 'show'])->middleware('can:dhiran.view')->name('show');
            // Activate a pending-evidence loan (evidence-gated in the service).
            Route::post('/loans/{loan}/activate', [\App\Http\Controllers\DhiranController::class, 'activateLoan'])->middleware('can:dhiran.create')->name('activate-loan');

            // Payments — pay permission
            Route::post('/loans/{loan}/pay-installment', [\App\Http\Controllers\DhiranController::class, 'payInstallment'])->middleware('can:dhiran.pay')->name('pay-installment');
            Route::post('/loans/{loan}/pay-interest', [\App\Http\Controllers\DhiranController::class, 'payInterest'])->middleware('can:dhiran.pay')->name('pay-interest');
            Route::post('/loans/{loan}/repay', [\App\Http\Controllers\DhiranController::class, 'repay'])->middleware('can:dhiran.pay')->name('repay');
            Route::post('/loans/{loan}/pre-close', [\App\Http\Controllers\DhiranController::class, 'preClose'])->middleware('can:dhiran.pay')->name('pre-close');
            Route::post('/loans/{loan}/close', [\App\Http\Controllers\DhiranController::class, 'close'])->middleware('can:dhiran.pay')->name('close');
            Route::post('/loans/{loan}/cancel', [\App\Http\Controllers\DhiranController::class, 'cancel'])->middleware('can:dhiran.cancel')->name('cancel');

            // A wrongly entered payment is undone with new opposite rows; the items' return is recorded after closing.
            Route::post('/loans/{loan}/payments/{payment}/reverse', [\App\Http\Controllers\DhiranController::class, 'reversePayment'])->middleware('can:dhiran.reverse_payment')->name('reverse-payment');
            Route::post('/loans/{loan}/handover', [\App\Http\Controllers\DhiranController::class, 'handover'])->middleware('can:dhiran.release')->name('handover');

            // Old Loans: bring a shop's running paper loans in, borrower and loan together (owner 2026-11-12)
            Route::get('/old-loans', [\App\Http\Controllers\DhiranOldLoanController::class, 'index'])->middleware('can:dhiran.import')->name('old-loans.index');
            Route::get('/old-loans/create', [\App\Http\Controllers\DhiranOldLoanController::class, 'create'])->middleware('can:dhiran.import')->name('old-loans.create');
            Route::post('/old-loans', [\App\Http\Controllers\DhiranOldLoanController::class, 'store'])->middleware('can:dhiran.import')->name('old-loans.store');
            Route::get('/old-loans/template', [\App\Http\Controllers\DhiranOldLoanController::class, 'template'])->middleware('can:dhiran.import')->name('old-loans.template');
            Route::get('/old-loans/upload', [\App\Http\Controllers\DhiranOldLoanController::class, 'uploadForm'])->middleware('can:dhiran.import')->name('old-loans.upload');
            Route::post('/old-loans/upload', [\App\Http\Controllers\DhiranOldLoanController::class, 'upload'])->middleware('can:dhiran.import')->name('old-loans.upload.store');
            Route::get('/old-loans/upload/{token}', [\App\Http\Controllers\DhiranOldLoanController::class, 'preview'])->middleware('can:dhiran.import')->name('old-loans.upload.preview');
            Route::post('/old-loans/upload/{token}', [\App\Http\Controllers\DhiranOldLoanController::class, 'confirmUpload'])->middleware('can:dhiran.import')->name('old-loans.upload.confirm');

            // Release item — release permission
            Route::post('/loans/{loan}/release-item', [\App\Http\Controllers\DhiranController::class, 'releaseItem'])->middleware('can:dhiran.release')->name('release-item');

            // Renew — renew permission
            Route::post('/loans/{loan}/renew', [\App\Http\Controllers\DhiranController::class, 'renew'])->middleware('can:dhiran.renew')->name('renew');
            Route::post('/loans/{loan}/renew-preview', [\App\Http\Controllers\DhiranPreviewController::class, 'renew'])->middleware('can:dhiran.renew')->name('renew-preview');

            // Forfeiture — forfeit permission
            Route::post('/loans/{loan}/send-notice', [\App\Http\Controllers\DhiranController::class, 'sendNotice'])->middleware('can:dhiran.forfeit')->name('send-notice');
            Route::post('/loans/{loan}/forfeit', [\App\Http\Controllers\DhiranController::class, 'forfeit'])->middleware('can:dhiran.forfeit')->name('forfeit');

            // Selling a forfeited item: owner only, reviewed on its own screen and confirmed with the password.
            Route::get('/loans/{loan}/items/{item}/sell', [\App\Http\Controllers\DhiranSaleController::class, 'review'])->middleware('can:dhiran.sell')->name('sale.review');
            Route::post('/loans/{loan}/items/{item}/sell', [\App\Http\Controllers\DhiranSaleController::class, 'store'])->middleware(['can:dhiran.sell', 'throttle:10,1,item-sale'])->name('sale.store');
            Route::post('/loans/{loan}/sales/{sale}/surplus', [\App\Http\Controllers\DhiranSaleController::class, 'surplus'])->middleware('can:dhiran.sell')->name('sale.surplus');

            // Printable documents — view permission
            Route::get('/loans/{loan}/activity', [\App\Http\Controllers\DhiranController::class, 'activity'])->middleware('can:dhiran.audit')->name('activity');
            Route::get('/loans/{loan}/activity/export', [\App\Http\Controllers\DhiranController::class, 'activityExport'])->middleware('can:dhiran.audit')->name('activity.export');
            Route::get('/loans/{loan}/tag', [\App\Http\Controllers\DhiranController::class, 'tag'])->middleware('can:dhiran.view')->name('tag');
            Route::get('/loans/{loan}/receipt', [\App\Http\Controllers\DhiranController::class, 'receipt'])->middleware('can:dhiran.view')->name('receipt');
            Route::get('/loans/{loan}/closure-certificate', [\App\Http\Controllers\DhiranController::class, 'closureCertificate'])->middleware('can:dhiran.view')->name('closure-certificate');
            Route::patch('/loans/{loan}/forfeiture-notice', [\App\Http\Controllers\DhiranController::class, 'updateForfeitureNotice'])->middleware('can:dhiran.forfeit')->name('forfeiture-notice.update');
            Route::get('/loans/{loan}/forfeiture-notice', [\App\Http\Controllers\DhiranController::class, 'forfeitureNotice'])->middleware('can:dhiran.view')->name('forfeiture-notice');
            Route::get('/loans/{loan}/payments/{payment}/receipt', [\App\Http\Controllers\DhiranController::class, 'paymentReceipt'])->middleware('can:dhiran.view')->name('payment-receipt');

            // Borrowers (Dhiran customer profiles) — view permission. Shop-scoped.
            Route::get('/borrowers/{customer}/photo', [\App\Http\Controllers\CustomerProfilePhotoController::class, 'show'])->middleware('can:dhiran.view')->name('borrowers.photo.show');
            Route::post('/borrowers/{customer}/photo', [\App\Http\Controllers\CustomerProfilePhotoController::class, 'store'])->middleware('can:dhiran.create')->name('borrowers.photo.store');
            Route::delete('/borrowers/{customer}/photo', [\App\Http\Controllers\CustomerProfilePhotoController::class, 'destroy'])->middleware('can:dhiran.create')->name('borrowers.photo.destroy');
            Route::get('/borrowers', [\App\Http\Controllers\DhiranController::class, 'borrowers'])->middleware(['can:dhiran.view', 'report.password:export'])->name('borrowers.index');
            Route::get('/borrowers/{customer}', [\App\Http\Controllers\DhiranController::class, 'borrowerProfile'])->middleware(['can:dhiran.view', 'report.password:export'])->name('borrowers.show');

            // Pledged item detail — view permission. Shop-scoped.
            Route::get('/items/{item}', [\App\Http\Controllers\DhiranController::class, 'itemDetail'])->middleware('can:dhiran.view')->name('items.show');

            // Legacy customer-loans route → redirect into the borrower profile (no duplicate page).
            Route::get('/customers/{customer}', function (\App\Models\Customer $customer) {
                return redirect()->route('dhiran.borrowers.show', $customer);
            })->middleware('can:dhiran.view')->name('customer-loans');

            // Settings — settings permission
            Route::get('/settings', [\App\Http\Controllers\DhiranController::class, 'settings'])->middleware('can:dhiran.settings')->name('settings');
            Route::patch('/settings', [\App\Http\Controllers\DhiranController::class, 'updateSettings'])->middleware('can:dhiran.settings')->name('settings.update');
            Route::get('/settings/receipt', [\App\Http\Controllers\DhiranReceiptSettingsController::class, 'edit'])->middleware('can:dhiran.settings')->name('settings.receipt.edit');
            Route::get('/settings/receipt/sample/{doc}', [\App\Http\Controllers\DhiranReceiptSettingsController::class, 'sample'])->middleware('can:dhiran.settings')->whereIn('doc', ['pledge', 'payment', 'notice', 'closure'])->name('settings.receipt.sample');
            Route::post('/notices/seen', [\App\Http\Controllers\DhiranNoticeSettingsController::class, 'seen'])->middleware('can:dhiran.view')->name('notices.seen');
            Route::get('/settings/notifications', [\App\Http\Controllers\DhiranNoticeSettingsController::class, 'edit'])->middleware('can:dhiran.settings')->name('settings.notices');
            Route::patch('/settings/notifications', [\App\Http\Controllers\DhiranNoticeSettingsController::class, 'update'])->middleware('can:dhiran.settings')->name('settings.notices.update');
            Route::patch('/settings/receipt', [\App\Http\Controllers\DhiranReceiptSettingsController::class, 'update'])->middleware('can:dhiran.settings')->name('settings.receipt');

            // Reports — reports permission
            Route::get('/reports', [\App\Http\Controllers\DhiranController::class, 'reports'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.index');
            Route::get('/reports/active', [\App\Http\Controllers\DhiranController::class, 'reportActive'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.active');
            Route::get('/reports/overdue', [\App\Http\Controllers\DhiranController::class, 'reportOverdue'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.overdue');
            Route::get('/reports/interest', [\App\Http\Controllers\DhiranController::class, 'reportInterest'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.interest');
            Route::get('/reports/forfeiture', [\App\Http\Controllers\DhiranController::class, 'reportForfeiture'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.forfeiture');
            Route::get('/reports/cashbook', [\App\Http\Controllers\DhiranController::class, 'reportCashbook'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.cashbook');
            Route::get('/reports/profitability', [\App\Http\Controllers\DhiranController::class, 'reportProfitability'])->middleware(['can:dhiran.reports', 'report.password'])->name('reports.profitability');
        });
    });
