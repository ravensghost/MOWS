<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates lowercase alphanumeric, hyphen, and underscore slugs without path traversal.
 */
class SafeRouteSlug implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $slug = trim((string) $value);

        if (
            $slug === ''
            || str_contains($slug, '..')
            || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/', $slug)
        ) {
            $fail(lexicon(
                'val_common_InvalidSlug',
                'Slugs may only contain lowercase letters, numbers, hyphens, and underscores.'
            ));
        }
    }
}
