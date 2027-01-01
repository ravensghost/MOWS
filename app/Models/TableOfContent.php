<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Casts\NormalisedUrlCast;
use App\Observers\TableOfContentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a navigation link entry in the primary bar or Context Drawer.
 *
 * Entries with a NULL pack_slug belong to Pure Blank Core; package-owned entries
 * store their owning package slug so Core can hide disabled package links automatically.
 */
#[ObservedBy(TableOfContentObserver::class)]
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
            'destination_url' => NormalisedUrlCast::class,
            'group_sort_order' => 'integer',
            'entry_sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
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
     * Opt-in local scope to visible navigation entries.
     *
     * @param  Builder<TableOfContent>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    /**
     * Opt-in local scope to Blank Core navigation entries (pack_slug is NULL)
     * or entries owned by a specific package slug.
     *
     * @param  Builder<TableOfContent>  $query
     */
    #[Scope]
    protected function forPack(Builder $query, ?string $packSlug): void
    {
        // [FUTURE: Track 1 | PackBridgeService] Filter out disabled package entries in TableOfContentsService once Feature Pack Loader lands.
        if ($packSlug === null) {
            $query->whereNull('pack_slug');

            return;
        }

        $query->where('pack_slug', $packSlug);
    }
}
