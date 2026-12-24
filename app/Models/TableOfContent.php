<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Represents a navigation link entry in the primary bar or Context Drawer.
 *
 * Entries with a NULL pack_slug belong to Pure Blank Core; package-owned entries
 * store their owning package slug so Core can hide disabled package links automatically.
 */
class TableOfContent extends Model
{
    public const CACHE_KEY = 'table_of_contents_all_array';

    protected $table = 'table_of_contents';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'parent_entry_id',
        'translation_code_key',
        'destination_url',
        'group_title',
        'group_sort_order',
        'display_location',
        'access_clearance',
        'required_permission',
        'window_target',
        'entry_sort_order',
        'is_visible',
        'pack_slug',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_entry_id' => 'integer',
            'group_sort_order' => 'integer',
            'entry_sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (): void {
            Cache::forget(self::CACHE_KEY);
        });

        static::deleted(static function (): void {
            Cache::forget(self::CACHE_KEY);
        });
    }

    /**
     * Child menu items linked via parent_entry_id.
     */
    public function children(): HasMany
    {
        return $this->hasMany(TableOfContent::class, 'parent_entry_id')
            ->orderBy('entry_sort_order');
    }

    /**
     * Parent menu item.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(TableOfContent::class, 'parent_entry_id');
    }

    /**
     * Scope to visible navigation entries.
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    /**
     * Scope to Blank Core navigation entries (pack_slug is NULL) or entries owned by a specific package slug.
     */
    public function scopeForPack(Builder $query, ?string $packSlug): Builder
    {
        // [FUTURE: Track 1 | PackBridgeService] Filter out disabled package entries in TableOfContentsService once Feature Pack Loader lands.
        return $packSlug === null
            ? $query->whereNull('pack_slug')
            : $query->where('pack_slug', $packSlug);
    }
}
