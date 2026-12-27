<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Shared Blank Core Ed25519 offline cryptographic verifier using PHP's native
 * libsodium extension (`sodium_crypto_sign_verify_detached`).
 *
 * Reused across PackagePipelineService (signed executable ZIPs) and Track 2
 * packages (ai_core supporter entitlements, mcp_bridge, and training_academy
 * Portable Academy IDs).
 */
class Ed25519EnvelopeService
{
    public const REFRESH_TTL_SECONDS = 86400; // 24 hours

    public const OFFLINE_GRACE_SECONDS = 259200; // 72 hours

    /**
     * Determine whether PHP's native libsodium Ed25519 verification functions are available.
     */
    public function isAvailable(): bool
    {
        return function_exists('sodium_crypto_sign_verify_detached')
            && defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES')
            && defined('SODIUM_CRYPTO_SIGN_BYTES');
    }

    /**
     * Decode and validate the configured base64 Master Public Key (or an explicit override).
     */
    public function resolvePublicKey(?string $overrideBase64Key = null): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $rawBase64 = trim((string) ($overrideBase64Key ?? config('app.master_public_key', '')));
        if ($rawBase64 === '') {
            return null;
        }

        $decoded = base64_decode($rawBase64, true);
        if (! is_string($decoded) || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }

        return $decoded;
    }

    /**
     * Verify a base64-encoded detached Ed25519 signature against a raw message string.
     */
    public function verifyDetached(
        string $message,
        string $base64Signature,
        ?string $overrideBase64Key = null
    ): bool {
        $publicKey = $this->resolvePublicKey($overrideBase64Key);
        if ($publicKey === null) {
            return false;
        }

        $signature = base64_decode(trim($base64Signature), true);
        if (! is_string($signature) || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, $message, $publicKey);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Compute a deterministic lowercase SHA-256 subject hash for binding an
     * envelope to a specific site domain, user, or portable identifier.
     */
    public function subjectHash(string $subject): string
    {
        return hash('sha256', strtolower(trim($subject)));
    }

    /**
     * Canonicalise an associative payload array into deterministic JSON
     * (recursively sorted keys) so signing and verification match byte-for-byte.
     *
     * @param  array<string, mixed>  $payload
     */
    public function canonicalisePayload(array $payload): string
    {
        $sorted = $this->sortRecursive($payload);

        return (string) json_encode(
            $sorted,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );
    }

    /**
     * Verify a signed JSON envelope (`{ payload: array, signature: string }`),
     * enforcing Ed25519 signature validity, optional `subject_hash` binding,
     * 24-hour refresh TTL, and 72-hour offline grace-window evaluation.
     *
     * @param  array<string, mixed>  $envelope
     * @return array{
     *     valid: bool,
     *     in_grace_window: bool,
     *     needs_refresh: bool,
     *     reason: string,
     *     payload: array<string, mixed>|null
     * }
     */
    public function verifyEnvelope(
        array $envelope,
        ?string $expectedSubject = null,
        ?string $overrideBase64Key = null,
        ?int $nowTimestamp = null
    ): array {
        if (! $this->isAvailable()) {
            return $this->failure('libsodium_unavailable');
        }

        if (! isset($envelope['payload']) || ! is_array($envelope['payload']) || ! isset($envelope['signature']) || ! is_string($envelope['signature'])) {
            return $this->failure('malformed_envelope');
        }

        $payload = $envelope['payload'];
        $canonicalJson = $this->canonicalisePayload($payload);

        if (! $this->verifyDetached($canonicalJson, $envelope['signature'], $overrideBase64Key)) {
            return $this->failure('invalid_signature');
        }

        if ($expectedSubject !== null) {
            $expectedHash = $this->subjectHash($expectedSubject);
            $actualHash = strtolower(trim((string) ($payload['subject_hash'] ?? '')));

            if ($actualHash === '' || ! hash_equals($expectedHash, $actualHash)) {
                return $this->failure('subject_mismatch');
            }
        }

        $now = $nowTimestamp ?? now()->timestamp;
        $needsRefresh = false;
        $inGraceWindow = false;

        if (isset($payload['issued_at'])) {
            $issuedAt = $this->parseTimestamp($payload['issued_at']);
            if ($issuedAt !== null && ($now - $issuedAt) >= self::REFRESH_TTL_SECONDS) {
                $needsRefresh = true;
            }
        }

        if (isset($payload['expires_at'])) {
            $expiresAt = $this->parseTimestamp($payload['expires_at']);
            if ($expiresAt === null) {
                return $this->failure('invalid_expiry');
            }

            if ($now > $expiresAt) {
                if (($now - $expiresAt) <= self::OFFLINE_GRACE_SECONDS) {
                    $inGraceWindow = true;
                    $needsRefresh = true;
                } else {
                    return $this->failure('expired');
                }
            }
        }

        return [
            'valid' => true,
            'in_grace_window' => $inGraceWindow,
            'needs_refresh' => $needsRefresh,
            'reason' => $inGraceWindow ? 'valid_grace_window' : 'valid',
            'payload' => $payload,
        ];
    }

    /**
     * Parse an ISO-8601 date string or integer Unix timestamp safely.
     */
    protected function parseTimestamp(mixed $raw): ?int
    {
        if (is_int($raw) || (is_string($raw) && ctype_digit(trim($raw)))) {
            return (int) $raw;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->timestamp;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Recursively sort associative arrays by key while preserving list ordering.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function sortRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }

    /**
     * Build a standardised verification failure result.
     *
     * @return array{
     *     valid: bool,
     *     in_grace_window: bool,
     *     needs_refresh: bool,
     *     reason: string,
     *     payload: null
     * }
     */
    protected function failure(string $reason): array
    {
        return [
            'valid' => false,
            'in_grace_window' => false,
            'needs_refresh' => false,
            'reason' => $reason,
            'payload' => null,
        ];
    }
}
