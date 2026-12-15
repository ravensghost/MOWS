<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Command Centre Error Log Viewer (/admin/error-logs), gated behind `view_audit_logs`.
 * Displays secret-redacted application log entries with Error Reference ID and severity filtering.
 */
class ErrorLogController extends Controller
{
    public function index(Request $request, ErrorDiagnosticsService $diagnostics): View
    {
        $this->authoriseAccess(
            'view_audit_logs',
            'msg_ErrorLogs_Unauthorised',
            'Unauthorised access to the Error Log Viewer.'
        );

        // Zero-cron lazy 24-hour log rotation and pruning sweep
        $diagnostics->maybeRotateAndPruneLogs();

        $systemBook = Book::forUrl('/admin/error-logs')->publishedWithLayout()->first()
            ?? $this->loadSystemBook('/admin/audit-logs');

        $errorIdFilter = trim((string) $request->query('error_id', ''));
        $levelFilter = strtoupper(trim((string) $request->query('level', '')));

        $entries = $diagnostics->readRecentEntries(
            errorIdFilter: $errorIdFilter !== '' ? $errorIdFilter : null,
            levelFilter: $levelFilter !== '' ? $levelFilter : null,
            limit: 100
        );

        $logPath = storage_path('logs/laravel.log');
        $logSizeKb = is_file($logPath)
            ? number_format(((int) filesize($logPath)) / 1024, 1) . ' KB'
            : '0.0 KB';

        $availableLevels = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING'];

        return view('admin.error_logs', [
            'systemBook' => $systemBook,
            'entries' => $entries,
            'availableLevels' => $availableLevels,
            'logSizeKb' => $logSizeKb,
            'filters' => [
                'error_id' => $errorIdFilter,
                'level' => $levelFilter,
            ],
        ]);
    }
}