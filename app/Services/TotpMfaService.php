<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Throwable;

/**
 * Pure-PHP RFC 6238 TOTP Multi-Factor Authentication service backed by
 * `pragmarx/google2fa`, inline SVG QR rendering via `chillerlan/php-qrcode`,
 * timestep replay protection, hashed single-use backup codes, and per-role
 * enforcement policy checks.
 */
class TotpMfaService
{
    public const CONFIG_ENABLED = 'totp_mfa_enabled';

    public const CONFIG_REQUIRED_ROLES = 'mfa_required_roles';

    public const BACKUP_CODE_COUNT = 8;

    private const SESSION_LOGIN_CHALLENGE_KEY = 'mows_mfa_login_challenge';

    private const LOGIN_CHALLENGE_TTL_SECONDS = 300;

    protected Google2FA $google2fa;

    public function __construct(
        protected ConfigurationService $configurations,
        protected AuditLogService $auditLogService
    ) {
        $this->google2fa = new Google2FA;
    }

    /**
     * Determine whether TOTP MFA is currently enabled on this site.
     * Unconditionally disabled whenever `config('app.demo_mode')` is true.
     */
    public function isEnabled(): bool
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return $this->configurations->isEnabled(self::CONFIG_ENABLED, true);
    }

    /**
     * Guard TOTP MFA endpoints when disabled or running in Demo Mode.
     */
    public function assertEnabled(): void
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException(
                lexicon('msg_Security_TotpDisabled', 'Authenticator app (TOTP) MFA is currently disabled on this site.')
            );
        }
    }

    /**
     * Return the list of Spatie role names required to enrol MFA (TOTP or Passkey).
     *
     * @return list<string>
     */
    public function requiredRoles(): array
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            return [];
        }

        $raw = trim((string) $this->configurations->get(self::CONFIG_REQUIRED_ROLES, ''));
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map(
            static fn (string $role): string => strtolower(trim($role)),
            $parts
        ))));
    }

    /**
     * Determine whether `$user` holds a role subject to mandatory MFA enrolment
     * and has not yet enrolled either TOTP MFA or a WebAuthn passkey.
     */
    public function userRequiresMfaEnrolment(User $user): bool
    {
        if (filter_var(config('app.demo_mode', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $requiredRoles = $this->requiredRoles();
        if ($requiredRoles === []) {
            return false;
        }

        $userRoles = $user->roles
            ->pluck('name')
            ->map(static fn (mixed $name): string => strtolower(trim((string) $name)))
            ->all();

        $matchesRequiredRole = array_intersect($requiredRoles, $userRoles) !== [];

        if (! $matchesRequiredRole) {
            return false;
        }

        return ! $user->hasAnyMfaConfigured();
    }

    /**
     * Begin TOTP enrolment by generating a new encrypted pending secret, `otpauth://` URI,
     * and inline SVG QR code for the member's authenticator app.
     *
     * @return array{secret: string, otpauth_uri: string, qr_svg: string}
     */
    public function beginEnrolment(User $user): array
    {
        $this->assertEnabled();

        $secret = $this->google2fa->generateSecretKey(32);
        $user->setPendingTotpSecret(Crypt::encryptString($secret));

        $issuer = trim((string) $this->configurations->get('site_title', config('app.name', 'MOWS Engine')));
        if ($issuer === '') {
            $issuer = 'MOWS Engine';
        }

        $otpauthUri = $this->google2fa->getQrCodeUrl($issuer, (string) $user->email, $secret);
        $qrSvg = $this->renderQrSvg($otpauthUri);

        return [
            'secret' => $secret,
            'otpauth_uri' => $otpauthUri,
            'qr_svg' => $qrSvg,
        ];
    }

    /**
     * Confirm TOTP enrolment using a 6-digit authenticator code, activate TOTP MFA,
     * and return 8 one-time plain-text backup codes (stored hashed).
     *
     * @return list<string>
     */
    public function confirmEnrolment(User $user, string $code, ?string $ipAddress = null): array
    {
        $this->assertEnabled();

        $pendingEncrypted = $user->pendingTotpSecretEncrypted();
        if ($pendingEncrypted === null) {
            throw new RuntimeException(
                lexicon('msg_Security_TotpNoPendingSetup', 'No authenticator setup is in progress. Please start setup again.')
            );
        }

        $secret = $this->decryptSecret($pendingEncrypted);
        $cleanCode = $this->normaliseTotpCode($code);

        // CHANGED: pass 0 (not null) so google2fa returns the integer 30s timestep instead of bool(true)
        $acceptedTimestep = $this->google2fa->verifyKeyNewer($secret, $cleanCode, 0, 1);
        if ($acceptedTimestep === false) {
            throw new RuntimeException(
                lexicon('msg_Security_TotpInvalidCode', 'The verification code is invalid or has expired. Please try again.')
            );
        }

        [$plainCodes, $hashedCodes] = $this->generateBackupCodeSet();

        $user->enableTotpMfa(
            encryptedSecret: Crypt::encryptString($secret),
            hashedBackupCodes: $hashedCodes,
            // CHANGED: fall back to the current 30s timestep rather than null
            initialTimestep: is_int($acceptedTimestep) ? $acceptedTimestep : (int) floor(time() / 30)
        );

        $this->auditLogService->record(
            $user,
            'security.totp_enabled',
            null,
            'Enabled TOTP multi-factor authentication and generated backup codes.',
            $ipAddress
        );

        return $plainCodes;
    }

    /**
     * Verify a 6-digit TOTP code (with timestep replay protection) or a single-use backup code.
     *
     * @return array{verified: bool, method: 'totp'|'backup_code'|null, remaining_backup_codes: int}
     */
    public function verifyCodeOrBackup(User $user, string $rawCode, ?string $ipAddress = null): array
    {
        if (! $user->hasTotpEnabled()) {
            return [
                'verified' => false,
                'method' => null,
                'remaining_backup_codes' => 0,
            ];
        }

        $encryptedSecret = $user->totpSecretEncrypted();
        if ($encryptedSecret === null) {
            return [
                'verified' => false,
                'method' => null,
                'remaining_backup_codes' => $user->remainingTotpBackupCodesCount(),
            ];
        }

        $cleanDigits = $this->normaliseTotpCode($rawCode);

        // 1. Try 6-digit TOTP code with strict newer-timestep replay protection
        if (strlen($cleanDigits) === 6 && ctype_digit($cleanDigits)) {
            $secret = $this->decryptSecret($encryptedSecret);
            // CHANGED: default null to 0 so google2fa always returns an integer 30s timestep
            $lastTimestep = $user->lastTotpTimestep() ?? 0;
            $acceptedTimestep = $this->google2fa->verifyKeyNewer($secret, $cleanDigits, $lastTimestep, 1);

            // CHANGED: require an integer timestep strictly newer than the last accepted one
            if (is_int($acceptedTimestep) && $acceptedTimestep > $lastTimestep) {
                $user->recordTotpTimestep($acceptedTimestep);

                return [
                    'verified' => true,
                    'method' => 'totp',
                    'remaining_backup_codes' => $user->remainingTotpBackupCodesCount(),
                ];
            }
        }
        // 2. Fall back to single-use hashed backup codes (delete hash immediately on match)
        $normalisedBackup = $this->normaliseBackupCode($rawCode);
        if ($normalisedBackup !== '') {
            $hashes = $user->totpBackupCodeHashes();

            foreach ($hashes as $index => $hash) {
                if (Hash::check($normalisedBackup, $hash)) {
                    unset($hashes[$index]);
                    $remainingHashes = array_values($hashes);
                    $user->updateTotpBackupCodes($remainingHashes);

                    $this->auditLogService->record(
                        $user,
                        'security.totp_backup_code_used',
                        null,
                        'Consumed a single-use TOTP backup code ('.count($remainingHashes).' remaining).',
                        $ipAddress
                    );

                    return [
                        'verified' => true,
                        'method' => 'backup_code',
                        'remaining_backup_codes' => count($remainingHashes),
                    ];
                }
            }
        }

        return [
            'verified' => false,
            'method' => null,
            'remaining_backup_codes' => $user->remainingTotpBackupCodesCount(),
        ];
    }

    /**
     * Regenerate a fresh set of 8 single-use backup codes (replacing all previous codes).
     *
     * @return list<string>
     */
    public function regenerateBackupCodes(User $user, ?string $ipAddress = null): array
    {
        $this->assertEnabled();

        if (! $user->hasTotpEnabled()) {
            throw new RuntimeException(
                lexicon('msg_Security_TotpNotEnabled', 'Enable authenticator app MFA before regenerating backup codes.')
            );
        }

        [$plainCodes, $hashedCodes] = $this->generateBackupCodeSet();
        $user->updateTotpBackupCodes($hashedCodes);

        $this->auditLogService->record(
            $user,
            'security.totp_backup_codes_regenerated',
            null,
            'Regenerated 8 single-use TOTP backup codes.',
            $ipAddress
        );

        return $plainCodes;
    }

    /**
     * Disable TOTP MFA and wipe all stored secrets and backup codes.
     */
    public function disable(User $user, ?string $ipAddress = null): void
    {
        $user->disableTotpMfa();

        $this->auditLogService->record(
            $user,
            'security.totp_disabled',
            null,
            'Disabled TOTP multi-factor authentication.',
            $ipAddress
        );
    }

    /**
     * Stage a 5-minute pending TOTP challenge in the session after valid password login.
     */
    public function beginLoginChallenge(Request $request, User $user, bool $remember = false): void
    {
        $request->session()->put(self::SESSION_LOGIN_CHALLENGE_KEY, [
            'user_id' => (int) $user->id,
            'remember' => $remember,
            'expires_at' => now()->addSeconds(self::LOGIN_CHALLENGE_TTL_SECONDS)->timestamp,
        ]);
    }

    /**
     * Retrieve the pending login MFA challenge payload if still valid, or null.
     *
     * @return array{user: User, remember: bool}|null
     */
    public function resolvePendingLoginChallenge(Request $request): ?array
    {
        $state = $request->session()->get(self::SESSION_LOGIN_CHALLENGE_KEY);

        if (
            ! is_array($state)
            || (int) ($state['user_id'] ?? 0) <= 0
            || (int) ($state['expires_at'] ?? 0) < now()->timestamp
        ) {
            $request->session()->forget(self::SESSION_LOGIN_CHALLENGE_KEY);

            return null;
        }

        $user = User::find((int) $state['user_id']);
        if (! $user instanceof User) {
            $request->session()->forget(self::SESSION_LOGIN_CHALLENGE_KEY);

            return null;
        }

        return [
            'user' => $user,
            'remember' => (bool) ($state['remember'] ?? false),
        ];
    }

    /**
     * Clear any pending TOTP login challenge from the session.
     */
    public function clearLoginChallenge(Request $request): void
    {
        $request->session()->forget(self::SESSION_LOGIN_CHALLENGE_KEY);
    }

    /**
     * Render an inline SVG QR code for the given `otpauth://` URI via `chillerlan/php-qrcode`.
     */
    protected function renderQrSvg(string $otpauthUri): string
    {
        try {
            $options = new QROptions;

            if (property_exists($options, 'outputInterface') && class_exists(QRMarkupSVG::class)) {
                $options->outputInterface = QRMarkupSVG::class;
            } elseif (property_exists($options, 'outputType')) {
                $options->outputType = 'svg';
            }

            if (property_exists($options, 'outputBase64')) {
                $options->outputBase64 = false;
            } elseif (property_exists($options, 'imageBase64')) {
                $options->imageBase64 = false;
            }

            if (property_exists($options, 'addQuietzone')) {
                $options->addQuietzone = true;
            }

            if (property_exists($options, 'drawLightModules')) {
                $options->drawLightModules = false;
            }

            $rendered = (string) (new QRCode($options))->render($otpauthUri);

            // If the installed version still emits a base64 SVG data URI, decode it to raw inline <svg>
            if (str_starts_with($rendered, 'data:image/svg+xml;base64,')) {
                $decoded = base64_decode(substr($rendered, strlen('data:image/svg+xml;base64,')), true);
                if (is_string($decoded) && $decoded !== '') {
                    return $decoded;
                }
            }

            return $rendered;
        } catch (Throwable $e) {
            Log::warning('TOTP QR SVG rendering failed.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * Generate 8 human-readable backup codes (`XXXX-XXXX`) paired with their `Hash::make()` hashes.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    protected function generateBackupCodeSet(): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;
        $plainCodes = [];
        $hashedCodes = [];

        for ($i = 0; $i < self::BACKUP_CODE_COUNT; $i++) {
            $raw = '';
            for ($c = 0; $c < 8; $c++) {
                $raw .= $alphabet[random_int(0, $maxIndex)];
            }

            $formatted = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
            $plainCodes[] = $formatted;
            $hashedCodes[] = Hash::make($raw);
        }

        return [$plainCodes, $hashedCodes];
    }

    /**
     * Decrypt a stored TOTP secret safely.
     */
    protected function decryptSecret(string $encryptedSecret): string
    {
        try {
            return Crypt::decryptString($encryptedSecret);
        } catch (Throwable) {
            throw new RuntimeException(
                lexicon('msg_Security_TotpSecretCorrupt', 'Stored authenticator secret could not be decrypted.')
            );
        }
    }

    /**
     * Strip spaces and hyphens from a 6-digit TOTP input.
     */
    protected function normaliseTotpCode(string $code): string
    {
        return (string) preg_replace('/[\s\-]+/', '', trim($code));
    }

    /**
     * Normalise a backup code to uppercase alphanumeric characters without hyphens or spaces.
     */
    protected function normaliseBackupCode(string $code): string
    {
        $clean = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', trim($code)));

        return strlen($clean) === 8 ? $clean : '';
    }
}
