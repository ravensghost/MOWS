<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ConfigurationController;
use Illuminate\Support\Facades\Route;

Route::get('/configurations', [ConfigurationController::class, 'index'])->name('configurations.index');
Route::post('/configurations/update', [ConfigurationController::class, 'update'])->name('configurations.update');
Route::post('/configurations/test-email', [ConfigurationController::class, 'sendTestEmail'])->name('configurations.test_email');
Route::post('/configurations/test-media-storage', [ConfigurationController::class, 'testMediaStorageConnection'])->name('configurations.test_media_storage');
