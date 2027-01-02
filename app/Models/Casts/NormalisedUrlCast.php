<?php

declare(strict_types=1);

namespace App\Models\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces leading-slash, duplicate-slash-collapsed, trailing-slash-free URL
 * normalisation for Books, RouteAliases, and TableOfContents.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class NormalisedUrlCast implements CastsAttributes
{
    /**
     * Cast the stored URL to a normalised leading-slash relative path where applicable.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->normalise((string) $value);
    }

    /**
     * Prepare the incoming URL for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->normalise((string) $value);
    }

    /**
     * Normalise internal paths to start with a single leading slash and no trailing slash (except '/').
     */
    private function normalise(string $raw): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '' || $trimmed === '/') {
            return '/';
        }

        // Preserve external URLs, special schemes, and pure fragment anchors
        if (
            str_starts_with($trimmed, 'http://')
            || str_starts_with($trimmed, 'https://')
            || str_starts_with($trimmed, 'mailto:')
            || str_starts_with($trimmed, 'tel:')
            || str_starts_with($trimmed, '#')
        ) {
            return $trimmed;
        }

        $collapsed = (string) preg_replace('#/+#', '/', '/'.ltrim($trimmed, '/'));

        return rtrim($collapsed, '/') ?: '/';
    }
}
