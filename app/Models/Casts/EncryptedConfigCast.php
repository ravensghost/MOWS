<?php

declare(strict_types=1);

namespace App\Models\Casts;

use App\Models\Configuration;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Key-aware cast that encrypts/decrypts only sensitive configuration tokens
 * (Configuration::SECRET_KEYS plus secret_* / *_secret) whilst leaving
 * ordinary plaintext settings untouched.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class EncryptedConfigCast implements CastsAttributes
{
    /**
     * Decrypt the stored payload if its configuration token is sensitive.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value === null ? null : '';
        }

        $stringValue = (string) $value;

        if (! $this->isSecretToken($attributes['configuration_token'] ?? null)) {
            return $stringValue;
        }

        try {
            return Crypt::decryptString($stringValue);
        } catch (DecryptException) {
            // Gracefully return raw string if reading a legacy unencrypted value
            return $stringValue;
        }
    }

    /**
     * Encrypt the incoming payload if its configuration token is sensitive.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value === null ? null : '';
        }

        $stringValue = (string) $value;

        if (! $this->isSecretToken($attributes['configuration_token'] ?? null)) {
            return $stringValue;
        }

        // Avoid double-encrypting if an already-encrypted payload is saved back unchanged
        try {
            Crypt::decryptString($stringValue);

            return $stringValue;
        } catch (DecryptException) {
            return Crypt::encryptString($stringValue);
        }
    }

    /**
     * Determine whether the given configuration_token must be encrypted at rest.
     */
    private function isSecretToken(mixed $token): bool
    {
        if (! is_string($token) || trim($token) === '') {
            return false;
        }

        $normalised = strtolower(trim($token));

        if (str_starts_with($normalised, 'secret_') || str_ends_with($normalised, '_secret')) {
            return true;
        }

        if (defined(Configuration::class.'::SECRET_KEYS')) {
            /** @var list<string> $secretKeys */
            $secretKeys = Configuration::SECRET_KEYS;

            return in_array($normalised, array_map('strtolower', $secretKeys), true);
        }

        return false;
    }
}
