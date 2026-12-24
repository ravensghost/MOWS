<?php

use App\Http\Controllers\Admin\ContentReportController;
use Illuminate\Support\Facades\Route;

Route::get('/content-reports', [ContentReportController::class, 'index'])
    ->name('content_reports.index');

Route::get('/content-reports/{contentReport}', [ContentReportController::class, 'show'])
    ->name('content_reports.show');

Route::post('/content-reports/{contentReport}/moderate', [ContentReportController::class, 'moderate'])
    ->name('content_reports.moderate');
