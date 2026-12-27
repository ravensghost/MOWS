<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\RouteAliasController;
use Illuminate\Support\Facades\Route;

Route::get('/route-aliases', [RouteAliasController::class, 'index'])->name('route_aliases.index');
Route::post('/route-aliases', [RouteAliasController::class, 'store'])->name('route_aliases.store');
Route::put('/route-aliases/{routeAlias}', [RouteAliasController::class, 'update'])->name('route_aliases.update');
Route::delete('/route-aliases/{routeAlias}', [RouteAliasController::class, 'destroy'])->name('route_aliases.destroy');
