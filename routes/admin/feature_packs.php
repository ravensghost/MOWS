<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\FeaturePackController;
use Illuminate\Support\Facades\Route;

Route::get('/feature-packs', [FeaturePackController::class, 'index'])->name('feature_packs.index');
Route::post('/feature-packs/install', [FeaturePackController::class, 'install'])->name('feature_packs.install');
Route::post('/feature-packs/{packSlug}/toggle', [FeaturePackController::class, 'toggle'])->name('feature_packs.toggle');
Route::delete('/feature-packs/{packSlug}', [FeaturePackController::class, 'uninstall'])->name('feature_packs.uninstall');
Route::post('/feature-packs/{packSlug}/purge', [FeaturePackController::class, 'purgeData'])->name('feature_packs.purge');
