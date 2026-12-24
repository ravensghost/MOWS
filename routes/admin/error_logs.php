<?php

use App\Http\Controllers\Admin\ErrorLogController;
use Illuminate\Support\Facades\Route;

Route::get('/error-logs', [ErrorLogController::class, 'index'])
    ->name('error_logs.index');
