<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Module;
use App\Services\ModuleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for App\Services\ModuleService covering owner-scoped view
 * resolution, @ModuleManifest discovery, and settings decoding.
 */
class ModuleServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ModuleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->service = new ModuleService;
    }

    #[Test]
    public function resolve_view_name_finds_core_modules_in_owner_scoped_folder(): void
    {
        $this->assertSame('modules.core.document', $this->service->resolveViewName('document'));
        $this->assertSame('modules.core.html', $this->service->resolveViewName('html'));
        $this->assertSame('modules.core.image', $this->service->resolveViewName('image'));
        $this->assertSame('modules.core.user_account_summary', $this->service->resolveViewName('user_account_summary'));
    }

    #[Test]
    public function resolve_view_name_returns_null_for_missing_modules(): void
    {
        $this->assertNull($this->service->resolveViewName('non_existent_pack_module'));
    }

    #[Test]
    public function sync_from_disk_discovers_core_manifests_and_caches_modules_manifest(): void
    {
        $result = $this->service->syncFromDisk();

        $this->assertGreaterThan(0, $result['synced_count']);
        $this->assertIsArray(Cache::get(Module::CACHE_KEY));
        $this->assertArrayHasKey('document', $result['modules']);
    }

    #[Test]
    public function decode_settings_unwraps_double_encoded_json_safely(): void
    {
        $doubleEncoded = json_encode(json_encode(['title' => 'Welcome', 'limit' => 5]));

        $this->assertSame(
            ['title' => 'Welcome', 'limit' => 5],
            $this->service->decodeSettings($doubleEncoded)
        );
        $this->assertSame([], $this->service->decodeSettings('{invalid-json'));
    }
}
