<?php

use App\Http\Controllers\Mobile\SettingsController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Loan defaults, receipt options and notifications are all saved with the web's rules (SettingsSaver). Replace-style writes: throttle only, no idempotency key.
Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:dhiran.settings');
Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->middleware(['can:dhiran.settings', 'throttle:20,1,mobile-settings']);
Route::put('/settings/loan', [SettingsController::class, 'updateLoan'])->middleware(['can:dhiran.settings', 'throttle:20,1,mobile-settings']);
Route::put('/settings/receipt', [SettingsController::class, 'updateReceipt'])->middleware(['can:dhiran.settings', 'throttle:20,1,mobile-settings']);
