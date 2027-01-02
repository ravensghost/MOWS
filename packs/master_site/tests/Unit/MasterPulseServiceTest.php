<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MasterPulseService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\MasterPulseService covering v1 local offline fallbacks
 * and cache storage.
 */
class MasterPulseServiceTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function master_pulse_returns_cached_local_fallbacks_in_v1(): void
    {
        $service = new MasterPulseService;

        $version = $service->getEngineVersion();
        $this->assertSame('local_fallback', $version['source']);
        $this->assertSame((string) config('app.version', '1.0.0'), $version['version']);
        $this->assertIsArray(Cache::get(MasterPulseService::VERSION_CACHE_KEY));

        $policies = $service->getAiPoliciesFeed();
        $this->assertSame('local_fallback', $policies['source']);
        $this->assertSame([], $policies['providers']);
        $this->assertIsArray(Cache::get(MasterPulseService::AI_POLICIES_CACHE_KEY));
    }
}
