<?php

use App\Http\Controllers\Mobile\RoleController;
use App\Http\Controllers\Mobile\StaffController;
use App\Http\Middleware\Mobile\MobileSubmitOnce;
use Illuminate\Support\Facades\Route;

// Loaded inside the shop-open group of routes/mobile_v1.php (prefix /api/mobile/v1). The permissions are the web's own (staff.view, staff.manage,
// settings.edit), checked first: an unauthorised caller never burns a throttle hit or an idempotency key. Staff ids and role ids are looked up inside
// the caller's shop only (another shop's id is a 404).
Route::get('/staff', [StaffController::class, 'index'])->middleware('can:staff.view');
Route::get('/staff/{id}', [StaffController::class, 'show'])->middleware('can:staff.manage')->whereNumber('id');
Route::post('/staff', [StaffController::class, 'store'])->middleware(['can:staff.manage', 'throttle:20,1,mobile-staff-add', MobileSubmitOnce::class]);
Route::put('/staff/{id}', [StaffController::class, 'update'])->middleware(['can:staff.manage', 'throttle:30,1,mobile-staff-edit'])->whereNumber('id');
Route::delete('/staff/{id}', [StaffController::class, 'deactivate'])->middleware(['can:staff.manage', 'throttle:20,1,mobile-staff-off'])->whereNumber('id');
Route::patch('/staff/{id}/reactivate', [StaffController::class, 'reactivate'])->middleware(['can:staff.manage', 'throttle:20,1,mobile-staff-on'])->whereNumber('id');

Route::get('/roles', [RoleController::class, 'index'])->middleware('can:settings.edit');
Route::patch('/roles/{id}', [RoleController::class, 'update'])->middleware(['can:settings.edit', 'throttle:30,1,mobile-role-save'])->whereNumber('id');
