<?php

use App\Http\Controllers\Mobile\AuthController;
use App\Http\Middleware\Mobile\MobileSession;
use App\Http\Middleware\Mobile\UseShopApi;
use Illuminate\Support\Facades\Route;

// Mounted at /api/mobile/v1 (bootstrap/app.php). Every route answers JSON in the MobileApi envelope.
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1,mobile-login');

// Signed in, any shop state (the app shows the pending / suspended / access-ended screen from /me).
Route::middleware(['auth:sanctum', MobileSession::class, 'throttle:120,1,mobile-work'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    // Account deletion works in any shop state (a suspended or expired shop's people must still be able to delete their own login); password in the JSON body, stricter throttle.
    Route::post('/account/delete', [\App\Http\Controllers\Mobile\AccountController::class, 'destroy'])->middleware('throttle:5,1,mobile-account-delete');

    // Shop open for business: tenant context + the same access rules as the web. Module routes go here.
    Route::middleware(UseShopApi::class)->group(function () {
        Route::get('/ping', fn () => \App\Support\MobileApi::ok(['pong' => true]));

        // One file per module (routes/mobile/*.php) so modules are built and reviewed apart. Every route inside is already behind
        // sanctum + MobileSession + UseShopApi; each must still add its own can:dhiran.* middleware.
        foreach (['loans', 'customers', 'notices', 'loan_actions', 'newloan', 'attachments', 'documents', 'oldloans', 'reports', 'settings', 'account', 'devices', 'security', 'staff'] as $module) { require __DIR__ . "/mobile/{$module}.php"; }
    });
});
