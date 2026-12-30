<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\LexiconCodex;
use App\Models\ThematicBinding;
use App\Services\LexiconService;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises per-user preference updates stored in normalised `user_attributes`
 * via the Core `user_configurations` Grid module.
 */
class UpdateUserConfigurationsRequest extends FormRequest
{
    /**
     * Permitted root font-size scaling percentages for distance & low-vision reading.
     *
     * @var list<string>
     */
    public const UI_FONT_SCALES = ['100', '112.5', '125', '150'];

    /**
     * Permitted per-user outer Grid container width overrides.
     *
     * @var list<string>
     */
    public const CONTAINER_WIDTH_OVERRIDES = ['default', 'full', 'boxed'];

    /**
     * Permitted global `<x-tab>` default/persistence states.
     *
     * @var list<string>
     */
    public const TAB_DEFAULT_STATES = ['default', 'open', 'closed', 'remember'];

    /**
     * Permitted optional Light / Dark / Auto shell skin toggle states.
     *
     * @var list<string>
     */
    public const SHELL_COLOUR_MODES = ['auto', 'light', 'dark'];

    /**
     * Determine whether the current user is authorised to update their preferences.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normalise string inputs prior to validation.
     */
    protected function prepareForValidation(): void
    {
        $stringFields = [
            'selected_skin',
            'lexicon_version',
            'reading_font',
            'timezone',
            'ui_font_scale',
            'container_width_override',
            'tab_default_state',
            'shell_colour_mode',
        ];

        $merged = [];

        foreach ($stringFields as $field) {
            if ($this->has($field)) {
                $trimmed = trim((string) $this->input($field, ''));
                $merged[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $installedSkins = $this->resolveInstalledActiveSkins();
        $installedLocales = $this->resolveInstalledLocales();
        $installedFonts = $this->resolveInstalledFonts();

        return [
            'selected_skin' => ['nullable', 'string', 'max:100', Rule::in($installedSkins)],
            'lexicon_version' => ['nullable', 'string', 'max:32', Rule::in($installedLocales)],
            'reading_font' => ['nullable', 'string', 'max:100', Rule::in($installedFonts)],
            'timezone' => ['nullable', 'string', 'max:64', Rule::in(DateTimeZone::listIdentifiers())],
            'content_shield_bypass' => ['nullable', 'boolean'],
            'notifications_onsite_enabled' => ['nullable', 'boolean'],
            'notifications_email_enabled' => ['nullable', 'boolean'],
            'notifications_pbem_enabled' => ['nullable', 'boolean'],
            'disable_alert_tinting' => ['nullable', 'boolean'],
            'ui_font_scale' => ['nullable', 'string', Rule::in(self::UI_FONT_SCALES)],
            'container_width_override' => ['nullable', 'string', Rule::in(self::CONTAINER_WIDTH_OVERRIDES)],
            'compact_chrome' => ['nullable', 'boolean'],
            'high_visibility_focus' => ['nullable', 'boolean'],
            'tab_default_state' => ['nullable', 'string', Rule::in(self::TAB_DEFAULT_STATES)],
            'shell_colour_mode' => ['nullable', 'string', Rule::in(self::SHELL_COLOUR_MODES)],
        ];
    }

    /**
     * Return localised validation error messages via the Lexicon Codex.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'selected_skin.in' => lexicon('val_UserConfig_InvalidSkin', 'The selected skin is not currently active on this server.'),
            'lexicon_version.in' => lexicon('val_UserConfig_InvalidLocale', 'The selected language is not installed on this server.'),
            'reading_font.in' => lexicon('val_UserConfig_InvalidFont', 'The selected reading font is not installed on this server.'),
            'timezone.in' => lexicon('val_UserConfig_InvalidTimezone', 'Please select a valid timezone.'),
            'ui_font_scale.in' => lexicon('val_UserConfig_InvalidFontScale', 'Please select a supported font scale.'),
            'container_width_override.in' => lexicon('val_UserConfig_InvalidContainerWidth', 'Please select a valid layout width preference.'),
            'tab_default_state.in' => lexicon('val_UserConfig_InvalidTabState', 'Please select a valid panel & tab default state.'),
            'shell_colour_mode.in' => lexicon('val_UserConfig_InvalidShellColourMode', 'Please select a valid light/dark mode preference.'),
        ];
    }

    /**
     * Resolve active skin directory slugs currently installed on the server.
     *
     * @return list<string>
     */
    protected function resolveInstalledActiveSkins(): array
    {
        $skins = ThematicBinding::query()
            ->where('is_active', true)
            ->pluck('directory_name')
            ->map(static fn ($dir): string => basename(trim((string) $dir)))
            ->filter(static fn (string $dir): bool => $dir !== '')
            ->unique()
            ->values()
            ->all();

        if (! in_array('default', $skins, true)) {
            $skins[] = 'default';
        }

        return $skins;
    }

    /**
     * Resolve installed language/locale codes on the server.
     *
     * @return list<string>
     */
    protected function resolveInstalledLocales(): array
    {
        $lexiconService = app(LexiconService::class);
        if (method_exists($lexiconService, 'installedLocales')) {
            $locales = $lexiconService->installedLocales();
            if (is_array($locales) && $locales !== []) {
                return array_values(array_unique(array_map('strval', $locales)));
            }
        }

        $locales = LexiconCodex::query()
            ->whereNotNull('lexicon_version')
            ->distinct()
            ->pluck('lexicon_version')
            ->map(static fn ($code): string => strtolower(trim((string) $code)))
            ->filter(static fn (string $code): bool => $code !== '')
            ->unique()
            ->values()
            ->all();

        if (! in_array('gb', $locales, true)) {
            $locales[] = 'gb';
        }

        return $locales;
    }

    /**
     * Resolve installed self-hosted .woff2 font families from the cached `fonts_manifest`.
     *
     * @return list<string>
     */
    protected function resolveInstalledFonts(): array
    {
        $fonts = Cache::rememberForever('fonts_manifest', static function (): array {
            $jsonPath = public_path('fonts/fonts.json');
            if (File::exists($jsonPath)) {
                $decoded = json_decode(File::get($jsonPath), true);
                if (is_array($decoded)) {
                    return array_values(array_filter(array_map('strval', $decoded)));
                }
            }

            return ['Inter', 'Open Dyslexic'];
        });

        return is_array($fonts) ? array_values(array_unique(array_map('strval', $fonts))) : ['Inter', 'Open Dyslexic'];
    }
}
