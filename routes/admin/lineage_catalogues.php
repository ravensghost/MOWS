<?php

use App\Http\Controllers\Admin\LineageCatalogueController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Lineage Catalogues Routes
|--------------------------------------------------------------------------
| Canonical URI Prefix: /admin/lineage-catalogues
| Canonical Name Prefix: admin.lineage_catalogues.
*/

Route::get('/lineage-catalogues', [LineageCatalogueController::class, 'index'])
    ->name('lineage_catalogues.index');

Route::post('/lineage-catalogues', [LineageCatalogueController::class, 'store'])
    ->name('lineage_catalogues.store');

Route::put('/lineage-catalogues/{lineageCatalogue}', [LineageCatalogueController::class, 'update'])
    ->name('lineage_catalogues.update');

Route::delete('/lineage-catalogues/{lineageCatalogue}', [LineageCatalogueController::class, 'destroy'])
    ->name('lineage_catalogues.destroy');
