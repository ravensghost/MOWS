<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * Typed DTO for the native MySQL JSON `users.preferences` column.
 */
final class UserPreferencesData extends Data
{
    public function __construct(
        public ?string $selected_skin = null,
        public string $shell_colour_mode = 'auto',
        public ?string $lexicon_version = null,
        public ?string $reading_font = null,
        public ?string $timezone = null,
        public string $ui_font_scale = '100',
        public string $container_width_override = 'default',
        public string $tab_default_state = 'default',
        public string $reading_writing_mode = 'horizontal-tb',
        public bool $compact_chrome = false,
        public bool $high_visibility_focus = false,
        public bool $disable_alert_tinting = false,
        public bool $notifications_onsite_enabled = true,
        public bool $notifications_email_enabled = true,
        public bool $notifications_pbem_enabled = false,
        public bool $ai_context_opt_out = false,
    ) {}
}
