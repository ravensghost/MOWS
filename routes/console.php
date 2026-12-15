<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(\App\Services\ErrorDiagnosticsService::class)->maybeRotateAndPruneLogs(force: true);
})->daily()->name('diagnostics-error-log-rotation');