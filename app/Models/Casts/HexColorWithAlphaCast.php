<?php

declare(strict_types=1);

namespace App\Models\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Normalises and validates 8-digit #RRGGBBAA hex colour strings on read and write.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class HexColorWithAlphaCast implements CastsAttributes
{
    /**
     * Cast the stored database value to a normalised #RRGGBBAA string.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->normalise((string) $value);
    }

    /**
     * Prepare the incoming value for database storage as #RRGGBBAA.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return $this->normalise((string) $value);
    }

    /**
     * Normalise #RGB, #RGBA, #RRGGBB, or #RRGGBBAA into uppercase #RRGGBBAA.
     */
    private function normalise(string $raw): string
    {
        $hex = ltrim(trim($raw), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2].'FF';
        } elseif (strlen($hex) === 4) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3];
        } elseif (strlen($hex) === 6) {
            $hex .= 'FF';
        }

        if (! preg_match('/^[0-9A-Fa-f]{8}$/', $hex)) {
            throw new InvalidArgumentException("Invalid hex colour value '{$raw}'. Expected #RRGGBBAA format.");
        }

        return '#'.strtoupper($hex);
    }
}
