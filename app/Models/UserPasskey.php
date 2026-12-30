<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a registered WebAuthn passkey (platform biometric or hardware security key)
 * belonging to a member account in the normalised `user_passkeys` table.
 */
class UserPasskey extends Model
{
    protected $table = 'user_passkeys';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'passkey_label',
        'credential_id',
        'credential_id_hash',
        'public_key_pem',
        'sign_count',
        'transports_json',
        'aaguid',
        'last_used_at',
    ];

    /**
     * Never expose raw credential identifiers or public key PEM blocks in generic JSON responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'credential_id',
        'credential_id_hash',
        'public_key_pem',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'sign_count' => 'integer',
            'transports_json' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Automatically keep `credential_id_hash` synchronised with `credential_id` on save.
     */
    protected static function booted(): void
    {
        static::saving(static function (self $passkey): void {
            $rawCredentialId = trim((string) $passkey->credential_id);

            if ($rawCredentialId !== '' && (empty($passkey->credential_id_hash) || $passkey->isDirty('credential_id'))) {
                $passkey->credential_id_hash = self::hashCredentialId($rawCredentialId);
            }
        });
    }

    /**
     * Compute the deterministic SHA-256 hash used to index and look up WebAuthn credential IDs.
     */
    public static function hashCredentialId(string $credentialId): string
    {
        return hash('sha256', trim($credentialId));
    }

    /**
     * The member account that owns this registered passkey.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Return a safe, Safari-compatible ISO-8601 summary array for AJAX UI rendering.
     *
     * @return array{
     *     id: int,
     *     passkey_label: string,
     *     transports: list<string>,
     *     last_used_at: string|null,
     *     created_at: string|null
     * }
     */
    public function toSummaryArray(): array
    {
        $transports = is_array($this->transports_json)
            ? array_values(array_map('strval', $this->transports_json))
            : [];

        return [
            'id' => (int) $this->id,
            'passkey_label' => (string) $this->passkey_label,
            'transports' => $transports,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
