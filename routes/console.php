<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(\App\Services\ErrorDiagnosticsService::class)->maybeRotateAndPruneLogs(force: true);
})->daily()->name('diagnostics-error-log-rotation');

Schedule::call(function (): void {
    if (Schema::hasTable('cache')) {
        DB::table('cache')->where('expiration', '<=', time())->delete();
    }
})->daily()->name('database-cache-prune-expired');