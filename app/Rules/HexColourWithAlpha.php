<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates canonical 8-digit `#RRGGBBAA` (or 6-digit `#RRGGBB`) hex colours.
 */
class HexColourWithAlpha implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^#(?:[a-fA-F0-9]{6}|[a-fA-F0-9]{8})$/', trim($value))) {
            $fail(lexicon(
                'val_common_InvalidHexColour',
                'Please enter a valid hexadecimal colour (e.g. #3B82F6FF).'
            ));
        }
    }
}
