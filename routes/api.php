<?php

declare(strict_types=1);

use App\Http\Controllers\Api\EngineApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api-public')->prefix('engine')->name('api.engine.')->group(function (): void {
    Route::get('/version', [EngineApiController::class, 'version'])->name('version');
    Route::get('/telemetry', [EngineApiController::class, 'telemetry'])->name('telemetry');
});
