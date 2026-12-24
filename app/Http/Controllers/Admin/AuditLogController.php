<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provides read-only filtering of live 28-day administrative audit logs
 * and Webmaster-only downloads of rotated private archive files.
 */
class AuditLogController extends Controller
{
    /**
     * Display a read-only, filterable list of live 28-day administrative audit logs.
     */
    public function index(Request $request, AuditLogService $auditLogService): View|JsonResponse
    {
        $this->authoriseAccess(
            ['access_admin', 'manage_users', 'manage_configurations'],
            'msg_AuditLogs_Unauthorised',
            'Unauthorised access to the Administrative Audit Trail.'
        );

        $systemBook = $this->loadSystemBook('/admin/audit-logs');

        $filters = [
            'action' => trim((string) $request->query('action', '')),
            'user_id' => trim((string) $request->query('user_id', '')),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
        ];

        $query = AuditLog::with('user:id,name,email')->orderByDesc('created_at')->orderByDesc('id');

        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }

        if ($filters['user_id'] !== '' && ctype_digit($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $logs = $query->paginate(50)->withQueryString();

        $availableActions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $actors = User::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $isWebmaster = $this->isWebmaster($request->user());
        $archives = $isWebmaster ? $auditLogService->listArchives() : [];

        if ($request->wantsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_AuditLogs_Loaded', 'Administrative audit logs retrieved successfully.'),
                [
                    'logs' => $logs,
                    'filters' => $filters,
                    'archives' => $archives,
                ]
            );
        }

        return view('admin.audit_logs', compact(
            'systemBook',
            'logs',
            'filters',
            'availableActions',
            'actors',
            'isWebmaster',
            'archives'
        ));
    }

    /**
     * Stream a private 28-day rotated .txt audit archive (strictly Webmaster-only).
     */
    public function downloadArchive(Request $request, string $filename): StreamedResponse|JsonResponse
    {
        if (! $this->isWebmaster($request->user())) {
            abort(403, lexicon('msg_AuditLogs_WebmasterOnly', 'Only Webmasters may download private audit log archives.'));
        }

        // Strict basename & allowlist check to eliminate path traversal vectors
        $safeFilename = basename($filename);
        if ($safeFilename !== $filename || ! preg_match('/^[a-zA-Z0-9._-]+\.txt$/', $safeFilename)) {
            abort(404, lexicon('msg_AuditLogs_ArchiveNotFound', 'Audit log archive not found.'));
        }

        $relativePath = AuditLogService::ARCHIVE_DIRECTORY.'/'.$safeFilename;
        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            abort(404, lexicon('msg_AuditLogs_ArchiveNotFound', 'Audit log archive not found.'));
        }

        return $disk->download($relativePath, $safeFilename, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * Determine whether the authenticated user holds Webmaster clearance.
     */
    private function isWebmaster(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->role === 'webmaster'
            || (method_exists($user, 'hasRole') && $user->hasRole('webmaster'));
    }
}
