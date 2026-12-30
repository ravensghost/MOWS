<?php

use App\Http\Controllers\Admin\AssetController;
use Illuminate\Support\Facades\Route;

Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
Route::delete('/assets', [AssetController::class, 'destroy'])->name('assets.destroy');

Route::get('/assets/orphans/scan', [AssetController::class, 'scanOrphans'])->name('assets.orphans.scan');
Route::post('/assets/orphans/prune', [AssetController::class, 'pruneOrphans'])->name('assets.orphans.prune');
Route::get('/assets/webp/scan', [AssetController::class, 'scanLegacyWebp'])->name('assets.webp.scan');
Route::post('/assets/webp/convert', [AssetController::class, 'convertLegacyWebpBatch'])->name('assets.webp.convert');
