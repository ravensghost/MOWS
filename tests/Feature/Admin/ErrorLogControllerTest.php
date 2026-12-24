<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Configuration;
use App\Models\User;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * 1:1 Feature tests for Admin\ErrorLogController <-> resources/views/admin/error_logs.blade.php,
 * covering signed `admin_diag` cookies, secret redaction, 4-key AJAX exception envelopes,
 * `/admin/error-logs` clearance & filtering, log rotation/pruning, and opt-in client error reporting.
 */
class ErrorLogControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function admin_diag_cookie_validates_purely_in_php_and_rejects_tampering_or_demo_mode(): void
    {
        $service = app(ErrorDiagnosticsService::class);
        $cookie = $service->makeSignedCookie(42);

        $this->assertNotNull($cookie);
        $this->assertSame(ErrorDiagnosticsService::COOKIE_NAME, $cookie->getName());
        $this->assertTrue($cookie->isHttpOnly());

        $validRequest = Request::create('/test', 'GET', [], [
            ErrorDiagnosticsService::COOKIE_NAME => (string) $cookie->getValue(),
        ]);
        $this->assertTrue($service->hasValidAdminDiagCookie($validRequest));

        // Tampered signature must be rejected
        $tamperedRequest = Request::create('/test', 'GET', [], [
            ErrorDiagnosticsService::COOKIE_NAME => $cookie->getValue() . 'tampered',
        ]);
        $this->assertFalse($service->hasValidAdminDiagCookie($tamperedRequest));

        // Demo Mode must always suppress admin diagnostic clearance
        config(['app.demo_mode' => true]);
        $this->assertFalse($service->hasValidAdminDiagCookie($validRequest));
        config(['app.demo_mode' => false]);
    }

    #[Test]
    public function admin_login_sets_admin_diag_cookie_and_logout_clears_it(): void
    {
        $webmaster = User::factory()->webmaster()->create([
            'password' => Hash::make('AdminSecret123!'),
        ]);

        $loginResponse = $this->postJson('/login', [
            'email' => $webmaster->email,
            'password' => 'AdminSecret123!',
        ]);

        $loginResponse->assertOk()
            ->assertCookie(ErrorDiagnosticsService::COOKIE_NAME);

        $logoutResponse = $this->actingAs($webmaster)->postJson('/logout');

        $logoutResponse->assertOk()
            ->assertCookieExpired(ErrorDiagnosticsService::COOKIE_NAME);
    }

    #[Test]
    public function redact_secrets_scrubs_passwords_api_keys_webhooks_and_dsn_credentials(): void
    {
        $service = app(ErrorDiagnosticsService::class);

        $raw = implode(' | ', [
            'DB_PASSWORD=SuperSecretPass99',
            'Authorization: Bearer my-secret-jwt-token',
            'api_key=sk-1234567890abcdef1234',
            'https://discord.com/api/webhooks/1234567890/AbCdEfGhIjKlMnOpQrSt',
            'mysql://root:myDbPass@127.0.0.1:3306/mows',
        ]);

        $redacted = $service->redactSecrets($raw);

        $this->assertStringNotContainsString('SuperSecretPass99', $redacted);
        $this->assertStringNotContainsString('my-secret-jwt-token', $redacted);
        $this->assertStringNotContainsString('sk-1234567890abcdef1234', $redacted);
        $this->assertStringNotContainsString('AbCdEfGhIjKlMnOpQrSt', $redacted);
        $this->assertStringNotContainsString('myDbPass', $redacted);
        $this->assertStringContainsString('[REDACTED]', $redacted);
        $this->assertStringContainsString('[REDACTED_WEBHOOK]', $redacted);
    }

    #[Test]
    public function ajax_exceptions_return_canonical_four_key_json_envelopes_with_error_reference_ids(): void
    {
        $this->getJson('/this-route-definitely-does-not-exist-999')
            ->assertStatus(404)
            ->assertJsonStructure(['status', 'message', 'data', 'redirect'])
            ->assertJsonPath('status', 'error');

        $this->getJson('/admin/error-logs')
            ->assertStatus(401)
            ->assertJsonStructure(['status', 'message', 'data', 'redirect'])
            ->assertJsonPath('status', 'error');

        $service = app(ErrorDiagnosticsService::class);
        $diagnostic = $service->captureException(
            new RuntimeException('Failed connecting with DB_PASSWORD=HiddenValue123'),
            Request::create('/boom', 'GET'),
            500
        );

        $this->assertMatchesRegularExpression('/^ERR-\d{8}-[A-Z0-9]{4}$/', $diagnostic['error_id']);
        $this->assertStringNotContainsString('HiddenValue123', $diagnostic['message']);
    }

    #[Test]
    public function error_log_viewer_enforces_clearance_and_filters_redacted_entries(): void
    {
        $webmaster = User::factory()->webmaster()->create();
        $member = User::factory()->member()->create();

        $this->get('/admin/error-logs')
            ->assertRedirect('/login');

        $this->actingAs($member)
            ->get('/admin/error-logs')
            ->assertForbidden();

        $tempLog = storage_path('logs/test_error_diagnostics_' . uniqid() . '.log');
        File::put($tempLog, implode("\n", [
            '[2026-12-15 16:00:00] local.ERROR: [ERR-20261215-AA11] Database failed DB_PASSWORD=SecretLeak',
            '[2026-12-15 16:05:00] local.WARNING: [ERR-20261215-BB22] Slow query detected',
        ]) . "\n");

        try {
            $service = app(ErrorDiagnosticsService::class);
            $filtered = $service->readRecentEntries('ERR-20261215-AA11', 'ERROR', 10, $tempLog);

            $this->assertCount(1, $filtered);
            $this->assertSame('ERR-20261215-AA11', $filtered[0]['error_id']);
            $this->assertStringNotContainsString('SecretLeak', $filtered[0]['message']);
            $this->assertStringContainsString('[REDACTED]', $filtered[0]['message']);
        } finally {
            @unlink($tempLog);
        }

        $this->actingAs($webmaster)
            ->get('/admin/error-logs')
            ->assertOk()
            ->assertSee('Error Log Viewer');
    }

    #[Test]
    public function client_error_reporting_endpoint_honours_opt_in_configuration(): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => 'client_error_reporting_enabled'],
            ['configuration_payload' => '0']
        );

        $this->postJson('/diagnostics/client-error', [
            'message' => 'Uncaught TypeError: cannot read property foo',
            'source' => '/dashboard',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data', null);

        Configuration::updateOrCreate(
            ['configuration_token' => 'client_error_reporting_enabled'],
            ['configuration_payload' => '1']
        );

        $response = $this->postJson('/diagnostics/client-error', [
            'message' => 'Uncaught TypeError: cannot read property bar',
            'source' => '/dashboard',
            'line' => 42,
            'column' => 11,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertMatchesRegularExpression(
            '/^ERR-\d{8}-[A-Z0-9]{4}$/',
            (string) $response->json('data.error_id')
        );
    }

    #[Test]
    public function sync_middleware_clears_admin_diag_cookie_when_user_is_demoted_and_issues_on_promotion(): void
    {
        $service = app(ErrorDiagnosticsService::class);

        // 1. Demoted member carrying a stale signed admin_diag cookie must have it expired
        $member = User::factory()->member()->create();
        $staleCookie = $service->makeSignedCookie((int) $member->id);

        $this->actingAs($member)
            ->withCookie(ErrorDiagnosticsService::COOKIE_NAME, (string) $staleCookie->getValue())
            ->get('/dashboard')
            ->assertCookieExpired(ErrorDiagnosticsService::COOKIE_NAME);

        // 2. Promoted webmaster with no admin_diag cookie receives a fresh signed cookie
        $webmaster = User::factory()->webmaster()->create();

        $this->actingAs($webmaster)
            ->get('/dashboard')
            ->assertCookie(ErrorDiagnosticsService::COOKIE_NAME);
    }

    #[Test]
    public function maybe_rotate_and_prune_logs_rotates_oversized_log_and_prunes_old_archives(): void
    {
        $tempDir = storage_path('logs/test_rotation_' . uniqid());
        File::makeDirectory($tempDir, 0755, true);

        try {
            $activeLog = $tempDir . DIRECTORY_SEPARATOR . 'laravel.log';
            $oldArchive = $tempDir . DIRECTORY_SEPARATOR . 'laravel-2020-01-01-000000.log';
            $recentArchive = $tempDir . DIRECTORY_SEPARATOR . 'laravel-' . now()->subDays(2)->format('Y-m-d-His') . '.log';

            // Create a >5 MB active log plus one expired archive and one recent archive
            File::put($activeLog, str_repeat('A', ErrorDiagnosticsService::MAX_LOG_BYTES + 1024));
            File::put($oldArchive, 'expired archive');
            File::put($recentArchive, 'recent archive');
            touch($oldArchive, now()->subDays(ErrorDiagnosticsService::LOG_RETENTION_DAYS + 2)->timestamp);
            touch($recentArchive, now()->subDays(2)->timestamp);

            $service = app(ErrorDiagnosticsService::class);
            $changed = $service->maybeRotateAndPruneLogs($tempDir, force: true);

            $this->assertTrue($changed);
            $this->assertFileExists($activeLog);
            $this->assertSame(0, filesize($activeLog));
            $this->assertFileDoesNotExist($oldArchive);
            $this->assertFileExists($recentArchive);
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    #[Test]
    public function global_configurations_normalises_diagnostics_boolean_toggles(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        $this->actingAs($webmaster)
            ->postJson('/admin/configurations/update', [
                'settings' => [
                    'critical_error_alerts_enabled' => 'true',
                    'client_error_reporting_enabled' => 'off',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'critical_error_alerts_enabled',
            'configuration_payload' => '1',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'client_error_reporting_enabled',
            'configuration_payload' => '0',
        ]);
    }
}