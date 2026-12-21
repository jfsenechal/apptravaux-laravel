<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ApiIndexController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PlanningEntryController;
use App\Http\Controllers\Api\V1\PlanningFeedbackController;
use App\Http\Controllers\Api\V1\PlanningOptionsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/', ApiIndexController::class)->name('index');
    Route::post('/login/workers', [AuthController::class, 'workers'])->middleware('throttle:worker-login')->name('login.workers');
    Route::post('/login/worker', [AuthController::class, 'worker'])->middleware('throttle:worker-login')->name('login.worker');
    Route::post('/login/pin', [AuthController::class, 'pin'])->middleware('throttle:pin-login')->name('login.pin');
    Route::post('/login/password', [AuthController::class, 'password'])->middleware('throttle:password-login')->name('login.password');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/planning-options', PlanningOptionsController::class)->name('planning-options');
        Route::apiResource('planning-entries', PlanningEntryController::class);
        Route::put('/planning-entries/{planning_entry}/feedback', [PlanningFeedbackController::class, 'update'])->name('planning-entries.feedback.update');
    });
});
