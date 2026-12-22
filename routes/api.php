<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ApiIndexController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\InterventionController;
use App\Http\Controllers\Api\V1\InterventionDocumentController;
use App\Http\Controllers\Api\V1\InterventionFollowUpController;
use App\Http\Controllers\Api\V1\InterventionOptionsController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TaskFeedbackController;
use App\Http\Controllers\Api\V1\TaskOptionsController;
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

        Route::get('/task-options', TaskOptionsController::class)->name('task-options');
        Route::apiResource('tasks', TaskController::class);
        Route::put('/tasks/{task}/feedback', [TaskFeedbackController::class, 'update'])->name('tasks.feedback.update');

        Route::get('/intervention-options', InterventionOptionsController::class)->name('intervention-options');
        Route::apiResource('interventions', InterventionController::class);
        Route::apiResource('interventions.follow-ups', InterventionFollowUpController::class)
            ->parameters(['follow-ups' => 'followUp'])
            ->except(['show'])
            ->scoped();
        Route::apiResource('interventions.documents', InterventionDocumentController::class)
            ->only(['index', 'store', 'destroy'])
            ->scoped();
        Route::get('/interventions/{intervention}/documents/{document}/file', [InterventionDocumentController::class, 'file'])
            ->scopeBindings()
            ->name('interventions.documents.file');
    });
});
