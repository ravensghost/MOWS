<?php

use App\Http\Controllers\Admin\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::get('/audit-logs', [AuditLogController::class, 'index'])
    ->name('audit_logs.index');

Route::get('/audit-logs/archives/{filename}', [AuditLogController::class, 'downloadArchive'])
    ->where('filename', '[A-Za-z0-9._-]+')
    ->name('audit_logs.archives.download');
