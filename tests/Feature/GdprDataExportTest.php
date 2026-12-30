<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\GdprExportProvider;
use App\Models\User;
use App\Models\UserPasskey;
use App\Services\PackBridgeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * Feature tests for self-service GDPR "Export My Data & Stories" ZIP downloads,
 * SHA-256 manifest verification, protected-attribute & secret scrubbing,
 * `PackBridgeService::GdprExportProvider` integration, Zip Slip protection,
 * audit logging, and Demo Mode lockout.
 */
class GdprDataExportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        app(PackBridgeService::class)->flush();
        config(['app.demo_mode' => false]);
    }

    protected function tearDown(): void
    {
        app(PackBridgeService::class)->flush();
        parent::tearDown();
    }

    #[Test]
    public function guests_cannot_export_gdpr_data(): void
    {
        $this->postJson(route('profile.export'))
            ->assertUnauthorized();

        $this->post(route('profile.export'))
            ->assertRedirect(route('login', absolute: false));
    }

    #[Test]
    public function member_can_download_valid_gdpr_zip_with_sha256_manifest_and_scrubbed_secrets(): void
    {
        $member = User::factory()->member()->create([
            'name' => 'Export Tester',
            'email' => 'export.tester@example.test',
        ]);

        // Normalised user preference (should be exported)
        $member->setAttr('timezone', 'Europe/London');

        // Protected & internal security attributes (must be scrubbed from export)
        $member->markForcePasswordChange();
        $member->applyTemporaryMute(24, 'Testing mute');
        $member->enableTotpMfa(
            encryptedSecret: 'enc-secret-payload',
            hashedBackupCodes: ['hash-code-1', 'hash-code-2'],
            initialTimestep: 123456
        );

        $secretPublicKey = "-----BEGIN PUBLIC KEY-----\nSECRET_TEST_KEY\n-----END PUBLIC KEY-----";
        $member->passkeys()->create([
            'passkey_label' => 'Studio YubiKey',
            'credential_id' => 'cred-id-raw-value',
            'credential_id_hash' => UserPasskey::hashCredentialId('cred-id-raw-value'),
            'public_key_pem' => $secretPublicKey,
            'sign_count' => 3,
            'transports_json' => ['usb'],
        ]);

        $response = $this->actingAs($member)
            ->post(route('profile.export'));

        $response->assertOk()
            ->assertHeader('content-type', 'application/zip');

        $binaryResponse = $response->baseResponse;
        $this->assertTrue(method_exists($binaryResponse, 'getFile'));
        $filePath = $binaryResponse->getFile()->getPathname();
        $this->assertFileExists($filePath);

        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($filePath));

        try {
            $manifestRaw = $zip->getFromName('manifest.json');
            $this->assertIsString($manifestRaw);

            /** @var array<string, mixed> $manifest */
            $manifest = json_decode($manifestRaw, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame((int) $member->id, $manifest['user_id']);
            $this->assertIsArray($manifest['checksums_sha256'] ?? null);

            foreach ($manifest['checksums_sha256'] as $entryPath => $expectedHash) {
                $contents = $zip->getFromName((string) $entryPath);
                $this->assertIsString($contents, "Missing archive entry: {$entryPath}");
                $this->assertSame((string) $expectedHash, hash('sha256', $contents));
            }

            $accountRaw = $zip->getFromName('core/account.json');
            $this->assertIsString($accountRaw);
            $this->assertStringContainsString('export.tester@example.test', $accountRaw);
            $this->assertStringNotContainsString('password', $accountRaw);
            $this->assertStringNotContainsString('remember_token', $accountRaw);

            $prefsRaw = $zip->getFromName('core/preferences_and_attributes.json');
            $this->assertIsString($prefsRaw);
            $this->assertStringContainsString('Europe/London', $prefsRaw);
            $this->assertStringNotContainsString('totp_secret_encrypted', $prefsRaw);
            $this->assertStringNotContainsString('totp_backup_codes_json', $prefsRaw);
            $this->assertStringNotContainsString('force_password_change', $prefsRaw);
            $this->assertStringNotContainsString('muted_until', $prefsRaw);

            $securityRaw = $zip->getFromName('core/security_summary.json');
            $this->assertIsString($securityRaw);
            $this->assertStringContainsString('Studio YubiKey', $securityRaw);
            $this->assertStringNotContainsString('SECRET_TEST_KEY', $securityRaw);
            $this->assertStringNotContainsString('hash-code-1', $securityRaw);
        } finally {
            $zip->close();
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $member->id,
            'action' => 'user.gdpr_exported',
        ]);
    }

    #[Test]
    public function gdpr_export_merges_pack_bridge_providers_and_rejects_zip_slip_paths(): void
    {
        $member = User::factory()->member()->create();

        $provider = new class implements GdprExportProvider
        {
            public function exportSectionKey(): string
            {
                return 'story_library';
            }

            public function exportForUser(User $user): array
            {
                return [
                    'data' => [
                        'folios_count' => 2,
                    ],
                    'files' => [
                        'chapter-01.md' => "# Chapter 1\nAuthored content.\n",
                        '../../etc/passwd' => 'malicious traversal payload',
                    ],
                ];
            }
        };

        app(PackBridgeService::class)->registerProvider('GdprExportProvider', $provider, 'story_library');

        $response = $this->actingAs($member)->post(route('profile.export'));
        $response->assertOk();

        $filePath = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($filePath));

        try {
            $this->assertNotFalse($zip->locateName('packages/story_library/data.json'));
            $this->assertSame("# Chapter 1\nAuthored content.\n", $zip->getFromName('packages/story_library/chapter-01.md'));
            $this->assertFalse($zip->locateName('etc/passwd'));
            $this->assertFalse($zip->locateName('packages/story_library/../../etc/passwd'));
        } finally {
            $zip->close();
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
    }

    #[Test]
    public function demo_mode_blocks_gdpr_export_and_user_configurations_surfaces_notice(): void
    {
        $member = User::factory()->member()->create();
        config(['app.demo_mode' => true]);

        $this->actingAs($member)
            ->postJson(route('profile.export'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        $this->actingAs($member)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('gdpr-export-form', false)
            ->assertSee('Disabled in Demo Mode');
    }
}
