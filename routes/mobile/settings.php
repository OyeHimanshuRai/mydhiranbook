<?php

use App\Http\Controllers\Mobile\SettingsController;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Loan and receipt settings are read-only on the phone; only notifications can be saved.
Route::get('/settings', [SettingsController::class, 'show'])->middleware('can:dhiran.settings');
Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->middleware(['can:dhiran.settings', 'throttle:20,1,mobile-settings']);
