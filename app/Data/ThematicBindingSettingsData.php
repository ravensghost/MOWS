<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * Typed DTO for the native MySQL JSON `thematic_bindings.settings` column.
 */
final class ThematicBindingSettingsData extends Data
{
    public function __construct(
        public string $color_scheme = 'dark',
        public string $default_reading_writing_mode = 'horizontal-tb',
    ) {}
}
