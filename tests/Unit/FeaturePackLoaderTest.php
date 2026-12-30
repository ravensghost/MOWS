<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\RunPackMiddleware;
use App\Models\Configuration;
use App\Models\InstalledPack;
use App\Models\User;
use App\Providers\FeaturePackServiceProvider;
use App\Services\FeaturePackLoaderService;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use ZipArchive;

/**
 * Unit and lifecycle tests for Blank Core Feature Pack Loader, PackBridgeService
 * generic provider registry, EnsureFeatureEnabled, RunPackMiddleware, and
 * FeaturePackServiceProvider crash safety.
 */
class FeaturePackLoaderTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @var list<string>
     */
    protected array $cleanupDirs = [];

    /**
     * @var list<string>
     */
    protected array $cleanupFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
        FeaturePackServiceProvider::resetForTesting();
        config(['app.demo_mode' => false, 'app.safe_mode' => false, 'app.allow_unsigned_zips' => true]);
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupFiles as $file) {
            if (is_file($file)) {
                File::delete($file);
            }
        }

        foreach ($this->cleanupDirs as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        app(PackBridgeService::class)->flush();
        FeaturePackServiceProvider::resetForTesting();
        parent::tearDown();
    }

    #[Test]
    public function generic_provider_registry_and_web_middleware_pass_through_work(): void
    {
        $bridge = app(PackBridgeService::class);
        $providerA = new \stdClass;
        $providerA->name = 'alpha';
        $providerB = new \stdClass;
        $providerB->name = 'beta';

        $bridge->registerProvider('LaunchChecklistProvider', $providerA, 'pack_a');
        $bridge->registerProvider('LaunchChecklistProvider', $providerB, 'pack_b');

        $resolved = $bridge->getProviders('LaunchChecklistProvider');
        $this->assertCount(2, $resolved);
        $this->assertSame('alpha', $resolved[0]->name);
        $this->assertSame('beta', $resolved[1]->name);

        $bridge->registerWebMiddleware(static function (Request $request, \Closure $next): Response {
            $response = $next($request);
            $response->headers->set('X-Pack-Middleware', 'executed');

            return $response;
        });

        $middleware = new RunPackMiddleware($bridge);
        $response = $middleware->handle(
            Request::create('/test', 'GET'),
            static fn (): Response => new Response('ok', 200)
        );

        $this->assertSame('executed', $response->headers->get('X-Pack-Middleware'));
    }

    #[Test]
    public function ensure_feature_enabled_gates_pack_and_sub_pillar_toggles(): void
    {
        InstalledPack::create([
            'pack_slug' => 'correspondence_studio',
            'pack_title' => 'Correspondence Studio',
            'version' => '1.0.0',
            'is_enabled' => true,
            'manifest_json' => (string) json_encode([
                'slug' => 'correspondence_studio',
                'sub_pillars' => [
                    'messaging' => 'correspondence_messaging_enabled',
                ],
            ]),
        ]);

        Configuration::updateOrCreate(
            ['configuration_token' => 'correspondence_messaging_enabled'],
            ['configuration_payload' => '1']
        );
        Cache::forget('configurations_global');

        $middleware = new EnsureFeatureEnabled(app(PackBridgeService::class));

        $ok = $middleware->handle(
            Request::create('/correspondence', 'GET'),
            static fn (): Response => new Response('ok', 200),
            'correspondence_studio.messaging'
        );
        $this->assertSame(200, $ok->getStatusCode());

        // Turn off sub-pillar toggle -> must return 404
        Configuration::updateOrCreate(
            ['configuration_token' => 'correspondence_messaging_enabled'],
            ['configuration_payload' => '0']
        );
        Cache::forget('configurations_global');

        $this->expectException(NotFoundHttpException::class);
        $middleware->handle(
            Request::create('/correspondence', 'GET'),
            static fn (): Response => new Response('ok', 200),
            'correspondence_studio.messaging'
        );
    }

    #[Test]
    public function installs_seeds_permissions_enforces_reverse_dependencies_uninstalls_and_purges(): void
    {
        $admin = User::factory()->webmaster()->create();
        $loader = app(FeaturePackLoaderService::class);

        $baseZip = $this->createTestPackZip([
            'slug' => 'test_base_pack',
            'title' => 'Test Base Pack',
            'version' => '1.0.0',
            'min_core_version' => '1.0.0',
            'permissions' => ['manage_test_base_pack'],
            'ephemeral_tables' => ['test_base_ephemeral'],
            'protected_user_attributes' => ['test_secret_token'],
        ]);

        $this->cleanupDirs[] = base_path('packs/test_base_pack');
        $this->cleanupDirs[] = public_path('packs/test_base_pack');

        $installed = $loader->installFromZip($baseZip, $admin, toggleMaintenance: false);

        $this->assertSame('test_base_pack', $installed['pack']->pack_slug);
        $this->assertContains('manage_test_base_pack', $installed['seeded_permissions']);
        $this->assertTrue(Permission::where('name', 'manage_test_base_pack')->exists());
        $this->assertTrue(app(PackBridgeService::class)->isFeatureEnabled('test_base_pack'));
        $this->assertContains('test_secret_token', app(PackBridgeService::class)->protectedUserAttributes());
        $this->assertContains('test_base_ephemeral', app(PackBridgeService::class)->ephemeralTables());

        // Register a dependent pack requiring test_base_pack
        InstalledPack::create([
            'pack_slug' => 'test_child_pack',
            'pack_title' => 'Test Child Pack',
            'version' => '1.0.0',
            'is_enabled' => true,
            'manifest_json' => (string) json_encode([
                'slug' => 'test_child_pack',
                'requires' => ['test_base_pack' => '^1.0'],
            ]),
        ]);

        // Blocking toggle-off when dependent is active
        try {
            $loader->toggle('test_base_pack', false, cascadeDependents: false, actor: $admin);
            $this->fail('Expected RuntimeException when disabling a pack with active dependents.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('test_child_pack', $e->getMessage());
        }

        // Non-destructive uninstall with cascade preserves permission & DB row
        $uninstallResult = $loader->uninstall('test_base_pack', cascadeDependents: true, actor: $admin);
        $this->assertSame(['test_child_pack'], $uninstallResult['cascaded']);
        $this->assertDirectoryDoesNotExist(base_path('packs/test_base_pack'));
        $this->assertTrue(Permission::where('name', 'manage_test_base_pack')->exists());
        $this->assertDatabaseHas('installed_packs', ['pack_slug' => 'test_base_pack', 'is_enabled' => 0]);

        // Separate Purge Data removes permission and registry row
        $purgeResult = $loader->purgeData('test_base_pack', $admin);
        $this->assertContains('manage_test_base_pack', $purgeResult['removed_permissions']);
        $this->assertFalse(Permission::where('name', 'manage_test_base_pack')->exists());
        $this->assertDatabaseMissing('installed_packs', ['pack_slug' => 'test_base_pack']);
    }

    #[Test]
    public function bootloader_handles_missing_pack_directory_gracefully_without_crashing(): void
    {
        InstalledPack::create([
            'pack_slug' => 'ghost_missing_pack',
            'pack_title' => 'Ghost Pack',
            'version' => '1.0.0',
            'is_enabled' => true,
            'provider_class' => 'Packs\\Ghost\\GhostServiceProvider',
        ]);

        $bridge = app(PackBridgeService::class);
        $provider = new FeaturePackServiceProvider(app());
        $provider->bootInstalledPacks($bridge);

        $failures = $bridge->bootFailures();
        $this->assertArrayHasKey('ghost_missing_pack', $failures);
        $this->assertStringContainsString('missing on disk', $failures['ghost_missing_pack']);
    }

    /**
     * Build a minimal temporary Feature Pack ZIP archive for lifecycle tests.
     *
     * @param  array<string, mixed>  $manifest
     */
    protected function createTestPackZip(array $manifest): string
    {
        $zipPath = storage_path('app/private/test_pack_'.uniqid().'.zip');
        File::ensureDirectoryExists(dirname($zipPath));

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('pack.json', (string) json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->addFromString('public/pack.css', '/* test pack asset */');
        $zip->close();

        $this->cleanupFiles[] = $zipPath;

        return $zipPath;
    }
}
