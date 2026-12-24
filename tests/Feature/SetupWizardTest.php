<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Mail\MowsNotificationMail;
use App\Models\User;
use App\Services\ErrorDiagnosticsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature tests for Section 5.3A.4 Setup Wizard Baseline Hardening:
 * Step 1 readiness checks, safe .env escaping/pre-fill, Step 2 test email,
 * Host Transfer / Re-Link Mode verification, and post-install lockout.
 */
class SetupWizardTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Execute a callback with `installed.lock` temporarily removed, always restoring it afterwards.
     */
    private function withoutInstalledLock(callable $callback): void
    {
        $lockPath = storage_path('framework/installed.lock');
        $hadLock = File::exists($lockPath);
        $originalContents = $hadLock ? (string) File::get($lockPath) : null;

        if ($hadLock) {
            File::delete($lockPath);
        }

        try {
            $callback($lockPath);
        } finally {
            if ($hadLock && $originalContents !== null) {
                File::put($lockPath, $originalContents);
            } elseif (! $hadLock && File::exists($lockPath)) {
                File::delete($lockPath);
            }
        }
    }

    #[Test]
    public function setup_routes_return_404_when_installed_lock_is_present(): void
    {
        $lockPath = storage_path('framework/installed.lock');
        $hadLock = File::exists($lockPath);
        if (! $hadLock) {
            File::ensureDirectoryExists(dirname($lockPath));
            File::put($lockPath, json_encode(['installed_at' => now()->toIso8601String()]));
        }

        try {
            $this->get('/setup')->assertNotFound();
        } finally {
            if (! $hadLock && File::exists($lockPath)) {
                File::delete($lockPath);
            }
        }
    }

    #[Test]
    public function env_formatting_and_parsing_safely_preserve_special_characters_in_passwords(): void
    {
        $controller = app(SetupWizardController::class);
        $trickyPassword = 'P@ss#Word$With"Quotes\\And Spaces!';

        $formatted = $controller->formatEnvValue($trickyPassword, true);
        $sampleEnv = "APP_ENV=local\n# DB_PASSWORD=old\nCACHE_STORE=file\n";
        $updatedEnv = $controller->applyEnvReplacements($sampleEnv, [
            'APP_ENV' => 'production',
            'DB_PASSWORD' => $formatted,
            'CACHE_STORE' => 'database',
        ]);

        $tempEnv = storage_path('framework/testing_setup_env_'.uniqid().'.env');
        File::put($tempEnv, $updatedEnv);

        try {
            $parsed = $controller->readEnvValues($tempEnv);

            $this->assertSame('production', $parsed['APP_ENV']);
            $this->assertSame('database', $parsed['CACHE_STORE']);
            $this->assertSame($trickyPassword, $parsed['DB_PASSWORD']);
        } finally {
            @unlink($tempEnv);
        }
    }

    #[Test]
    public function setup_index_renders_expanded_readiness_checks_without_echoing_db_password(): void
    {
        $this->withoutInstalledLock(function (): void {
            $response = $this->get('/setup');

            $response->assertOk()
                ->assertViewHas('requirements', function (array $reqs): bool {
                    return array_key_exists('php_8_5_plus', $reqs)
                        && ! array_key_exists('php_8_3_plus', $reqs)
                        && array_key_exists('env_writable', $reqs)
                        && array_key_exists('skins_writable', $reqs)
                        && array_key_exists('images_writable', $reqs)
                        && array_key_exists('schema_dump_present', $reqs)
                        && array_key_exists('storage_htaccess_locked', $reqs);
                })
                ->assertViewHas('envDefaults', function (array $defaults): bool {
                    return array_key_exists('has_db_password', $defaults)
                        && ! array_key_exists('db_password', $defaults)
                        && ! array_key_exists('mail_password', $defaults);
                });
        });
    }

    #[Test]
    public function step_two_test_email_endpoint_dispatches_diagnostic_mail(): void
    {
        Mail::fake();

        $this->withoutInstalledLock(function (): void {
            $response = $this->postJson('/setup/test-email', [
                'test_email' => 'webmaster@example.test',
                'mail_mailer' => 'log',
                'mail_from_address' => 'no-reply@example.test',
                'mail_from_name' => 'MOWS Setup Test',
            ]);

            $response->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.recipient', 'webmaster@example.test')
                ->assertJsonPath('data.mailer', 'log');

            Mail::assertSent(MowsNotificationMail::class, function (MowsNotificationMail $mail): bool {
                return $mail->hasTo('webmaster@example.test');
            });
        });
    }

    #[Test]
    public function relink_mode_rejects_invalid_webmaster_password_and_accepts_valid_existing_webmaster(): void
    {
        $webmaster = User::factory()->webmaster()->create([
            'password' => Hash::make('RelinkSecret123!'),
        ]);

        $this->withoutInstalledLock(function (string $lockPath) use ($webmaster): void {
            // 1. Invalid password must fail with 422 and NOT write installed.lock
            $this->withSession(['setup_relink_mode' => true])
                ->postJson('/setup/complete', [
                    'admin_email' => $webmaster->email,
                    'password' => 'WrongPassword!',
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');

            $this->assertFileDoesNotExist($lockPath);

            // 2. Valid existing Webmaster credentials succeed, write installed.lock, and queue admin_diag
            $this->withSession(['setup_relink_mode' => true])
                ->postJson('/setup/complete', [
                    'admin_email' => $webmaster->email,
                    'password' => 'RelinkSecret123!',
                ])
                ->assertOk()
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.mode', 'relink')
                ->assertCookie(ErrorDiagnosticsService::COOKIE_NAME);

            $this->assertFileExists($lockPath);
        });
    }

    #[Test]
    public function fresh_baseline_seeding_provisions_missing_permissions_books_toc_and_user_defaults(): void
    {
        // Invoke the private seeding helpers directly inside the transaction so we verify
        // every required permission, Book, ToC entry, and configuration without wiping existing webmasters.
        $controller = app(SetupWizardController::class);

        $seedRoles = new \ReflectionMethod($controller, 'seedRolesAndPermissions');
        $seedRoles->setAccessible(true);
        $seedRoles->invoke($controller);

        $seedBaseline = new \ReflectionMethod($controller, 'seedBlankCoreBaseline');
        $seedBaseline->setAccessible(true);
        $seedBaseline->invoke($controller, [
            'minimum_joining_age' => '16',
            'rating_language_max' => '3',
            'rating_sex_max' => '2',
            'rating_violence_max' => '3',
            'ai_policy_rating' => '1-0-0',
        ]);

        $this->assertDatabaseHas('permissions', ['name' => 'view_audit_logs']);
        $this->assertDatabaseHas('permissions', ['name' => 'manage_content_reports']);
        $this->assertDatabaseHas('permissions', ['name' => 'bypass_content_shield']);

        $userRole = Role::where('name', 'user')->where('guard_name', 'web')->firstOrFail();
        $this->assertTrue($userRole->hasPermissionTo('edit_folio'));
        $this->assertTrue($userRole->hasPermissionTo('publish_folio'));
        $this->assertTrue($userRole->hasPermissionTo('bypass_content_shield'));

        $this->assertDatabaseHas('books', ['book_url' => '/admin/audit-logs']);
        $this->assertDatabaseHas('books', ['book_url' => '/admin/content-reports']);
        $this->assertDatabaseHas('books', ['book_url' => '/admin/error-logs']);
        $this->assertDatabaseHas('table_of_contents', ['destination_url' => '/admin/audit-logs']);
        $this->assertDatabaseHas('table_of_contents', ['destination_url' => '/admin/content-reports']);
        $this->assertDatabaseHas('table_of_contents', ['destination_url' => '/admin/error-logs']);

        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'minimum_joining_age',
            'configuration_payload' => '16',
        ]);
        $this->assertDatabaseHas('configurations', [
            'configuration_token' => 'ai_policy_rating',
            'configuration_payload' => '1-0-0',
        ]);
    }
}
