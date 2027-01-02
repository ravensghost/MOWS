<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * Typed DTO for the native MySQL JSON `books.settings` column.
 */
final class BookSettingsData extends Data
{
    public function __construct(
        public string $access_clearance = 'public',
        public ?string $required_permission = null,
        public bool $container_width_locked = false,
        public ?string $default_reading_writing_mode = null,
    ) {}
}
