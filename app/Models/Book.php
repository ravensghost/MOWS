<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasNormalisedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a database-driven page layout shell (Book) within the Hybrid Grid CMS.
 *
 * Books with a NULL pack_slug belong to Pure Blank Core; package-owned Books
 * store their owning package slug so Core can gate them automatically.
 * Per-page layout flags and two-part access clearance live in `book_attributes`.
 */
class Book extends Model
{
    use HasNormalisedAttributes;

    protected $table = 'books';

    /**
     * Canonical layout and access-clearance keys stored in `book_attributes`.
     *
     * @var list<string>
     */
    public const NORMALISED_ATTRIBUTES = [
        'container_width',
        'nav_orientation',
        'dock_edge',
        'mobile_nav_mode',
        'drawer_button_pos',
        'drawer_open_edge',
        'access_clearance',
        'required_permission',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'book_url',
        'book_title',
        'is_published',
        'grid_id',
        'pack_slug',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'grid_id' => 'integer',
        ];
    }

    /**
     * Normalise any book URL to MOWS canonical leading-slash format.
     */
    public static function normaliseUrl(string $url): string
    {
        $trimmed = trim($url);

        if ($trimmed === '' || $trimmed === '/') {
            return '/';
        }

        return '/'.ltrim($trimmed, '/');
    }

    /**
     * Query a book by one or more URLs, automatically enforcing leading slashes.
     *
     * @param  string|array<int, string>  $urls
     */
    public function scopeForUrl(Builder $query, string|array $urls): Builder
    {
        if (is_array($urls)) {
            $normalised = array_map(static fn (string $u): string => self::normaliseUrl($u), $urls);

            return $query->whereIn('book_url', $normalised);
        }

        return $query->where('book_url', self::normaliseUrl($urls));
    }

    /**
     * Scope to published books with eager-loaded grid blocks, book attributes,
     * and visible ordered modules with their default attributes.
     */
    public function scopePublishedWithLayout(Builder $query): Builder
    {
        // [FUTURE: Track 1 | PackBridgeService] Filter out disabled package books via pack_slug once Feature Pack Loader lands.
        return $query->where('is_published', true)->with([
            'attributes',
            'grid.gridModules',
            'modules' => function ($moduleQuery): void {
                $moduleQuery->with('attributes')
                    ->wherePivot('is_visible', true)
                    ->orderBy('book_modules.module_sort_order');
            },
        ]);
    }

    /**
     * Scope to Blank Core books (pack_slug is NULL) or books owned by a specific package slug.
     */
    public function scopeForPack(Builder $query, ?string $packSlug): Builder
    {
        return $packSlug === null
            ? $query->whereNull('pack_slug')
            : $query->where('pack_slug', $packSlug);
    }

    /**
     * Normalised key-value layout and clearance attributes belonging to this Book.
     */
    public function attributes(): HasMany
    {
        return $this->hasMany(BookAttribute::class, 'book_id');
    }

    /**
     * The grid assigned to this book.
     */
    public function grid(): BelongsTo
    {
        return $this->belongsTo(Grid::class, 'grid_id');
    }

    /**
     * The modules assigned to this book's grid modules via the BookModule pivot model.
     */
    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class, 'book_modules', 'book_id', 'module_id')
            ->using(BookModule::class)
            ->withPivot([
                'id',
                'grid_module_id',
                'module_sort_order',
                'is_visible',
            ])
            ->orderByPivot('module_sort_order', 'asc')
            ->withTimestamps();
    }

    /**
     * Singular alias for modules.
     */
    public function module(): BelongsToMany
    {
        return $this->modules();
    }

    /**
     * Only the visible modules assigned to this book's grid modules.
     */
    public function visibleModules(): BelongsToMany
    {
        return $this->modules()->wherePivot('is_visible', true);
    }
}
