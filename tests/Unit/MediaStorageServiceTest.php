<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\MediaGovernanceProvider;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ConfigurationService;
use App\Services\MediaStorageService;
use App\Services\PackBridgeService;
use App\Services\SafeUrlFetcherService;
use App\Services\SvgSanitisationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Unit tests for Blank Core Module 8 MediaStorageService:
 * WebP optimisation, focal-point hooks, SVG pass-through, Dual-Zone routing,
 * SSRF-safe external import, media_credit caching/cleanup, and local quota reporting.
 */
class MediaStorageServiceTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @var list<string>
     */
    protected array $createdPublicFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app(PackBridgeService::class)->flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPublicFiles as $absolutePath) {
            if (is_file($absolutePath)) {
                File::delete($absolutePath);
            }
        }

        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function stores_public_raster_upload_as_optimised_webp_and_records_media_credit(): void
    {
        $user = User::factory()->create();
        $service = app(MediaStorageService::class);
        $uploaded = $this->makePngUploadedFile('sample.png', 240, 180);

        $result = $service->storeUploadedMedia(
            file: $uploaded,
            directory: 'general',
            isPrivate: false,
            uploader: $user,
            creditData: [
                'alt_text' => 'Starship bridge console',
                'face' => 'Original artwork',
            ]
        );

        $this->createdPublicFiles[] = public_path($result['path']);

        $this->assertFalse($result['is_private']);
        $this->assertStringStartsWith('images/general/', $result['path']);
        $this->assertFileExists(public_path($result['path']));
        $this->assertLessThanOrEqual(MediaStorageService::TARGET_WEBP_MAX_BYTES, $result['size']);

        if ($service->supportsWebp()) {
            $this->assertSame('image/webp', $result['mime']);
            $this->assertStringEndsWith('.webp', $result['path']);
        }

        $this->assertDatabaseHas('media_credit', [
            'media_uri' => $result['path'],
            'uploaded_by_user_id' => $user->id,
            'alt_text' => 'Starship bridge console',
            'is_private' => 0,
        ]);

        $credits = $service->getCachedCredits();
        $this->assertNotEmpty($credits);
        $this->assertSame($result['path'], $credits[0]['media_uri']);
    }

    #[Test]
    public function stores_private_upload_in_dual_zone_storage_and_resolves_secure_url(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $service = app(MediaStorageService::class);
        $uploaded = $this->makePngUploadedFile('secret.png', 160, 160);

        $result = $service->storeUploadedMedia(
            file: $uploaded,
            isPrivate: true,
            ownerScope: 'core',
            recordId: 42,
            uploader: $user
        );

        $this->assertTrue($result['is_private']);
        $this->assertStringStartsWith('private/media/core/42/', $result['path']);
        $this->assertStringContainsString('/media/secure/core/42/', $result['url']);
        $this->assertStringContainsString('/media/secure/core/42/', helper_media_url($result['path']));
        $this->assertStringContainsString('/media/secure/core/42/', helper_media_url('core/42/locked.webp', true));

        $diskKey = 'media/'.$service->stripPrivatePrefix($result['path']);
        Storage::disk('local')->assertExists($diskKey);

        $this->assertDatabaseHas('media_credit', [
            'media_uri' => $result['path'],
            'is_private' => 1,
        ]);
    }

    #[Test]
    public function passes_svg_uploads_through_svg_sanitiser_without_rasterising(): void
    {
        Storage::fake('local');

        $service = app(MediaStorageService::class);
        $dirtySvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10"/></svg>';
        $uploaded = UploadedFile::fake()->createWithContent('badge.svg', $dirtySvg);

        $result = $service->storeUploadedMedia(
            file: $uploaded,
            isPrivate: true,
            ownerScope: 'core',
            recordId: 7
        );

        $this->assertSame('image/svg+xml', $result['mime']);
        $this->assertStringEndsWith('.svg', $result['path']);

        $storedContent = Storage::disk('local')->get('media/'.$service->stripPrivatePrefix($result['path']));
        $this->assertIsString($storedContent);
        $this->assertStringNotContainsString('<script', $storedContent);
        $this->assertStringContainsString('<rect', $storedContent);
    }

    #[Test]
    public function applies_optional_focal_point_crop_from_pack_bridge_provider(): void
    {
        Storage::fake('local');

        $packBridge = app(PackBridgeService::class);
        $packBridge->registerMediaGovernanceProvider(new class implements MediaGovernanceProvider
        {
            public function canAccessPrivatePath(?User $user, string $relativePath): ?bool
            {
                return null;
            }

            public function protectedMediaPaths(): array
            {
                return [];
            }

            public function rewriteMediaPathReferences(string $oldPath, string $newPath): int
            {
                return 0;
            }

            public function resolveFocalPoint(string $absolutePath, array $context = []): ?array
            {
                return ['x' => 150, 'y' => 100, 'width' => 80, 'height' => 80];
            }
        }, 'test_focal_pack');

        $service = app(MediaStorageService::class);
        $uploaded = $this->makePngUploadedFile('wide.png', 300, 200);

        $result = $service->storeUploadedMedia(
            file: $uploaded,
            isPrivate: true,
            ownerScope: 'core',
            recordId: 9,
            options: ['crop_width' => 80, 'crop_height' => 80]
        );

        $diskBytes = (string) Storage::disk('local')->get('media/'.$service->stripPrivatePrefix($result['path']));
        $dimensions = getimagesizefromstring($diskBytes);

        $this->assertIsArray($dimensions);
        $this->assertSame(80, $dimensions[0]);
        $this->assertSame(80, $dimensions[1]);
    }

    #[Test]
    public function imports_external_image_into_private_storage_with_source_url_credit(): void
    {
        Storage::fake('local');
        config(['app.demo_mode' => false]);

        $pngBytes = $this->generatePngBytes(120, 120);

        Http::fake([
            'https://cdn.example.org/banner.png' => Http::response($pngBytes, 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        $fetcher = new SafeUrlFetcherService(static fn (string $host): array => ['93.184.216.34']);
        $service = new MediaStorageService(
            app(ConfigurationService::class),
            app(SvgSanitisationService::class),
            $fetcher,
            app(PackBridgeService::class),
            app(AuditLogService::class)
        );

        $user = User::factory()->create();

        $result = $service->importFromExternalUrl(
            externalUrl: 'https://cdn.example.org/banner.png',
            ownerScope: 'core',
            recordId: 5,
            uploader: $user
        );

        $this->assertTrue($result['is_private']);
        $this->assertSame('https://cdn.example.org/banner.png', $result['source_url']);
        $this->assertDatabaseHas('media_credit', [
            'media_uri' => $result['path'],
            'source_url' => 'https://cdn.example.org/banner.png',
            'is_private' => 1,
        ]);
    }

    #[Test]
    public function external_import_is_blocked_in_demo_mode(): void
    {
        config(['app.demo_mode' => true]);

        $service = app(MediaStorageService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Demo Mode');

        $service->importFromExternalUrl('https://cdn.example.org/banner.png');
    }

    #[Test]
    public function deletes_private_media_and_prunes_media_credit_row(): void
    {
        Storage::fake('local');

        $admin = User::factory()->webmaster()->create();
        $service = app(MediaStorageService::class);
        $uploaded = $this->makePngUploadedFile('delete-me.png', 100, 100);

        $stored = $service->storeUploadedMedia(
            file: $uploaded,
            isPrivate: true,
            ownerScope: 'core',
            recordId: 11,
            uploader: $admin
        );

        $diskKey = 'media/'.$service->stripPrivatePrefix($stored['path']);
        Storage::disk('local')->assertExists($diskKey);

        $deleted = $service->deleteMediaAndCredit($stored['path'], $admin);

        $this->assertTrue($deleted);
        Storage::disk('local')->assertMissing($diskKey);
        $this->assertDatabaseMissing('media_credit', ['media_uri' => $stored['path']]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'media.deleted',
        ]);
    }

    #[Test]
    public function calculates_local_quota_summary_cleanly(): void
    {
        $summary = app(MediaStorageService::class)->getLocalQuotaSummary();

        $this->assertArrayHasKey('used_bytes', $summary);
        $this->assertArrayHasKey('used_mb', $summary);
        $this->assertArrayHasKey('quota_mb', $summary);
        $this->assertArrayHasKey('percent_used', $summary);
        $this->assertArrayHasKey('status', $summary);
        $this->assertContains($summary['status'], ['nominal', 'warning', 'critical']);
    }

    /**
     * Build a real in-memory PNG UploadedFile so GD/Imagick reads valid binary image bytes.
     */
    protected function makePngUploadedFile(string $filename, int $width, int $height): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $this->generatePngBytes($width, $height));
    }

    protected function generatePngBytes(int $width, int $height): string
    {
        $gd = imagecreatetruecolor($width, $height);
        $colour = imagecolorallocate($gd, 59, 130, 246);
        imagefill($gd, 0, 0, $colour);

        ob_start();
        imagepng($gd);
        $bytes = (string) ob_get_clean();
        imagedestroy($gd);

        return $bytes;
    }
}
