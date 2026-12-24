<?php

declare(strict_types=1);

use App\Services\DatabaseHealthService;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(ErrorDiagnosticsService::class)->maybeRotateAndPruneLogs(force: true);
})->daily()->name('diagnostics-error-log-rotation');

Schedule::call(function (): void {
    app(DatabaseHealthService::class)->maybeRunDailyPruning(force: true);
})->daily()->name('database-health-daily-pruning');

// [FUTURE: Track 1 | API Tokens & Sanctum] Schedule::command('sanctum:prune-expired --hours=24')->daily();
