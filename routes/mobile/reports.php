<?php

use App\Http\Controllers\Mobile\ReportController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Read-only; no CSV export on the phone.
// The password unlock is per device session (cache key report_unlock:{id}, 1 hour); `report.password` answers 423 report_locked until it is set.
Route::post('/reports/unlock', [ReportController::class, 'unlock'])->middleware(['can:dhiran.reports', 'throttle:5,1,mobile-report-unlock']);
Route::middleware(['can:dhiran.reports', 'report.password'])->group(function () {
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/{key}', [ReportController::class, 'show'])->whereIn('key', array_keys(ReportController::KEYS));
});
