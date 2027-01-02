<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Shared-hosting-safe remote synchronisation client for Master Site feeds
 * (`pulse.json`, `/api/engine/version`, `/api/engine/ai-policies`).
 *
 * In Pure Blank Core v1, returns cached local offline fallback snapshots so
 * child sites never block on external network calls.
 */
class MasterPulseService
{
    public const VERSION_CACHE_KEY = 'master_pulse_version';

    public const AI_POLICIES_CACHE_KEY = 'master_pulse_ai_policies';

    public const PULSE_TTL_SECONDS = 21600; // 6 hours

    /**
     * Retrieve the latest engine version metadata (cached with local v1 fallback).
     *
     * @return array{version: string, release_notes_url: string, docs_updated_at: string|null, source: string}
     */
    public function getEngineVersion(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::VERSION_CACHE_KEY);
        }

        return Cache::remember(self::VERSION_CACHE_KEY, self::PULSE_TTL_SECONDS, function (): array {
            // [FUTURE: Track 3 | Master Site] Fetch remote GET /api/engine/version via Http::get() with Ed25519 verification here; v1 returns local fallback only.
            return [
                'version' => (string) config('app.version', '1.0.0'),
                'release_notes_url' => 'https://mows.download/releases',
                'docs_updated_at' => null,
                'source' => 'local_fallback',
            ];
        });
    }

    /**
     * Retrieve the curated AI policy and provider rankings feed (cached with local v1 fallback).
     *
     * @return array{providers: array<int, array<string, mixed>>, updated_at: string|null, source: string}
     */
    public function getAiPoliciesFeed(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::AI_POLICIES_CACHE_KEY);
        }

        return Cache::remember(self::AI_POLICIES_CACHE_KEY, self::PULSE_TTL_SECONDS, function (): array {
            // [FUTURE: Track 3 | Master Site] Fetch remote GET /api/engine/ai-policies via Http::get() with signed GitHub backup failover here; v1 returns local fallback only.
            return [
                'providers' => [],
                'updated_at' => null,
                'source' => 'local_fallback',
            ];
        });
    }

    /**
     * Flush all cached Master Pulse payloads.
     */
    public function forgetCaches(): void
    {
        Cache::forget(self::VERSION_CACHE_KEY);
        Cache::forget(self::AI_POLICIES_CACHE_KEY);
    }
}
