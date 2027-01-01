<?php

use App\Providers\AppServiceProvider;
use App\Providers\FeaturePackServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\InstallerServiceProvider;
use App\Providers\ViewComposerServiceProvider;

return [
    AppServiceProvider::class,
    FeaturePackServiceProvider::class,
    AdminPanelProvider::class,
    InstallerServiceProvider::class,
    ViewComposerServiceProvider::class,
];
