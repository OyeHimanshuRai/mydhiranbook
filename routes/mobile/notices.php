<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). Add routes here; each needs its own can:dhiran.* middleware.

Route::get('/notices', [\App\Http\Controllers\Mobile\NoticeController::class, 'index'])->middleware('can:dhiran.view');
Route::post('/notices/seen', [\App\Http\Controllers\Mobile\NoticeController::class, 'seen'])->middleware(['can:dhiran.view', 'throttle:30,1,mobile-notices-seen']);
