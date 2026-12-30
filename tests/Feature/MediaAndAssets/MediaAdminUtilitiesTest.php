<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Contracts\MediaGovernanceProvider;
use App\Models\Configuration;
use App\Models\User;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Module 8 Admin utilities:
 * Global Configurations Media Storage + Test Connection, Command Centre local quota,
 * Orphaned Media Pruner (24-hour grace window & PackBridge protection), and
 * paced Legacy Image-to-WebP Batch Converter.
 */
class MediaAdminUtilitiesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @var list<string>
     */
    protected array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
        config(['app.demo_mode' => false]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                File::delete($path);
            }
        }

        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function webmaster_can_save_encrypted_s3_secret_and_test_local_media_connection(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->postJson('/admin/configurations/update', [
                'configuration_token' => 'media_s3_secret',
                'configuration_payload' => 'super-secret-r2-key',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.media_s3_secret.configuration_payload', '••••••••');

        $stored = Configuration::where('configuration_token', 'media_s3_secret')->value('configuration_payload');
        $this->assertNotSame('super-secret-r2-key', $stored);
        $this->assertSame('super-secret-r2-key', Crypt::decryptString((string) $stored));

        $this->actingAs($admin)
            ->postJson('/admin/configurations/test-media-storage')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.driver', 'local')
            ->assertJsonPath('data.ok', true);
    }

    #[Test]
    public function command_centre_json_includes_local_media_quota_summary(): void
    {
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->getJson('/admin/command-centre')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'data' => [
                    'mediaQuota' => [
                        'used_bytes',
                        'used_mb',
                        'quota_mb',
                        'percent_used',
                        'status',
                        'file_count',
                    ],
                ],
            ]);
    }

    #[Test]
    public function orphan_scanner_respects_24_hour_grace_window_and_pack_bridge_protection(): void
    {
        $admin = User::factory()->webmaster()->create();
        $dir = public_path('images/general');
        File::ensureDirectoryExists($dir);

        $recentFile = $dir.DIRECTORY_SEPARATOR.'test_recent_orphan.txt';
        $staleFile = $dir.DIRECTORY_SEPARATOR.'test_stale_orphan.txt';
        $protectedFile = $dir.DIRECTORY_SEPARATOR.'test_protected_pack.txt';

        File::put($recentFile, 'recent');
        File::put($staleFile, 'stale');
        File::put($protectedFile, 'protected');

        touch($staleFile, now()->subHours(30)->timestamp);
        touch($protectedFile, now()->subHours(30)->timestamp);

        $this->tempFiles = array_merge($this->tempFiles, [$recentFile, $staleFile, $protectedFile]);

        app(PackBridgeService::class)->registerMediaGovernanceProvider(new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                return null;
            }

            public function protectedMediaPaths(): array
            {
                return ['images/general/test_protected_pack.txt'];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 0;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return null;
            }
        }, 'test_pack');

        $scanResponse = $this->actingAs($admin)
            ->getJson('/admin/assets/orphans/scan')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $orphanPaths = array_column($scanResponse->json('data.orphans'), 'path');
        $recentPaths = array_column($scanResponse->json('data.skipped_recent'), 'path');

        $this->assertContains('images/general/test_stale_orphan.txt', $orphanPaths);
        $this->assertNotContains('images/general/test_protected_pack.txt', $orphanPaths);
        $this->assertContains('images/general/test_recent_orphan.txt', $recentPaths);

        $this->actingAs($admin)
            ->postJson('/admin/assets/orphans/prune')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFileDoesNotExist($staleFile);
        $this->assertFileExists($recentFile);
        $this->assertFileExists($protectedFile);
    }

    #[Test]
    public function orphan_pruner_and_webp_converter_are_blocked_in_demo_mode(): void
    {
        config(['app.demo_mode' => true]);
        $admin = User::factory()->webmaster()->create();

        $this->actingAs($admin)
            ->postJson('/admin/assets/orphans/prune')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($admin)
            ->postJson('/admin/assets/webp/convert')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function legacy_webp_scanner_excludes_favicons_and_apple_touch_icons(): void
    {
        $admin = User::factory()->webmaster()->create();

        $response = $this->actingAs($admin)
            ->getJson('/admin/assets/webp/scan')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $paths = array_column($response->json('data.candidates'), 'path');
        foreach ($paths as $path) {
            $this->assertStringNotContainsString('favicon', strtolower($path));
            $this->assertStringNotContainsString('apple-touch-icon', strtolower($path));
        }
    }
}
