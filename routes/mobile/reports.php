<?php

use App\Http\Controllers\Mobile\ReportController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Read-only. Export (CSV / printable HTML for a PDF) sits behind the same permission + unlock, with its own stricter throttle.
// The password unlock is per device session (cache key report_unlock:{id}, 1 hour); `report.password` answers 423 report_locked until it is set.
Route::post('/reports/unlock', [ReportController::class, 'unlock'])->middleware(['can:dhiran.reports', 'throttle:5,1,mobile-report-unlock']);
Route::middleware(['can:dhiran.reports', 'report.password'])->group(function () {
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{key}', [ReportController::class, 'show'])->whereIn('key', array_keys(ReportController::KEYS));
    Route::get('/reports/{key}/export', [ReportController::class, 'export'])->whereIn('key', array_keys(ReportController::KEYS))->middleware('throttle:10,1,mobile-report-export');
});
