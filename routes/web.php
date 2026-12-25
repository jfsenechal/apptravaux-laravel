<?php

declare(strict_types=1);

use App\Http\Controllers\DemoVideoController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\DocumentPreviewController;
use App\Http\Controllers\Exports\InterventionPdfController;
use App\Http\Controllers\Exports\TasksPdfController;
use App\Http\Controllers\Exports\TasksXlsxController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => redirect()->route('filament.admin.auth.login'))->name('home');
Route::get('/demonstration', DemoVideoController::class)->name('demo-video');

Route::middleware('auth')->group(function (): void {
    Route::get('/exports/interventions/pdf', InterventionPdfController::class)->name('exports.interventions.pdf');
    Route::get('/exports/tasks/pdf', TasksPdfController::class)->name('exports.tasks.pdf');
    Route::get('/exports/tasks/xlsx', TasksXlsxController::class)->name('exports.tasks.xlsx');
    Route::get('/documents/{document}/download', DocumentDownloadController::class)->name('documents.download');
    Route::get('/documents/{document}/preview', DocumentPreviewController::class)->name('documents.preview');
});
