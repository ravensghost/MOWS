<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserPasskey;
use Illuminate\Http\Request;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use RuntimeException;
use Throwable;

/**
 * Pure-PHP WebAuthn passkey service backed by `lbuchs/webauthn` and the
 * normalised `user_passkeys` table (zero external SaaS or npm dependencies).
 */
class PasskeyService
{
    public const CONFIG_ENABLED = 'passkeys_enabled';

    private const SESSION_REGISTER_KEY = 'mows_webauthn_register_challenge';

    private const SESSION_LOGIN_KEY = 'mows_webauthn_login_challenge';

    private const CHALLENGE_TTL_SECONDS = 300;

    public function __construct(
        protected ConfigurationService $configurations,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Determine whether WebAuthn passkeys are currently enabled on this site.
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
     * Guard passkey endpoints when disabled or running in Demo Mode.
     */
    public function assertEnabled(): void
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeysDisabled', 'WebAuthn passkeys are currently disabled on this site.')
            );
        }
    }

    /**
     * Generate WebAuthn `navigator.credentials.create()` options for an authenticated member
     * and store the one-time challenge in the session.
     *
     * @return array<string, mixed>
     */
    public function beginRegistration(User $user, Request $request): array
    {
        $this->assertEnabled();

        $webAuthn = $this->makeWebAuthn($request);

        $excludeCredentialIds = $user->passkeys()
            ->pluck('credential_id')
            ->map(fn (string $id): string => $this->base64UrlDecode($id))
            ->filter(static fn (string $bin): bool => $bin !== '')
            ->values()
            ->all();

        $createArgs = $webAuthn->getCreateArgs(
            userId: (string) $user->id,
            userName: (string) $user->email,
            userDisplayName: (string) $user->name,
            timeout: 60,
            requireResidentKey: false,
            requireUserVerification: 'preferred',
            crossPlatformAttachment: null,
            excludeCredentialIds: $excludeCredentialIds
        );

        $challenge = $webAuthn->getChallenge()->getBinaryString();

        $request->session()->put(self::SESSION_REGISTER_KEY, [
            'challenge' => base64_encode($challenge),
            'user_id' => (int) $user->id,
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS)->timestamp,
        ]);

        return $this->normaliseWebAuthnArgs($createArgs);
    }

    /**
     * Verify a browser WebAuthn attestation response and persist the new `UserPasskey`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function completeRegistration(User $user, Request $request, array $payload): UserPasskey
    {
        $this->assertEnabled();

        $sessionState = $request->session()->pull(self::SESSION_REGISTER_KEY);

        if (
            ! is_array($sessionState)
            || (int) ($sessionState['user_id'] ?? 0) !== (int) $user->id
            || (int) ($sessionState['expires_at'] ?? 0) < now()->timestamp
            || empty($sessionState['challenge'])
        ) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyChallengeExpired', 'Your passkey registration challenge has expired. Please try again.')
            );
        }

        $challengeBinary = base64_decode((string) $sessionState['challenge'], true);
        if ($challengeBinary === false || $challengeBinary === '') {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyChallengeInvalid', 'Invalid passkey registration challenge.')
            );
        }

        $clientDataJSON = $this->base64UrlDecode((string) ($payload['client_data_json'] ?? ''));
        $attestationObject = $this->base64UrlDecode((string) ($payload['attestation_object'] ?? ''));

        if ($clientDataJSON === '' || $attestationObject === '') {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyPayloadInvalid', 'The browser returned an incomplete passkey payload.')
            );
        }

        $webAuthn = $this->makeWebAuthn($request);

        try {
            $data = $webAuthn->processCreate(
                clientDataJSON: $clientDataJSON,
                attestationObject: $attestationObject,
                challenge: $challengeBinary,
                requireUserVerification: false,
                requireUserPresent: true,
                failIfRootMismatch: false
            );
        } catch (Throwable $e) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyVerifyFailed', 'Passkey verification failed: ').$e->getMessage()
            );
        }

        $credentialIdBinary = (string) ($data->credentialId ?? '');
        $publicKeyPem = trim((string) ($data->credentialPublicKey ?? ''));

        if ($credentialIdBinary === '' || $publicKeyPem === '') {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyVerifyFailed', 'Passkey verification did not return a valid public key.')
            );
        }

        $encodedCredentialId = $this->base64UrlEncode($credentialIdBinary);
        $credentialHash = UserPasskey::hashCredentialId($encodedCredentialId);

        if (UserPasskey::where('credential_id_hash', $credentialHash)->exists()) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyAlreadyRegistered', 'This passkey is already registered on an account.')
            );
        }

        $label = trim(strip_tags((string) ($payload['passkey_label'] ?? '')));
        if ($label === '') {
            $label = lexicon('label_Security_DefaultPasskeyName', 'Passkey');
        }

        $transports = is_array($payload['transports'] ?? null)
            ? array_values(array_filter(array_map(
                static fn (mixed $t): string => strtolower(trim((string) $t)),
                $payload['transports']
            )))
            : [];

        $aaguid = null;
        if (isset($data->AAGUID) && is_string($data->AAGUID) && $data->AAGUID !== '') {
            $aaguid = strlen($data->AAGUID) === 16 ? bin2hex($data->AAGUID) : substr($data->AAGUID, 0, 64);
        }

        /** @var UserPasskey $passkey */
        $passkey = $user->passkeys()->create([
            'passkey_label' => mb_substr($label, 0, 100),
            'credential_id' => $encodedCredentialId,
            'credential_id_hash' => $credentialHash,
            'public_key_pem' => $publicKeyPem,
            'sign_count' => max(0, (int) ($data->signatureCounter ?? 0)),
            'transports_json' => $transports,
            'aaguid' => $aaguid,
            'last_used_at' => null,
        ]);

        $this->auditLogService->record(
            $user,
            'security.passkey_registered',
            $passkey,
            "Registered WebAuthn passkey '{$passkey->passkey_label}'.",
            $request->ip()
        );

        return $passkey;
    }

    /**
     * Generate WebAuthn `navigator.credentials.get()` options for passwordless sign-in
     * and store the one-time challenge in the session.
     *
     * @return array<string, mixed>
     */
    public function beginLogin(Request $request, ?string $email = null): array
    {
        $this->assertEnabled();

        $webAuthn = $this->makeWebAuthn($request);
        $credentialIds = [];
        $cleanEmail = strtolower(trim((string) $email));

        if ($cleanEmail !== '') {
            $user = User::whereRaw('LOWER(email) = ?', [$cleanEmail])->first();
            if ($user instanceof User) {
                $credentialIds = $user->passkeys()
                    ->pluck('credential_id')
                    ->map(fn (string $id): string => $this->base64UrlDecode($id))
                    ->filter(static fn (string $bin): bool => $bin !== '')
                    ->values()
                    ->all();
            }
        }

        $getArgs = $webAuthn->getGetArgs(
            credentialIds: $credentialIds,
            timeout: 60,
            allowUsb: true,
            allowNfc: true,
            allowBle: true,
            allowHybrid: true,
            allowInternal: true,
            requireUserVerification: 'preferred'
        );

        $challenge = $webAuthn->getChallenge()->getBinaryString();

        $request->session()->put(self::SESSION_LOGIN_KEY, [
            'challenge' => base64_encode($challenge),
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS)->timestamp,
        ]);

        return $this->normaliseWebAuthnArgs($getArgs);
    }

    /**
     * Verify a browser WebAuthn assertion response, update `sign_count` and `last_used_at`,
     * and return the authenticated `User`.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyLogin(Request $request, array $payload): User
    {
        $this->assertEnabled();

        $sessionState = $request->session()->pull(self::SESSION_LOGIN_KEY);

        if (
            ! is_array($sessionState)
            || (int) ($sessionState['expires_at'] ?? 0) < now()->timestamp
            || empty($sessionState['challenge'])
        ) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyChallengeExpired', 'Your passkey sign-in challenge has expired. Please try again.')
            );
        }

        $challengeBinary = base64_decode((string) $sessionState['challenge'], true);
        if ($challengeBinary === false || $challengeBinary === '') {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyChallengeInvalid', 'Invalid passkey sign-in challenge.')
            );
        }

        $credentialId = trim((string) ($payload['credential_id'] ?? ''));
        $clientDataJSON = $this->base64UrlDecode((string) ($payload['client_data_json'] ?? ''));
        $authenticatorData = $this->base64UrlDecode((string) ($payload['authenticator_data'] ?? ''));
        $signature = $this->base64UrlDecode((string) ($payload['signature'] ?? ''));

        if ($credentialId === '' || $clientDataJSON === '' || $authenticatorData === '' || $signature === '') {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyPayloadInvalid', 'The browser returned an incomplete passkey assertion.')
            );
        }

        $passkey = UserPasskey::with('user')
            ->where('credential_id_hash', UserPasskey::hashCredentialId($credentialId))
            ->first();

        if (! $passkey instanceof UserPasskey || ! $passkey->user instanceof User) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyNotRecognised', 'That passkey is not recognised on this site.')
            );
        }

        $webAuthn = $this->makeWebAuthn($request);
        $previousCount = (int) $passkey->sign_count;

        try {
            $webAuthn->processGet(
                clientDataJSON: $clientDataJSON,
                authenticatorData: $authenticatorData,
                signature: $signature,
                credentialPublicKey: $passkey->public_key_pem,
                challenge: $challengeBinary,
                prevSignatureCnt: $previousCount > 0 ? $previousCount : null,
                requireUserVerification: false,
                requireUserPresent: true
            );
        } catch (Throwable $e) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyVerifyFailed', 'Passkey verification failed: ').$e->getMessage()
            );
        }

        $newSignCount = (int) $webAuthn->getSignatureCounter();
        $passkey->update([
            'sign_count' => max($previousCount, $newSignCount),
            'last_used_at' => now(),
        ]);

        return $passkey->user;
    }

    /**
     * Remove a registered passkey owned by `$user`, preventing lockout if no local password exists.
     */
    public function deletePasskey(User $user, UserPasskey $passkey, ?string $ipAddress = null): void
    {
        if ((int) $passkey->user_id !== (int) $user->id) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyUnauthorised', 'You do not have permission to remove this passkey.')
            );
        }

        if (! $user->hasLocalPassword() && $user->passkeys()->count() <= 1) {
            throw new RuntimeException(
                lexicon('msg_Security_PasskeyLastFactorBlocked', 'Set a local account password before removing your last passkey.')
            );
        }

        $label = $passkey->passkey_label;
        $passkey->delete();

        $this->auditLogService->record(
            $user,
            'security.passkey_deleted',
            null,
            "Removed WebAuthn passkey '{$label}'.",
            $ipAddress
        );
    }

    /**
     * Instantiate `lbuchs\WebAuthn\WebAuthn` configured for the active Relying Party.
     */
    protected function makeWebAuthn(Request $request): WebAuthn
    {
        $rpName = trim((string) $this->configurations->get('site_title', config('app.name', 'MOWS Engine')));
        if ($rpName === '') {
            $rpName = 'MOWS Engine';
        }

        $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        $rpId = is_string($appHost) && trim($appHost) !== ''
            ? strtolower(trim($appHost))
            : strtolower(trim((string) $request->getHost()));

        if ($rpId === '') {
            $rpId = 'localhost';
        }

        return new WebAuthn($rpName, $rpId, null, true);
    }

    /**
     * Recursively convert `lbuchs/webauthn` response objects and `ByteBuffer` instances
     * into JSON-safe arrays with base64url-encoded binary fields.
     *
     * @return array<string, mixed>
     */
    protected function normaliseWebAuthnArgs(object|array $args): array
    {
        $normalise = function (mixed $value) use (&$normalise): mixed {
            if ($value instanceof ByteBuffer) {
                return $this->base64UrlEncode($value->getBinaryString());
            }

            if (is_object($value)) {
                $value = get_object_vars($value);
            }

            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    $out[$k] = $normalise($v);
                }

                return $out;
            }

            return $value;
        };

        $normalised = $normalise($args);

        return is_array($normalised) ? $normalised : [];
    }

    /**
     * Encode raw binary bytes into URL-safe Base64 without padding.
     */
    public function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /**
     * Decode standard or URL-safe Base64 strings into raw binary bytes.
     */
    public function base64UrlDecode(string $encoded): string
    {
        $clean = trim($encoded);
        if ($clean === '') {
            return '';
        }

        $base64 = strtr($clean, '-_', '+/');
        $padding = strlen($base64) % 4;
        if ($padding > 0) {
            $base64 .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($base64, true);

        return $decoded === false ? '' : $decoded;
    }
}
