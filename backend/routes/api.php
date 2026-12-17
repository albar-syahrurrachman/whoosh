<?php

use App\Http\Controllers\Admin\AdminFareController;
use App\Http\Controllers\Admin\AdminScheduleController;
use App\Http\Controllers\Admin\AdminStationController;
use App\Http\Controllers\Admin\AdminTicketController;
use App\Http\Controllers\Admin\AdminTrainController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ScheduleSearchController;
use App\Http\Controllers\ScheduleSeatController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\TicketController;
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

Route::get('/schedules/{schedule}/seats', ScheduleSeatController::class)
    ->middleware('throttle:schedule-seats');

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

    Route::middleware('role:customer')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index'])
            ->middleware('throttle:booking-read');
        Route::post('/bookings', [BookingController::class, 'store'])
            ->middleware('throttle:booking-write');
        Route::get('/bookings/{code}', [BookingController::class, 'show'])
            ->middleware('throttle:booking-read');
        Route::post('/bookings/{code}/cancel', [BookingController::class, 'cancel'])
            ->middleware('throttle:booking-write');
        Route::post('/bookings/{code}/pay', [PaymentController::class, 'pay'])
            ->middleware('throttle:booking-write');
        Route::post('/bookings/{code}/payment/simulate', [PaymentController::class, 'simulate'])
            ->middleware('throttle:booking-write');
        Route::get('/bookings/{code}/tickets', [TicketController::class, 'index'])
            ->middleware('throttle:booking-read');
    });

});

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'role:admin,super_admin'])
    ->group(function () {
        Route::get('/profile', [AdminAuthController::class, 'profile']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);

        Route::apiResource('stations', AdminStationController::class)
            ->only(['index', 'show', 'store', 'update']);
        Route::patch('/stations/{station}/status', [AdminStationController::class, 'setActive']);

        Route::apiResource('trains', AdminTrainController::class)
            ->only(['index', 'show', 'store', 'update']);
        Route::patch('/trains/{train}/status', [AdminTrainController::class, 'setActive']);
        Route::post('/trains/{train}/coaches', [AdminTrainController::class, 'storeCoach']);

        Route::apiResource('fares', AdminFareController::class)
            ->only(['index', 'store', 'update']);

        Route::get('/schedules', [AdminScheduleController::class, 'index']);
        Route::get('/schedules/{schedule}', [AdminScheduleController::class, 'show']);
        Route::patch('/schedules/{schedule}/status', [AdminScheduleController::class, 'setStatus']);
        Route::post('/tickets/verify', [AdminTicketController::class, 'verify']);
    });
