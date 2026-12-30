<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Configuration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Provides cached shared-hosting database space health metrics and
 * zero-cron / scheduler-compatible, Redis-safe table pruning.
 */
class DatabaseHealthService
{
    public const HEALTH_CACHE_KEY = 'database_health_summary';

    public const PRUNE_CACHE_KEY = 'database_pruning_last_run';

    public const DEFAULT_CAP_MB = 512;

    public const DEFAULT_FOLIO_REVISIONS_MAX = 25;

    public const DEFAULT_AGENT_CONVERSATIONS_DAYS = 30;

    public const WARNING_THRESHOLD_PERCENT = 80.0;

    public const CRITICAL_THRESHOLD_PERCENT = 90.0;

    /**
     * Return a cached daily database size and heaviest-table health summary
     * as a plain PHP array (Laravel 13 & Redis cache-safe).
     *
     * @return array<string, mixed>
     */
    public function getHealthReport(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::HEALTH_CACHE_KEY);
        }

        return Cache::remember(self::HEALTH_CACHE_KEY, now()->addDay(), function (): array {
            return $this->computeHealthReport();
        });
    }

    /**
     * Flush the cached database health report (e.g. after updating db_space_cap_mb).
     */
    public function forgetHealthCache(): void
    {
        Cache::forget(self::HEALTH_CACHE_KEY);
    }

    /**
     * Execute daily pruning if at least 24 hours have elapsed since the last run,
     * or immediately when invoked with $force = true by Laravel's scheduler.
     *
     * @return array<string, mixed>
     */
    public function maybeRunDailyPruning(bool $force = false): array
    {
        if (! $force && Cache::has(self::PRUNE_CACHE_KEY)) {
            return [
                'ran' => false,
                'reason' => 'cached_within_24h',
            ];
        }

        $summary = $this->runPruning();

        Cache::put(self::PRUNE_CACHE_KEY, now()->toIso8601String(), now()->addDay());

        return $summary;
    }

    /**
     * Run all configured pruning routines with automatic Redis-compatibility guards.
     *
     * @return array<string, mixed>
     */
    public function runPruning(): array
    {
        $settings = $this->loadPruningSettings();

        $folioRevisionsPruned = $this->pruneFolioRevisions($settings['folio_revisions_max_per_folio']);
        $agentStats = $this->pruneAgentConversations($settings['agent_conversations_retention_days']);
        $expiredCachePruned = $this->pruneDatabaseCache();
        $expiredSessionsPruned = $this->pruneDatabaseSessions();
        $packTasksExecuted = $this->runPackMaintenanceTasks();

        // Refresh the cached health readout if any rows were removed
        $totalRemoved = $folioRevisionsPruned
            + $agentStats['conversations']
            + $agentStats['messages']
            + $expiredCachePruned
            + $expiredSessionsPruned
            + $packTasksExecuted['rows_pruned'];

        if ($totalRemoved > 0) {
            $this->forgetHealthCache();
        }

        return [
            'ran' => true,
            'executed_at' => now()->toIso8601String(),
            'folio_revisions_pruned' => $folioRevisionsPruned,
            'agent_conversations_pruned' => $agentStats['conversations'],
            'agent_messages_pruned' => $agentStats['messages'],
            'database_cache_pruned' => $expiredCachePruned,
            'database_sessions_pruned' => $expiredSessionsPruned,
            'skipped_database_cache' => ! $this->isDatabaseCacheDriver(),
            'skipped_database_sessions' => ! $this->isDatabaseSessionDriver(),
            'pack_tasks_executed' => $packTasksExecuted['tasks_run'],
            'pack_rows_pruned' => $packTasksExecuted['rows_pruned'],
        ];
    }

    /**
     * Execute registered Track 2/3/4 cleanup tasks via PackBridgeService::MaintenanceTaskProvider
     * inside a crash-safe Throwable boundary.
     *
     * @return array{tasks_run: int, rows_pruned: int}
     */
    protected function runPackMaintenanceTasks(): array
    {
        $tasksRun = 0;
        $rowsPruned = 0;

        foreach (app(PackBridgeService::class)->getProviders('MaintenanceTaskProvider') as $provider) {
            if (! method_exists($provider, 'runMaintenance')) {
                continue;
            }

            try {
                $pruned = (int) $provider->runMaintenance();
                $rowsPruned += max(0, $pruned);
                $tasksRun++;
            } catch (Throwable) {
                // Isolate failing pack maintenance tasks so Core pruning completes cleanly
            }
        }

        return [
            'tasks_run' => $tasksRun,
            'rows_pruned' => $rowsPruned,
        ];
    }

    /**
     * Determine whether Laravel's active cache store is the database driver.
     */
    public function isDatabaseCacheDriver(): bool
    {
        $defaultStore = (string) config('cache.default', 'database');
        $storeDriver = (string) config("cache.stores.{$defaultStore}.driver", $defaultStore);

        return strtolower($storeDriver) === 'database';
    }

    /**
     * Determine whether Laravel's active session driver is the database driver.
     */
    public function isDatabaseSessionDriver(): bool
    {
        return strtolower((string) config('session.driver', 'database')) === 'database';
    }

    /**
     * Compute a fresh database size and top-tables health payload from information_schema.TABLES.
     *
     * @return array<string, mixed>
     */
    protected function computeHealthReport(): array
    {
        $settings = $this->loadPruningSettings();
        $capMb = $settings['db_space_cap_mb'];
        $connectionName = (string) config('database.default', 'mysql');
        $driver = strtolower((string) config("database.connections.{$connectionName}.driver", 'mysql'));
        $databaseName = (string) config("database.connections.{$connectionName}.database", '');

        $totalBytes = 0;
        $tableCount = 0;
        $topTables = [];
        $available = false;

        if (in_array($driver, ['mysql', 'mariadb'], true) && $databaseName !== '') {
            try {
                $rows = DB::select(
                    'SELECT TABLE_NAME AS table_name,
                            COALESCE(TABLE_ROWS, 0) AS row_estimate,
                            COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS total_bytes
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = ?
                     ORDER BY total_bytes DESC',
                    [$databaseName]
                );

                $available = true;
                $tableCount = count($rows);

                foreach ($rows as $index => $row) {
                    $bytes = max(0, (int) ($row->total_bytes ?? 0));
                    $totalBytes += $bytes;

                    if ($index < 10) {
                        $topTables[] = [
                            'table_name' => (string) ($row->table_name ?? ''),
                            'row_estimate' => max(0, (int) ($row->row_estimate ?? 0)),
                            'size_bytes' => $bytes,
                            'size_mb' => round($bytes / 1048576, 2),
                        ];
                    }
                }
            } catch (Throwable) {
                $available = false;
            }
        }

        $usedMb = round($totalBytes / 1048576, 2);
        $usagePercent = $capMb > 0 ? round(($usedMb / $capMb) * 100, 1) : 0.0;

        $status = match (true) {
            $usagePercent >= self::CRITICAL_THRESHOLD_PERCENT => 'critical',
            $usagePercent >= self::WARNING_THRESHOLD_PERCENT => 'warning',
            default => 'healthy',
        };

        $badgeVariant = match ($status) {
            'critical' => 'danger',
            'warning' => 'warning',
            default => 'success',
        };

        // [FUTURE: Track 1 | Backups & Maintenance] Surface latest backup snapshot size alongside DB health here.

        return [
            'available' => $available,
            'driver' => $driver,
            'cache_driver' => (string) config('cache.default', 'database'),
            'session_driver' => (string) config('session.driver', 'database'),
            'used_bytes' => $totalBytes,
            'used_mb' => $usedMb,
            'cap_mb' => $capMb,
            'usage_percent' => $usagePercent,
            'status' => $status,
            'badge_variant' => $badgeVariant,
            'table_count' => $tableCount,
            'top_tables' => $topTables,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Keep only the newest N revision snapshots per Folio in folio_revisions.
     */
    protected function pruneFolioRevisions(int $maxPerFolio): int
    {
        if ($maxPerFolio <= 0 || ! Schema::hasTable('folio_revisions')) {
            return 0;
        }

        $deletedTotal = 0;

        try {
            $overCapFolioIds = DB::table('folio_revisions')
                ->select('folio_id')
                ->groupBy('folio_id')
                ->havingRaw('COUNT(*) > ?', [$maxPerFolio])
                ->pluck('folio_id');

            foreach ($overCapFolioIds as $folioId) {
                $idsToKeep = DB::table('folio_revisions')
                    ->where('folio_id', $folioId)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit($maxPerFolio)
                    ->pluck('id')
                    ->all();

                if ($idsToKeep !== []) {
                    $deletedTotal += DB::table('folio_revisions')
                        ->where('folio_id', $folioId)
                        ->whereNotIn('id', $idsToKeep)
                        ->delete();
                }
            }
        } catch (Throwable) {
            return $deletedTotal;
        }

        return $deletedTotal;
    }

    /**
     * Prune stale AI agent conversations and their messages older than $retentionDays.
     *
     * @return array{conversations: int, messages: int}
     */
    protected function pruneAgentConversations(int $retentionDays): array
    {
        $deleted = [
            'conversations' => 0,
            'messages' => 0,
        ];

        if ($retentionDays <= 0) {
            return $deleted;
        }

        $cutoff = now()->subDays($retentionDays);
        $hasConversations = Schema::hasTable('agent_conversations');
        $hasMessages = Schema::hasTable('agent_conversation_messages');

        if (! $hasConversations && ! $hasMessages) {
            return $deleted;
        }

        try {
            if ($hasConversations) {
                $staleIds = DB::table('agent_conversations')
                    ->where(function ($query) use ($cutoff): void {
                        $query->where('updated_at', '<', $cutoff)
                            ->orWhere(function ($inner) use ($cutoff): void {
                                $inner->whereNull('updated_at')
                                    ->where('created_at', '<', $cutoff);
                            });
                    })
                    ->pluck('id')
                    ->all();

                if ($staleIds !== []) {
                    if ($hasMessages) {
                        $deleted['messages'] += DB::table('agent_conversation_messages')
                            ->whereIn('conversation_id', $staleIds)
                            ->delete();
                    }

                    $deleted['conversations'] += DB::table('agent_conversations')
                        ->whereIn('id', $staleIds)
                        ->delete();
                }
            }

            if ($hasMessages) {
                $deleted['messages'] += DB::table('agent_conversation_messages')
                    ->where(function ($query) use ($cutoff): void {
                        $query->where('updated_at', '<', $cutoff)
                            ->orWhere(function ($inner) use ($cutoff): void {
                                $inner->whereNull('updated_at')
                                    ->where('created_at', '<', $cutoff);
                            });
                    })
                    ->delete();
            }
        } catch (Throwable) {
            return $deleted;
        }

        return $deleted;
    }

    /**
     * Prune expired rows from the database cache table, automatically skipping
     * whenever Redis or another non-database cache store is active.
     */
    protected function pruneDatabaseCache(): int
    {
        if (! $this->isDatabaseCacheDriver()) {
            return 0;
        }

        $defaultStore = (string) config('cache.default', 'database');
        $table = (string) config("cache.stores.{$defaultStore}.table", 'cache');

        if ($table === '' || ! Schema::hasTable($table)) {
            return 0;
        }

        try {
            return DB::table($table)
                ->where('expiration', '<=', time())
                ->delete();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Prune expired rows from the database sessions table, automatically skipping
     * whenever Redis or another non-database session driver is active.
     */
    protected function pruneDatabaseSessions(): int
    {
        if (! $this->isDatabaseSessionDriver()) {
            return 0;
        }

        $table = (string) config('session.table', 'sessions');

        if ($table === '' || ! Schema::hasTable($table)) {
            return 0;
        }

        $lifetimeSeconds = max(60, (int) config('session.lifetime', 120) * 60);
        $cutoffTimestamp = time() - $lifetimeSeconds;

        try {
            return DB::table($table)
                ->where('last_activity', '<', $cutoffTimestamp)
                ->delete();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Read and clamp shared-hosting DB cap and pruning limits from configurations.
     *
     * @return array{db_space_cap_mb: int, folio_revisions_max_per_folio: int, agent_conversations_retention_days: int}
     */
    protected function loadPruningSettings(): array
    {
        $stored = [];

        try {
            if (Schema::hasTable('configurations')) {
                $stored = Configuration::whereIn('configuration_token', [
                    'db_space_cap_mb',
                    'folio_revisions_max_per_folio',
                    'agent_conversations_retention_days',
                ])->pluck('configuration_payload', 'configuration_token')->all();
            }
        } catch (Throwable) {
            $stored = [];
        }

        $capMb = isset($stored['db_space_cap_mb']) && is_numeric($stored['db_space_cap_mb'])
            ? max(50, min(102400, (int) $stored['db_space_cap_mb']))
            : self::DEFAULT_CAP_MB;

        $maxRevisions = isset($stored['folio_revisions_max_per_folio']) && is_numeric($stored['folio_revisions_max_per_folio'])
            ? max(0, min(500, (int) $stored['folio_revisions_max_per_folio']))
            : self::DEFAULT_FOLIO_REVISIONS_MAX;

        $agentDays = isset($stored['agent_conversations_retention_days']) && is_numeric($stored['agent_conversations_retention_days'])
            ? max(0, min(3650, (int) $stored['agent_conversations_retention_days']))
            : self::DEFAULT_AGENT_CONVERSATIONS_DAYS;

        return [
            'db_space_cap_mb' => $capMb,
            'folio_revisions_max_per_folio' => $maxRevisions,
            'agent_conversations_retention_days' => $agentDays,
        ];
    }
}
