<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Services\DatabaseHealthService;
use App\Services\ModuleService;
use App\Services\PackBridgeService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for Blank Core's Declarative Module Runtime Renderer,
 * ModuleDataSourceProvider hydration, and DatabaseHealthService MaintenanceTaskProvider.
 */
class DeclarativeModuleRendererTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected string $blueprintPath = '';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
        $this->blueprintPath = storage_path('app/module_blueprints/test_declarative_cards.json');
    }

    protected function tearDown(): void
    {
        if (is_file($this->blueprintPath)) {
            File::delete($this->blueprintPath);
        }

        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function resolves_declarative_blueprint_and_hydrates_whitelisted_data_source(): void
    {
        File::ensureDirectoryExists(dirname($this->blueprintPath));
        File::put($this->blueprintPath, (string) json_encode([
            'title' => 'Latest Updates',
            'data_source' => 'test_updates',
            'blocks' => [
                ['type' => 'heading', 'content' => 'Recent Activity'],
                ['type' => 'list', 'title_key' => 'title', 'meta_key' => 'meta'],
            ],
        ]));

        app(PackBridgeService::class)->registerProvider('ModuleDataSourceProvider', new class
        {
            public function supportsDataSource(string $sourceKey): bool
            {
                return $sourceKey === 'test_updates';
            }

            public function fetchDataSource(string $sourceKey, array $settings, ?User $user): array
            {
                return [
                    ['title' => 'First Entry', 'meta' => 'Today'],
                ];
            }
        }, 'test_pack');

        $mockModule = (object) [
            'module_token' => 'test_declarative_cards',
            'module_default_settings' => ['render_mode' => 'declarative'],
            'pivot' => (object) ['access_clearance' => 'public', 'book_config' => []],
        ];

        $resolved = app(ModuleService::class)->resolveForRender($mockModule);

        $this->assertNotNull($resolved);
        $this->assertSame('modules.core._declarative_renderer', $resolved['view']);
        $this->assertCount(1, $resolved['hydrated']['records']);
        $this->assertSame('First Entry', $resolved['hydrated']['records'][0]['title']);
    }

    #[Test]
    public function database_health_service_executes_registered_maintenance_task_providers(): void
    {
        app(PackBridgeService::class)->registerProvider('MaintenanceTaskProvider', new class
        {
            public function runMaintenance(): int
            {
                return 7;
            }
        }, 'test_pack');

        $result = app(DatabaseHealthService::class)->runPruning();

        $this->assertTrue($result['ran']);
        $this->assertSame(1, $result['pack_tasks_executed']);
        $this->assertSame(7, $result['pack_rows_pruned']);
    }
}
