<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ScheduleSearchController;
use App\Http\Controllers\StationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Customer Authentication Routes
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:customer-register');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:customer-login');

Route::post('/admin/login', [AdminAuthController::class, 'login'])
    ->middleware('throttle:admin-login');

Route::get('/stations', [StationController::class, 'index'])
    ->middleware('throttle:stations-list');

Route::get('/schedules/search', ScheduleSearchController::class)
    ->middleware('throttle:schedule-search');

/*
|--------------------------------------------------------------------------
| Protected Customer Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Get authenticated customer profile
    Route::get('/user', [AuthController::class, 'profile']);

    // Customer logout
    Route::post('/logout', [AuthController::class, 'logout']);

});

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'role:admin,super_admin'])
    ->group(function () {
        Route::get('/profile', [AdminAuthController::class, 'profile']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
