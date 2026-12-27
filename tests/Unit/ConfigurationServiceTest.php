<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Configuration;
use App\Services\ConfigurationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\ConfigurationService and setting() / feature_enabled() helpers.
 */
class ConfigurationServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ConfigurationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->service = app(ConfigurationService::class);
    }

    #[Test]
    public function get_set_and_is_enabled_manage_cached_configurations_cleanly(): void
    {
        $this->service->set('test_feature_flag', true);
        $this->service->set('test_string_token', 'MOWS Core');

        $this->assertTrue($this->service->isEnabled('test_feature_flag'));
        $this->assertTrue(feature_enabled('test_feature_flag'));
        $this->assertSame('MOWS Core', setting('test_string_token'));
        $this->assertSame('fallback', setting('non_existent_token', 'fallback'));
        $this->assertIsArray(Cache::get(Configuration::CACHE_KEY));
    }
}
