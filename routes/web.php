<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\Exports\InterventionPdfController;
use App\Http\Controllers\Exports\PlanningPdfController;
use App\Http\Controllers\Exports\PlanningXlsxController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => redirect()->route('filament.admin.auth.login'))->name('home');

Route::middleware('auth')->group(function (): void {
    Route::get('/exports/interventions/pdf', InterventionPdfController::class)->name('exports.interventions.pdf');
    Route::get('/exports/planning/pdf', PlanningPdfController::class)->name('exports.planning.pdf');
    Route::get('/exports/planning/xlsx', PlanningXlsxController::class)->name('exports.planning.xlsx');
    Route::get('/documents/{document}/download', DocumentDownloadController::class)->name('documents.download');
});
