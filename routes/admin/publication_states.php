<?php

use App\Http\Controllers\Admin\PublicationController;
use Illuminate\Support\Facades\Route;

Route::post('/publication-states', [PublicationController::class, 'storeState'])
    ->name('publication_states.store');

Route::put('/publication-states/{id}', [PublicationController::class, 'updateState'])
    ->name('publication_states.update');

Route::delete('/publication-states/{id}', [PublicationController::class, 'destroyState'])
    ->name('publication_states.destroy');
