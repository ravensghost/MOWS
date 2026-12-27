<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates Language-Sex-Violence (L-S-V) and Roleplay-Support-Visuals (R-S-V)
 * integer tier bounds strictly between 0 and 3.
 */
class LsvTierBounds implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || (int) $value < 0 || (int) $value > 3 || (string) (int) $value !== trim((string) $value)) {
            $fail(lexicon(
                'val_common_InvalidTierBounds',
                'Rating tier must be an integer between 0 and 3.'
            ));
        }
    }
}
