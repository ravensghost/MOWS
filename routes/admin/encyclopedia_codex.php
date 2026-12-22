<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\EncyclopediaCodexController;
use Illuminate\Support\Facades\Route;

Route::get('/encyclopedia-codex', [EncyclopediaCodexController::class, 'index'])->name('encyclopedia_codex.index');
Route::post('/encyclopedia-codex', [EncyclopediaCodexController::class, 'store'])->name('encyclopedia_codex.store');
Route::put('/encyclopedia-codex/{encyclopediaCodex}', [EncyclopediaCodexController::class, 'update'])->name('encyclopedia_codex.update');
Route::delete('/encyclopedia-codex/{encyclopediaCodex}', [EncyclopediaCodexController::class, 'destroy'])->name('encyclopedia_codex.destroy');

// Shared Edit Lock endpoints
Route::post('/encyclopedia-codex/{encyclopediaCodex}/lock', [EncyclopediaCodexController::class, 'acquireLock'])->name('encyclopedia_codex.lock');
Route::post('/encyclopedia-codex/{encyclopediaCodex}/lock/heartbeat', [EncyclopediaCodexController::class, 'heartbeatLock'])->name('encyclopedia_codex.lock_heartbeat');
Route::post('/encyclopedia-codex/{encyclopediaCodex}/unlock', [EncyclopediaCodexController::class, 'releaseLock'])->name('encyclopedia_codex.unlock');
Route::post('/encyclopedia-codex/{encyclopediaCodex}/force-unlock', [EncyclopediaCodexController::class, 'forceUnlock'])->name('encyclopedia_codex.force_unlock');
Route::post('/encyclopedia-codex/{encyclopediaCodex}/ping', [EncyclopediaCodexController::class, 'pingLockWriter'])->name('encyclopedia_codex.ping');