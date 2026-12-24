<?php

declare(strict_types=1);

use App\Http\Controllers\SetupWizardController;
use Illuminate\Support\Facades\Route;

Route::prefix('setup')
    ->name('setup.')
    ->group(function (): void {
        Route::get('/', [SetupWizardController::class, 'index'])->name('index');
        Route::post('/database', [SetupWizardController::class, 'configureDatabase'])->name('database');
        Route::post('/test-email', [SetupWizardController::class, 'sendTestEmail'])->name('test_email');
        Route::post('/complete', [SetupWizardController::class, 'complete'])->name('complete');
    });
