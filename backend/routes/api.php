<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\ServiceHourController;
use Illuminate\Support\Facades\Route;

// ==========================================
// PUBLIC
// ==========================================

// Week 16: health signal for monitoring (no personal data).
Route::get('/health', HealthController::class);

// Week 14: throttled to slow down password guessing.
Route::middleware('throttle:login')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// ==========================================
// AUTHENTICATED (bearer token, expires)
// ==========================================

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

    // ACCOUNT
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // ACTIVITIES: everyone signed in can read; only admins can change.
    Route::get('/activities', [ActivityController::class, 'index']);
    Route::get('/activities/{activity}', [ActivityController::class, 'show']);

    Route::middleware('role:admin')->group(function () {
        Route::post('/activities', [ActivityController::class, 'store']);
        Route::put('/activities/{activity}', [ActivityController::class, 'update']);
        Route::patch('/activities/{activity}', [ActivityController::class, 'update']);
        Route::delete('/activities/{activity}', [ActivityController::class, 'destroy']);
    });

    // RESERVATIONS (the controller logs the permanent failure for
    // non-students, so role checks for store stay in the controller).
    Route::get('/reservations', [ReservationController::class, 'index']);
    Route::post('/reservations', [ReservationController::class, 'store']);

    // SERVICE HOURS
    Route::get('/service-hours', [ServiceHourController::class, 'index']);
    Route::post('/service-hours', [ServiceHourController::class, 'store'])
        ->middleware('role:student');

    Route::middleware('role:admin')->group(function () {
        Route::patch('/service-hours/{serviceHour}/approve', [ServiceHourController::class, 'approve']);
        Route::patch('/service-hours/{serviceHour}/reject', [ServiceHourController::class, 'reject']);
    });

    // PROGRESS (Week 13 summary + Week 14 signed statement)
    Route::get('/progress', [ProgressController::class, 'show']);
    Route::get('/progress/certificate', [ProgressController::class, 'certificate'])
        ->middleware('role:student');
    Route::post('/progress/certificate/verify', [ProgressController::class, 'verify'])
        ->middleware('role:admin');
});
