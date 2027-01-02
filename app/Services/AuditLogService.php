<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Records immutable administrative audit trail entries and manages lazy 28-day
 * archive rotation to private local storage.
 */
class AuditLogService
{
    public const ARCHIVE_DIRECTORY = 'audit_logs';

    public const RETENTION_DAYS = 28;

    public const PRUNE_CACHE_KEY = 'mows_audit_log_last_prune';

    /**
     * Persist an immutable administrative audit entry.
     *
     * @param  array<string, mixed>|string  $summary
     */
    public function record(
        ?User $actor,
        string $action,
        ?Model $target = null,
        array|string $summary = [],
        ?string $ip = null
    ): AuditLog {
        $formattedSummary = is_array($summary)
            ? (empty($summary) ? $action : (string) json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            : trim($summary);

        $resolvedIp = $ip ?? (app()->bound('request') ? request()->ip() : null);

        return AuditLog::create([
            'user_id' => $actor?->id,
            'action' => mb_substr(trim($action), 0, 100),
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target ? (int) $target->getKey() : null,
            'summary' => $formattedSummary !== '' ? $formattedSummary : $action,
            'ip_address' => $resolvedIp ? mb_substr((string) $resolvedIp, 0, 45) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Archive records older than 28 days into private storage and prune them from MySQL.
     * Triggered lazily on Command Centre visits with a 24-hour cache guard (zero SSH/cron required).
     *
     * Returns the created archive filename when rotation occurs, or null otherwise.
     */
    public function maybeRotateAndPrune(bool $force = false): ?string
    {
        if (! $force && Cache::has(self::PRUNE_CACHE_KEY)) {
            return null;
        }

        // Set the 24-hour guard immediately so concurrent Command Centre loads do not double-run
        Cache::put(self::PRUNE_CACHE_KEY, now()->toIso8601String(), now()->addHours(24));

        $cutoff = now()->subDays(self::RETENTION_DAYS);

        $hasExpiring = AuditLog::where('created_at', '<', $cutoff)->exists();
        if (! $hasExpiring) {
            return null;
        }

        $lines = [
            'MOWS Engine — Administrative Audit Log Archive',
            'Generated At: '.now()->toIso8601String(),
            'Retention Cutoff: '.$cutoff->toIso8601String(),
            str_repeat('=', 80),
        ];

        $archivedIds = [];

        AuditLog::with('user:id,name,email')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(200, static function ($chunk) use (&$lines, &$archivedIds): void {
                foreach ($chunk as $entry) {
                    $archivedIds[] = $entry->id;
                    $actorUser = $entry->user;
                    $actorLabel = $actorUser instanceof User
                        ? "{$actorUser->name} (#{$actorUser->id})"
                        : ($entry->user_id ? "User #{$entry->user_id}" : 'System');
                    $targetLabel = $entry->target_type
                        ? "{$entry->target_type}#{$entry->target_id}"
                        : '—';
                    $timestamp = $entry->created_at instanceof CarbonInterface
                        ? $entry->created_at->toIso8601String()
                        : (is_string($entry->created_at) && $entry->created_at !== '' ? $entry->created_at : '—');
                    $ipLabel = $entry->ip_address ?: '—';
                    $flatSummary = preg_replace('/\s+/', ' ', (string) $entry->summary);

                    $lines[] = "[{$timestamp}] #{$entry->id} | {$entry->action} | Actor: {$actorLabel} | Target: {$targetLabel} | IP: {$ipLabel} | {$flatSummary}";
                }
            });

        if (empty($archivedIds)) {
            return null;
        }

        $filename = 'audit_archive_'.now()->format('Y-m-d_His').'.txt';
        $relativePath = self::ARCHIVE_DIRECTORY.'/'.$filename;
        $disk = Storage::disk('local');

        $written = $disk->put($relativePath, implode(PHP_EOL, $lines).PHP_EOL);

        // Verify the private archive exists and is non-empty before pruning MySQL rows
        if (! $written || ! $disk->exists($relativePath) || $disk->size($relativePath) <= 0) {
            logger()->error("AuditLogService failed to verify private archive write: {$relativePath}");

            return null;
        }

        foreach (array_chunk($archivedIds, 500) as $idBatch) {
            AuditLog::whereIn('id', $idBatch)->delete();
        }

        return $filename;
    }

    /**
     * List all private .txt audit log archives sorted newest-first.
     *
     * @return array<int, array{filename: string, size_kb: string, modified_at: string}>
     */
    public function listArchives(): array
    {
        $disk = Storage::disk('local');

        if (! $disk->exists(self::ARCHIVE_DIRECTORY)) {
            return [];
        }

        $archives = [];
        foreach ($disk->files(self::ARCHIVE_DIRECTORY) as $path) {
            $basename = basename($path);
            if (! str_ends_with(strtolower($basename), '.txt')) {
                continue;
            }

            $archives[] = [
                'filename' => $basename,
                'size_kb' => number_format($disk->size($path) / 1024, 1).' KB',
                'modified_at' => date('d M Y H:i', $disk->lastModified($path)),
                'timestamp' => $disk->lastModified($path),
            ];
        }

        usort($archives, static fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);

        return array_map(static function (array $item): array {
            unset($item['timestamp']);

            return $item;
        }, $archives);
    }
}
