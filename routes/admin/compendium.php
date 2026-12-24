<?php

use App\Http\Controllers\Admin\CompendiumExporterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Master Site Starter-Pack Compendium Exporter & Preset Registry Routes
|--------------------------------------------------------------------------
| Canonical URI Prefix: /admin/compendium
| Canonical Name Prefix: admin.compendium.
*/

Route::prefix('compendium')
    ->name('compendium.')
    ->group(function () {
        // Starter-Pack .ZIP Compiler & Granular Domain Manifests
        Route::post('/export', [CompendiumExporterController::class, 'export'])
            ->name('export');

        Route::get('/manifest/{domain}', [CompendiumExporterController::class, 'manifest'])
            ->name('manifest');

        // Universe Preset Registry CRUD (compendium_presets)
        Route::post('/presets', [CompendiumExporterController::class, 'store'])
            ->name('presets.store');

        Route::put('/presets/{preset}', [CompendiumExporterController::class, 'update'])
            ->name('presets.update');

        Route::delete('/presets/{preset}', [CompendiumExporterController::class, 'destroy'])
            ->name('presets.destroy');
    });
