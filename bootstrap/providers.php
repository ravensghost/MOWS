<?php

use App\Providers\AppServiceProvider;
use App\Providers\FeaturePackServiceProvider;
use App\Providers\InstallerServiceProvider;
use App\Providers\ViewComposerServiceProvider;

return [
    AppServiceProvider::class,
    InstallerServiceProvider::class,
    ViewComposerServiceProvider::class,
    FeaturePackServiceProvider::class,
];
