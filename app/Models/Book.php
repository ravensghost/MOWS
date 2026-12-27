<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Traits\HasNormalisedAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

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
     * Universal 7-Slot Layout Architecture cell names (6 visual Grid slots + 1 non-visual code slot).
     *
     * @var list<string>
     */
    public const RESERVED_SHELL_SLOTS = [
        'header',
        'nav',
        'page_header',
        'page_action',
        'content',
        'footer',
        'code',
    ];

    /**
     * Permitted values for all six per-page layout flags stored in `book_attributes`.
     *
     * @var array<string, list<string>>
     */
    public const LAYOUT_FLAG_RULES = [
        'container_width' => ['w-full', 'max-w-container'],
        'nav_orientation' => ['horizontal', 'vertical', 'dock'],
        'dock_edge' => ['left', 'right'],
        'mobile_nav_mode' => ['drawer', 'bottom_bar'],
        'drawer_button_pos' => ['start', 'end'],
        'drawer_open_edge' => ['left', 'right', 'top', 'bottom'],
    ];

    /**
     * Permitted audience values for two-part Book Access Clearance.
     *
     * @var list<string>
     */
    public const ACCESS_CLEARANCE_MODES = [
        'public',
        'guest',
        'auth',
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
     * Return canonical baseline layout flags for a Book URL following the Zone Layout Profiles:
     * - Public Portal (`/`): full-width, horizontal nav, end drawer trigger, right drawer
     * - Story Reader (`/folios*`): boxed container, vertical nav, end trigger, left drawer
     * - Admin Command Centre (`/admin*`): full-width, vertical nav, start trigger, right drawer
     * - Standard Public / Member Pages: boxed container, horizontal nav, end trigger, right drawer
     *
     * @return array<string, string>
     */
    public static function defaultLayoutAttributesForUrl(string $url): array
    {
        $normalised = strtolower(self::normaliseUrl($url));

        if ($normalised === '/admin' || str_starts_with($normalised, '/admin/')) {
            return [
                'container_width' => 'w-full',
                'nav_orientation' => 'vertical',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'drawer',
                'drawer_button_pos' => 'start',
                'drawer_open_edge' => 'right',
            ];
        }

        if ($normalised === '/folios' || str_starts_with($normalised, '/folios/')) {
            return [
                'container_width' => 'max-w-container',
                'nav_orientation' => 'vertical',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'drawer',
                'drawer_button_pos' => 'end',
                'drawer_open_edge' => 'left',
            ];
        }

        if ($normalised === '/') {
            return [
                'container_width' => 'w-full',
                'nav_orientation' => 'horizontal',
                'dock_edge' => 'left',
                'mobile_nav_mode' => 'drawer',
                'drawer_button_pos' => 'end',
                'drawer_open_edge' => 'right',
            ];
        }

        return [
            'container_width' => 'max-w-container',
            'nav_orientation' => 'horizontal',
            'dock_edge' => 'left',
            'mobile_nav_mode' => 'drawer',
            'drawer_button_pos' => 'end',
            'drawer_open_edge' => 'right',
        ];
    }

    /**
     * Resolve and validate all six per-page layout flags from `book_attributes`.
     *
     * When `$strict` is true (Strict No-Fallback Rule), missing flags throw a
     * RuntimeException instead of falling back to Zone Layout Profile defaults.
     * Invalid non-empty values always throw a RuntimeException.
     *
     * @return array{
     *     container_width: string,
     *     nav_orientation: string,
     *     dock_edge: string,
     *     mobile_nav_mode: string,
     *     drawer_button_pos: string,
     *     drawer_open_edge: string
     * }
     *
     * @throws RuntimeException
     */
    public function resolveLayoutFlags(bool $strict = false): array
    {
        $defaults = self::defaultLayoutAttributesForUrl((string) ($this->book_url ?? '/'));
        $resolved = [];

        foreach (self::LAYOUT_FLAG_RULES as $flag => $permittedValues) {
            $raw = $this->getAttr($flag);
            $value = $raw !== null ? trim((string) $raw) : '';

            if ($value === '') {
                if ($strict) {
                    throw new RuntimeException(
                        "Book [{$this->book_url}] is missing required layout flag [{$flag}] in book_attributes."
                    );
                }

                $value = $defaults[$flag];
            }

            if (! in_array($value, $permittedValues, true)) {
                throw new RuntimeException(
                    "Book [{$this->book_url}] has invalid layout flag [{$flag}] value '{$value}'. Permitted values: ".implode(', ', $permittedValues).'.'
                );
            }

            $resolved[$flag] = $value;
        }

        return $resolved;
    }

    /**
     * Return the Book's normalised audience (`public`, `guest`, or `auth`).
     */
    public function accessClearance(): string
    {
        $raw = strtolower(trim((string) $this->getAttr('access_clearance', 'public')));

        return in_array($raw, self::ACCESS_CLEARANCE_MODES, true) ? $raw : 'public';
    }

    /**
     * Return the Book's optional Spatie permission gate, or null if none is set.
     */
    public function requiredPermission(): ?string
    {
        $perm = trim((string) ($this->getAttr('required_permission') ?? ''));

        return $perm !== '' ? $perm : null;
    }

    /**
     * Evaluate two-part Book Access Clearance (`access_clearance` + optional `required_permission`)
     * for the given user (or guest when null).
     *
     * @return array{allowed: bool, reason: 'ok'|'guest_required'|'auth_required'|'permission_denied'}
     */
    public function evaluateAccessFor(?User $user): array
    {
        $audience = $this->accessClearance();
        $requiredPermission = $this->requiredPermission();

        if ($audience === 'guest') {
            return $user === null
                ? ['allowed' => true, 'reason' => 'ok']
                : ['allowed' => false, 'reason' => 'guest_required'];
        }

        if ($audience === 'auth' || $requiredPermission !== null) {
            if ($user === null) {
                return ['allowed' => false, 'reason' => 'auth_required'];
            }

            if ($requiredPermission !== null && ! $user->can($requiredPermission)) {
                return ['allowed' => false, 'reason' => 'permission_denied'];
            }

            return ['allowed' => true, 'reason' => 'ok'];
        }

        return ['allowed' => true, 'reason' => 'ok'];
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
     * Direct HasMany access to this Book's attached BookModule pivot rows.
     */
    public function bookModules(): HasMany
    {
        return $this->hasMany(BookModule::class, 'book_id')
            ->orderBy('module_sort_order');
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
