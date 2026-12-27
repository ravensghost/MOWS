<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AuditLogService;
use App\Services\Ed25519EnvelopeService;
use App\Services\PackagePipelineService;
use App\Services\SvgSanitisationService;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Zero-database unit tests for App\Services\PackagePipelineService covering
 * Zip Slip blocking, Zip Bomb caps, ALLOW_UNSIGNED_ZIPS gating, and Ed25519
 * + SHA-256 manifest verification.
 */
class PackagePipelineServiceTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    private PackagePipelineService $pipeline;

    private string $secretKey;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $keypair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($keypair);
        config([
            'app.master_public_key' => base64_encode(sodium_crypto_sign_publickey($keypair)),
            'app.allow_unsigned_zips' => false,
        ]);

        $this->pipeline = new PackagePipelineService(
            new Ed25519EnvelopeService,
            new SvgSanitisationService,
            new AuditLogService
        );

        $this->tempDir = storage_path('framework/testing_pkg_'.uniqid());
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    #[Test]
    public function stage_and_validate_accepts_valid_ed25519_signed_php_package(): void
    {
        $phpContent = "<?php\nreturn ['ok' => true];\n";
        $manifest = [
            'pack_slug' => 'demo_pack',
            'version' => '1.0.0',
            'checksums' => [
                'src/boot.php' => hash('sha256', $phpContent),
            ],
        ];
        $manifestJson = (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $signature = base64_encode(sodium_crypto_sign_detached($manifestJson, $this->secretKey));

        $zipPath = $this->buildZip('signed_valid.zip', [
            'pack_manifest.json' => $manifestJson,
            'package.sig' => $signature,
            'src/boot.php' => $phpContent,
        ]);

        $result = $this->pipeline->stageAndValidate($zipPath);

        try {
            $this->assertTrue($result['signed']);
            $this->assertTrue($result['contains_php']);
            $this->assertSame('demo_pack', $result['manifest']['pack_slug']);
            $this->assertFileExists($result['staging_path'].DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'boot.php');
        } finally {
            $this->pipeline->cleanupStaging($result['staging_path']);
        }
    }

    #[Test]
    public function stage_and_validate_rejects_tampered_file_checksum(): void
    {
        $manifest = [
            'pack_slug' => 'demo_pack',
            'checksums' => [
                'src/boot.php' => hash('sha256', 'original content'),
            ],
        ];
        $manifestJson = (string) json_encode($manifest);
        $signature = base64_encode(sodium_crypto_sign_detached($manifestJson, $this->secretKey));

        $zipPath = $this->buildZip('tampered.zip', [
            'pack_manifest.json' => $manifestJson,
            'package.sig' => $signature,
            'src/boot.php' => '<?php // tampered',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SHA-256 checksum mismatch');

        $this->pipeline->stageAndValidate($zipPath);
    }

    #[Test]
    public function stage_and_validate_blocks_unsigned_php_zip_unless_env_flag_enabled(): void
    {
        $zipPath = $this->buildZip('unsigned.zip', [
            'pack_manifest.json' => '{"pack_slug":"local_dev"}',
            'src/plugin.php' => '<?php echo 1;',
        ]);

        try {
            $this->pipeline->stageAndValidate($zipPath);
            $this->fail('Expected unsigned executable PHP ZIP to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Unsigned executable PHP packages are blocked', $e->getMessage());
        }

        // When ALLOW_UNSIGNED_ZIPS=true, staging succeeds with signed=false
        config(['app.allow_unsigned_zips' => true]);
        $result = $this->pipeline->stageAndValidate($zipPath);

        try {
            $this->assertFalse($result['signed']);
            $this->assertTrue($result['contains_php']);
        } finally {
            $this->pipeline->cleanupStaging($result['staging_path']);
        }
    }

    #[Test]
    public function stage_and_validate_blocks_zip_slip_traversal_and_zip_bomb_caps(): void
    {
        $zipSlipPath = $this->buildZip('zip_slip.zip', [
            '../escape.php' => '<?php evil();',
            'pack_manifest.json' => '{"pack_slug":"evil"}',
        ]);

        try {
            $this->pipeline->stageAndValidate($zipSlipPath);
            $this->fail('Expected Zip Slip archive to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Zip Slip', $e->getMessage());
        }

        $bombPath = $this->buildZip('zip_bomb.zip', [
            'pack_manifest.json' => '{"pack_slug":"big"}',
            'payload.txt' => str_repeat('A', 2048),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('single-file size limit');

        $this->pipeline->stageAndValidate($bombPath, 100, 1024, 4096);
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function buildZip(string $filename, array $entries): string
    {
        $path = $this->tempDir.DIRECTORY_SEPARATOR.$filename;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $entryName => $content) {
            $zip->addFromString($entryName, $content);
        }

        $zip->close();

        return $path;
    }

    #[Test]
    public function install_staged_package_performs_atomic_swap_and_replaces_existing_version(): void
    {
        $targetDir = $this->tempDir.DIRECTORY_SEPARATOR.'installed_demo_pack';
        File::ensureDirectoryExists($targetDir);
        File::put($targetDir.DIRECTORY_SEPARATOR.'version.txt', 'old-version');

        $phpContent = "<?php\nreturn 'v2';\n";
        $manifest = [
            'pack_slug' => 'demo_pack',
            'version' => '2.0.0',
            'checksums' => [
                'src/boot.php' => hash('sha256', $phpContent),
            ],
        ];
        $manifestJson = (string) json_encode($manifest);
        $signature = base64_encode(sodium_crypto_sign_detached($manifestJson, $this->secretKey));

        $zipPath = $this->buildZip('upgrade_v2.zip', [
            'pack_manifest.json' => $manifestJson,
            'package.sig' => $signature,
            'src/boot.php' => $phpContent,
        ]);

        $staged = $this->pipeline->stageAndValidate($zipPath);

        $installed = $this->pipeline->installStagedPackage(
            $staged,
            $targetDir,
            null,
            toggleMaintenance: false,
            runMigrations: false
        );

        $this->assertSame($targetDir, $installed['installed_path']);
        $this->assertTrue($installed['signed']);
        $this->assertFileExists($targetDir.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'boot.php');
        $this->assertFileDoesNotExist($targetDir.DIRECTORY_SEPARATOR.'version.txt');
        $this->assertDirectoryDoesNotExist($staged['staging_path']);
    }

    #[Test]
    public function install_staged_package_rolls_back_atomically_when_post_swap_hook_fails(): void
    {
        $targetDir = $this->tempDir.DIRECTORY_SEPARATOR.'rollback_demo_pack';
        File::ensureDirectoryExists($targetDir);
        File::put($targetDir.DIRECTORY_SEPARATOR.'stable.txt', 'keep-me');

        $phpContent = "<?php\nreturn 'broken';\n";
        $manifest = [
            'pack_slug' => 'rollback_pack',
            'checksums' => [
                'src/broken.php' => hash('sha256', $phpContent),
            ],
        ];
        $manifestJson = (string) json_encode($manifest);
        $signature = base64_encode(sodium_crypto_sign_detached($manifestJson, $this->secretKey));

        $zipPath = $this->buildZip('broken_upgrade.zip', [
            'pack_manifest.json' => $manifestJson,
            'package.sig' => $signature,
            'src/broken.php' => $phpContent,
        ]);

        $staged = $this->pipeline->stageAndValidate($zipPath);

        try {
            $this->pipeline->installStagedPackage(
                $staged,
                $targetDir,
                null,
                toggleMaintenance: false,
                runMigrations: false,
                postSwapHook: static function (): void {
                    throw new RuntimeException('Simulated post-swap failure.');
                }
            );
            $this->fail('Expected post-swap exception to trigger rollback.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated post-swap failure.', $e->getMessage());
        }

        // Previous stable version must be restored intact, and broken file must be gone
        $this->assertFileExists($targetDir.DIRECTORY_SEPARATOR.'stable.txt');
        $this->assertSame('keep-me', File::get($targetDir.DIRECTORY_SEPARATOR.'stable.txt'));
        $this->assertFileDoesNotExist($targetDir.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'broken.php');
    }
}
