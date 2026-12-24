<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CompendiumPreset extends Model
{
    protected $table = 'compendium_presets';

    protected $fillable = [
        'preset_slug',
        'display_name',
        'genre_family',
        'faction_era_tag',
        'target_skin',
        'bundled_fonts_json',
        'asset_folders_json',
        'scope_rules_json',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'bundled_fonts_json' => 'array',
        'asset_folders_json' => 'array',
        'scope_rules_json' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Scope to active presets available in the Compendium Exporter dropdown.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to presets ordered by sort_order, then alphabetically by display_name.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('display_name');
    }

    /**
     * Return a normalised list of .woff2 font filenames configured for this preset.
     *
     * @return array<int, string>
     */
    public function bundledFonts(): array
    {
        $fonts = is_array($this->bundled_fonts_json) ? $this->bundled_fonts_json : [];

        return array_values(array_unique(array_filter(
            array_map(static fn ($font): string => basename(trim((string) $font)), $fonts),
            static fn (string $font): bool => $font !== ''
        )));
    }

    /**
     * Return the scoped asset folder mapping configured for this preset.
     *
     * @return array<string, mixed>
     */
    public function assetFolders(): array
    {
        return is_array($this->asset_folders_json) ? $this->asset_folders_json : [];
    }

    /**
     * Return the database query scoping rules configured for this preset.
     *
     * @return array<string, mixed>
     */
    public function scopeRules(): array
    {
        return is_array($this->scope_rules_json) ? $this->scope_rules_json : [];
    }
}
