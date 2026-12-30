<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\User;
use App\Models\UserPasskey;
use App\Services\AccountErasureService;
use App\Services\EmergencyAccessService;
use App\Services\PasskeyService;
use App\Services\TotpMfaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * End-to-end feature tests for pure-PHP WebAuthn Passkeys (lbuchs/webauthn),
 * RFC 6238 TOTP MFA (pragmarx/google2fa + chillerlan/php-qrcode), timestep replay
 * protection, single-use backup codes, per-role EnsureMfaEnrolled middleware,
 * GDPR account erasure scrubbing, and APP_DEMO_MODE security lockout.
 */
class PasskeyAndTotpMfaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'app.url' => 'https://mows.test',
            'app.demo_mode' => false,
        ]);

        $this->setConfig(PasskeyService::CONFIG_ENABLED, '1');
        $this->setConfig(TotpMfaService::CONFIG_ENABLED, '1');
        $this->setConfig(TotpMfaService::CONFIG_REQUIRED_ROLES, '');
    }

    /**
     * Persist a Global Configuration token and clear cached settings.
     */
    private function setConfig(string $token, string $payload): void
    {
        Configuration::updateOrCreate(
            ['configuration_token' => $token],
            ['configuration_payload' => $payload]
        );

        Cache::forget('configurations_global');
    }

    /**
     * Generate an ephemeral EC P-256 keypair for pure-PHP WebAuthn assertion signing.
     * Supplies a minimal temporary openssl.cnf fallback on Windows environments where
     * OPENSSL_CONF is unset.
     *
     * @return array{private_key: \OpenSSLAsymmetricKey, public_key_pem: string}
     */
    private function generateEcKeyPair(): array
    {
        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ];

        $privateKey = @openssl_pkey_new($options);

        if ($privateKey === false) {
            $tempConfig = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mows_test_openssl.cnf';
            if (! is_file($tempConfig)) {
                file_put_contents($tempConfig, "[req]\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\n");
            }

            $options['config'] = $tempConfig;
            $privateKey = @openssl_pkey_new($options);
        }

        if ($privateKey === false) {
            $this->markTestSkipped('OpenSSL EC prime256v1 key generation is unavailable in this PHP environment.');
        }

        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);
        $this->assertNotEmpty($details['key'] ?? '');

        return [
            'private_key' => $privateKey,
            'public_key_pem' => (string) $details['key'],
        ];
    }

    /**
     * Build a cryptographically valid WebAuthn assertion payload signed by `$privateKey`
     * for the active `https://mows.test` Relying Party.
     *
     * @return array{
     *     credential_id: string,
     *     client_data_json: string,
     *     authenticator_data: string,
     *     signature: string
     * }
     */
    private function buildSignedWebAuthnAssertion(
        string $credentialId,
        string $challengeBase64Url,
        \OpenSSLAsymmetricKey $privateKey,
        int $signCount = 1,
        string $rpId = 'mows.test',
        string $origin = 'https://mows.test'
    ): array {
        $passkeyService = app(PasskeyService::class);

        $clientDataJson = (string) json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challengeBase64Url,
            'origin' => $origin,
            'crossOrigin' => false,
        ], JSON_UNESCAPED_SLASHES);

        // 32-byte RP ID SHA-256 hash + 1-byte flags (UP = 0x01) + 4-byte big-endian signCount
        $authenticatorData = hash('sha256', $rpId, true)
            .chr(0x01)
            .pack('N', $signCount);

        $signedPayload = $authenticatorData.hash('sha256', $clientDataJson, true);
        $signatureBinary = '';
        $signedOk = openssl_sign($signedPayload, $signatureBinary, $privateKey, OPENSSL_ALGO_SHA256);

        $this->assertTrue($signedOk, 'Failed to sign WebAuthn assertion with OpenSSL.');

        return [
            'credential_id' => $credentialId,
            'client_data_json' => $passkeyService->base64UrlEncode($clientDataJson),
            'authenticator_data' => $passkeyService->base64UrlEncode($authenticatorData),
            'signature' => $passkeyService->base64UrlEncode($signatureBinary),
        ];
    }

    /**
     * Enrol TOTP MFA for a member through the real setup + confirm endpoints and
     * return the secret and 8 single-use backup codes.
     *
     * @return array{secret: string, backup_codes: list<string>, initial_code: string}
     */
    private function enrolTotpForUser(User $user): array
    {
        $setupResponse = $this->actingAs($user)
            ->postJson(route('mfa.totp.setup'))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $secret = (string) $setupResponse->json('data.secret');
        $otpauthUri = (string) $setupResponse->json('data.otpauth_uri');
        $qrSvg = (string) $setupResponse->json('data.qr_svg');

        $this->assertNotEmpty($secret);
        $this->assertStringStartsWith('otpauth://totp/', $otpauthUri);
        $this->assertStringContainsString('<svg', $qrSvg);

        $google2fa = new Google2FA;
        $code = (string) $google2fa->getCurrentOtp($secret);

        $confirmResponse = $this->actingAs($user)
            ->postJson(route('mfa.totp.confirm'), ['code' => $code])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.totp_enabled', true)
            ->assertJsonPath('data.remaining_backup_codes', TotpMfaService::BACKUP_CODE_COUNT);

        /** @var list<string> $backupCodes */
        $backupCodes = $confirmResponse->json('data.backup_codes');
        $this->assertCount(TotpMfaService::BACKUP_CODE_COUNT, $backupCodes);

        return [
            'secret' => $secret,
            'backup_codes' => $backupCodes,
            'initial_code' => $code,
        ];
    }

    // =========================================================================
    // 1. WEBAUTHN PASSKEYS: REGISTRATION OPTIONS, SIGN-IN, CLONE & DELETE GUARDS
    // =========================================================================

    #[Test]
    public function authenticated_member_can_request_passkey_registration_options_and_missing_challenge_fails_cleanly(): void
    {
        $member = User::factory()->member()->create();

        $optionsResponse = $this->actingAs($member)
            ->postJson(route('passkeys.register.options'))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertNotEmpty($optionsResponse->json('data.publicKey.challenge'));
        $this->assertSame('mows.test', $optionsResponse->json('data.publicKey.rp.id'));

        // Missing required fields trigger PasskeyRegisterRequest 422 validation
        $this->actingAs($member)
            ->postJson(route('passkeys.register.verify'), [])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['passkey_label', 'client_data_json', 'attestation_object']);

        // Submitting without an active session challenge fails cleanly with 422
        $this->actingAs($member)
            ->withSession([])
            ->postJson(route('passkeys.register.verify'), [
                'passkey_label' => 'Expired Device',
                'client_data_json' => 'e30',
                'attestation_object' => 'o2NmbXRkbm9uZQ',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    #[Test]
    public function guest_can_authenticate_with_valid_webauthn_passkey_and_clone_replay_is_rejected(): void
    {
        $member = User::factory()->member()->create();
        $keyPair = $this->generateEcKeyPair();
        $credentialId = app(PasskeyService::class)->base64UrlEncode(random_bytes(32));

        $passkey = $member->passkeys()->create([
            'passkey_label' => 'Desktop Windows Hello',
            'credential_id' => $credentialId,
            'credential_id_hash' => UserPasskey::hashCredentialId($credentialId),
            'public_key_pem' => $keyPair['public_key_pem'],
            'sign_count' => 1,
            'transports_json' => ['internal'],
        ]);

        // 1. Request WebAuthn login challenge scoped to email
        $optionsResponse = $this->postJson(route('login.passkey.options'), [
            'email' => $member->email,
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $challenge = (string) $optionsResponse->json('data.publicKey.challenge');
        $this->assertNotEmpty($challenge);

        // 2. Submit a validly signed assertion with incremented sign_count (2 > 1)
        $assertion = $this->buildSignedWebAuthnAssertion(
            credentialId: $credentialId,
            challengeBase64Url: $challenge,
            privateKey: $keyPair['private_key'],
            signCount: 2
        );

        $verifyResponse = $this->postJson(route('login.passkey.verify'), $assertion)
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertNotEmpty($verifyResponse->json('redirect'));
        $this->assertAuthenticatedAs($member);

        $passkey->refresh();
        $this->assertSame(2, (int) $passkey->sign_count);
        $this->assertNotNull($passkey->last_used_at);

        // 3. Log out and verify a cloned authenticator presenting a stale sign_count (<= 2) is rejected
        auth()->logout();
        $this->app['auth']->forgetGuards();
        Cache::flush();

        $secondOptions = $this->postJson(route('login.passkey.options'), [
            'email' => $member->email,
        ])->assertOk();

        $staleAssertion = $this->buildSignedWebAuthnAssertion(
            credentialId: $credentialId,
            challengeBase64Url: (string) $secondOptions->json('data.publicKey.challenge'),
            privateKey: $keyPair['private_key'],
            signCount: 2
        );

        $this->postJson(route('login.passkey.verify'), $staleAssertion)
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertGuest();
    }

    #[Test]
    public function passkey_deletion_enforces_ownership_and_prevents_lockout_without_local_password(): void
    {
        $owner = User::factory()->member()->create();
        $otherMember = User::factory()->member()->create();
        $keyPair = $this->generateEcKeyPair();
        $credentialId = app(PasskeyService::class)->base64UrlEncode(random_bytes(32));

        $passkey = $owner->passkeys()->create([
            'passkey_label' => 'YubiKey 5C',
            'credential_id' => $credentialId,
            'credential_id_hash' => UserPasskey::hashCredentialId($credentialId),
            'public_key_pem' => $keyPair['public_key_pem'],
            'sign_count' => 0,
        ]);

        // Another user cannot delete someone else's passkey
        $this->actingAs($otherMember)
            ->deleteJson(route('passkeys.destroy', $passkey))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        // Lockout guard: deleting the last passkey is blocked if the user has no local password
        DB::table('users')->where('id', $owner->id)->update(['password' => '']);
        $owner->refresh();

        $this->actingAs($owner)
            ->deleteJson(route('passkeys.destroy', $passkey))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('user_passkeys', ['id' => $passkey->id]);

        // Restore local password; owner can now delete the passkey cleanly and an audit log is recorded
        DB::table('users')->where('id', $owner->id)->update(['password' => Hash::make('Password123!')]);
        $owner->refresh();

        $this->actingAs($owner)
            ->deleteJson(route('passkeys.destroy', $passkey))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.deleted_id', $passkey->id);

        $this->assertDatabaseMissing('user_passkeys', ['id' => $passkey->id]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $owner->id,
            'action' => 'security.passkey_deleted',
        ]);
    }

    // =========================================================================
    // 2. TOTP ENROLMENT, REPLAY PROTECTION & SINGLE-USE BACKUP CODES
    // =========================================================================

    #[Test]
    public function member_can_enrol_totp_mfa_and_same_timestep_code_replay_is_rejected(): void
    {
        $member = User::factory()->member()->create([
            'password' => Hash::make('Password123!'),
        ]);

        // Invalid code during confirmation fails cleanly
        $this->actingAs($member)->postJson(route('mfa.totp.setup'))->assertOk();
        $this->actingAs($member)
            ->postJson(route('mfa.totp.confirm'), ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Complete valid enrolment
        $enrolled = $this->enrolTotpForUser($member);
        $member->refresh();

        $this->assertTrue($member->hasTotpEnabled());
        $this->assertSame(TotpMfaService::BACKUP_CODE_COUNT, $member->remainingTotpBackupCodesCount());
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $member->id,
            'action' => 'security.totp_enabled',
        ]);

        // Replay protection: reusing the exact same 6-digit code in the same 30s window must fail
        $replayResult = app(TotpMfaService::class)->verifyCodeOrBackup($member, $enrolled['initial_code'], '127.0.0.1');
        $this->assertFalse($replayResult['verified']);
        $this->assertNull($replayResult['method']);
    }

    #[Test]
    public function password_login_pauses_for_totp_challenge_and_accepts_single_use_backup_code_once(): void
    {
        $member = User::factory()->member()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $enrolled = $this->enrolTotpForUser($member);
        $firstBackupCode = $enrolled['backup_codes'][0];

        // Log out so we can run a full guest login flow
        auth()->logout();
        $this->app['auth']->forgetGuards();
        Cache::flush();

        // Step 1: Valid email + password pauses authentication and signals mfa_required
        $this->postJson('/login', [
            'email' => $member->email,
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.mfa_method', 'totp')
            ->assertJsonPath('redirect', null);

        $this->assertGuest();

        // Step 2: Replaying the enrolment TOTP code in the same timestep is rejected
        $this->postJson(route('login.mfa.verify'), [
            'code' => $enrolled['initial_code'],
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertGuest();

        // Step 3: Valid single-use backup code completes login and decrements remaining count
        $this->postJson(route('login.mfa.verify'), [
            'code' => $firstBackupCode,
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mfa_method', 'backup_code')
            ->assertJsonPath('data.remaining_backup_codes', TotpMfaService::BACKUP_CODE_COUNT - 1);

        $this->assertAuthenticatedAs($member);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $member->id,
            'action' => 'security.totp_backup_code_used',
        ]);

        // Step 4: Reusing the already-consumed backup code fails on a subsequent login
        auth()->logout();
        $this->app['auth']->forgetGuards();
        Cache::flush();

        $this->postJson('/login', [
            'email' => $member->email,
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonPath('data.mfa_required', true);

        $this->postJson(route('login.mfa.verify'), [
            'code' => $firstBackupCode,
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertGuest();

        // Step 5: Once the previous timestep ages out, a fresh 6-digit TOTP code succeeds
        // Shift last_totp_timestep back by 2 windows so the test stays deterministic and instant
        $member->recordTotpTimestep((int) floor(time() / 30) - 2);
        $freshOtp = (string) (new Google2FA)->getCurrentOtp($enrolled['secret']);

        $this->postJson(route('login.mfa.verify'), [
            'code' => $freshOtp,
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.mfa_method', 'totp');

        $this->assertAuthenticatedAs($member);
    }

    #[Test]
    public function backup_code_regeneration_and_totp_disable_require_valid_current_password(): void
    {
        $member = User::factory()->member()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $enrolled = $this->enrolTotpForUser($member);
        $oldBackupCode = $enrolled['backup_codes'][0];

        // Wrong password rejected for backup code regeneration
        $this->actingAs($member)
            ->postJson(route('mfa.totp.backup_codes'), ['current_password' => 'WrongPass!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Valid password regenerates 8 fresh backup codes and invalidates prior codes
        $regenResponse = $this->actingAs($member)
            ->postJson(route('mfa.totp.backup_codes'), ['current_password' => 'Password123!'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.remaining_backup_codes', TotpMfaService::BACKUP_CODE_COUNT);

        $newBackupCodes = $regenResponse->json('data.backup_codes');
        $this->assertCount(TotpMfaService::BACKUP_CODE_COUNT, $newBackupCodes);

        $member->refresh();
        $oldCodeAttempt = app(TotpMfaService::class)->verifyCodeOrBackup($member, $oldBackupCode);
        $this->assertFalse($oldCodeAttempt['verified']);

        // Wrong password rejected for disabling TOTP
        $this->actingAs($member)
            ->deleteJson(route('mfa.totp.destroy'), ['current_password' => 'WrongPass!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // Valid password disables TOTP and wipes secrets + backup codes
        $this->actingAs($member)
            ->deleteJson(route('mfa.totp.destroy'), ['current_password' => 'Password123!'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.totp_enabled', false)
            ->assertJsonPath('data.remaining_backup_codes', 0);

        $member->refresh();
        $this->assertFalse($member->hasTotpEnabled());
        $this->assertSame(0, $member->remainingTotpBackupCodesCount());
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $member->id,
            'action' => 'security.totp_disabled',
        ]);
    }

    // =========================================================================
    // 3. PER-ROLE MFA ENFORCEMENT (EnsureMfaEnrolled) & BREAK-GLASS BYPASS
    // =========================================================================

    #[Test]
    public function ensure_mfa_enrolled_blocks_unenrolled_required_roles_until_passkey_or_totp_is_added(): void
    {
        $this->setConfig(TotpMfaService::CONFIG_REQUIRED_ROLES, 'webmaster');

        $webmaster = User::factory()->webmaster()->create();

        // Standard web navigation redirects to /dashboard
        $this->actingAs($webmaster)
            ->get('/admin/command-centre')
            ->assertRedirect(route('dashboard', absolute: false));

        // AJAX requests receive 403 with canonical 4-key contract
        $this->actingAs($webmaster)
            ->getJson('/admin/command-centre')
            ->assertForbidden()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.mfa_enrolment_required', true)
            ->assertJsonPath('redirect', route('dashboard', absolute: false));

        // Allowlisted dashboard & enrolment endpoints remain reachable without redirect loops
        $this->actingAs($webmaster)->get('/dashboard')->assertOk();
        $this->actingAs($webmaster)->postJson(route('mfa.totp.setup'))->assertOk();

        // Enrolling a WebAuthn passkey satisfies mandatory MFA immediately
        $keyPair = $this->generateEcKeyPair();
        $credentialId = app(PasskeyService::class)->base64UrlEncode(random_bytes(32));
        $webmaster->passkeys()->create([
            'passkey_label' => 'Staff Security Key',
            'credential_id' => $credentialId,
            'credential_id_hash' => UserPasskey::hashCredentialId($credentialId),
            'public_key_pem' => $keyPair['public_key_pem'],
            'sign_count' => 0,
        ]);

        $webmaster->refresh();
        $this->actingAs($webmaster)
            ->get('/admin/command-centre')
            ->assertOk();
    }

    #[Test]
    public function ensure_mfa_enrolled_skips_enforcement_during_active_break_glass_emergency_session(): void
    {
        $this->setConfig(TotpMfaService::CONFIG_REQUIRED_ROLES, 'webmaster');
        $webmaster = User::factory()->webmaster()->create();

        $mockEmergency = Mockery::mock(EmergencyAccessService::class)->makePartial();
        $mockEmergency->shouldReceive('hasActiveSession')
            ->andReturn(true);
        $this->app->instance(EmergencyAccessService::class, $mockEmergency);

        $this->actingAs($webmaster)
            ->get('/admin/command-centre')
            ->assertOk();
    }

    #[Test]
    public function global_configurations_validates_spatie_role_names_for_mfa_required_roles(): void
    {
        $webmaster = User::factory()->webmaster()->create();

        // Unknown role name returns 422
        $this->actingAs($webmaster)
            ->postJson('/admin/configurations/update', [
                'configuration_token' => TotpMfaService::CONFIG_REQUIRED_ROLES,
                'configuration_payload' => 'webmaster, nonexistent_role_xyz',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Valid Spatie role saves cleanly
        $this->actingAs($webmaster)
            ->postJson('/admin/configurations/update', [
                'configuration_token' => TotpMfaService::CONFIG_REQUIRED_ROLES,
                'configuration_payload' => 'webmaster',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(
            'webmaster',
            Configuration::where('configuration_token', TotpMfaService::CONFIG_REQUIRED_ROLES)->value('configuration_payload')
        );
    }

    // =========================================================================
    // 4. GDPR ACCOUNT ERASURE SCRUBBING
    // =========================================================================

    #[Test]
    public function gdpr_account_erasure_scrubs_user_passkeys_and_totp_attributes_atomically(): void
    {
        $member = User::factory()->member()->create();
        $memberId = (int) $member->id;

        $this->enrolTotpForUser($member);

        $keyPair = $this->generateEcKeyPair();
        $credentialId = app(PasskeyService::class)->base64UrlEncode(random_bytes(32));
        $member->passkeys()->create([
            'passkey_label' => 'Erasure Test Passkey',
            'credential_id' => $credentialId,
            'credential_id_hash' => UserPasskey::hashCredentialId($credentialId),
            'public_key_pem' => $keyPair['public_key_pem'],
            'sign_count' => 0,
        ]);

        $this->assertDatabaseHas('user_passkeys', ['user_id' => $memberId]);
        $this->assertDatabaseHas('user_attributes', [
            'user_id' => $memberId,
            'attribute_key' => 'totp_secret_encrypted',
        ]);

        $result = app(AccountErasureService::class)->eraseAccount($member, '127.0.0.1');

        $this->assertSame($memberId, $result['erased_user_id']);
        $this->assertDatabaseMissing('users', ['id' => $memberId]);
        $this->assertDatabaseMissing('user_passkeys', ['user_id' => $memberId]);
        $this->assertDatabaseMissing('user_attributes', ['user_id' => $memberId]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => null,
            'action' => 'user.gdpr_erased',
        ]);
    }

    // =========================================================================
    // 5. DEMO MODE SECURITY LOCKOUT
    // =========================================================================

    #[Test]
    public function demo_mode_unconditionally_disables_passkeys_totp_challenges_and_role_enforcement(): void
    {
        $member = User::factory()->member()->create([
            'password' => Hash::make('Password123!'),
        ]);
        $webmaster = User::factory()->webmaster()->create();

        // Enrol TOTP and set mandatory role while Demo Mode is off
        $this->enrolTotpForUser($member);
        $this->setConfig(TotpMfaService::CONFIG_REQUIRED_ROLES, 'webmaster');

        // Enable Demo Mode
        config(['app.demo_mode' => true]);

        $this->assertFalse(app(PasskeyService::class)->isEnabled());
        $this->assertFalse(app(TotpMfaService::class)->isEnabled());
        $this->assertSame([], app(TotpMfaService::class)->requiredRoles());

        // Passkey & TOTP endpoints reject requests in Demo Mode
        $this->actingAs($member)
            ->postJson(route('passkeys.register.options'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($member)
            ->postJson(route('mfa.totp.setup'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Unenrolled webmaster is NOT blocked by EnsureMfaEnrolled in Demo Mode
        $this->actingAs($webmaster)
            ->get('/admin/command-centre')
            ->assertOk();

        // Guest passkey login options blocked, and TOTP login challenge is bypassed in Demo Mode
        auth()->logout();
        $this->app['auth']->forgetGuards();
        Cache::flush();

        $this->postJson(route('login.passkey.options'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->postJson('/login', [
            'email' => $member->email,
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertAuthenticatedAs($member);
    }
}
