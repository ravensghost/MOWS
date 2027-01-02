<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\MobileNavMode;
use App\Enums\NavOrientation;
use App\Models\Casts\NormalisedUrlCast;
use App\Observers\BookObserver;
use BackedEnum;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\ArrayObject;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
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
 * Per-page layout flags live in explicit typed columns, whilst extensible
 * metadata and two-part access clearance live in the native JSON `settings` column.
 *
 * @property bool $is_published
 * @property ArrayObject<string, mixed>|null $settings
 */
#[ObservedBy(BookObserver::class)]
class Book extends Model
{
    protected $table = 'books';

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
     * Permitted values for all six typed per-page layout flags.
     *
     * @var array<string, list<string>>
     */
    public const LAYOUT_FLAG_RULES = [
        'container_width' => ['default', 'full', 'boxed'],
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
        'settings',
        'container_width',
        'nav_orientation',
        'dock_edge',
        'mobile_nav_mode',
        'drawer_button_pos',
        'drawer_open_edge',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'book_url' => NormalisedUrlCast::class,
            'is_published' => 'boolean',
            'grid_id' => 'integer',
            'settings' => AsArrayObject::class,
            'container_width' => ContainerWidth::class,
            'nav_orientation' => NavOrientation::class,
            'dock_edge' => DockEdge::class,
            'mobile_nav_mode' => MobileNavMode::class,
            'drawer_button_pos' => DrawerButtonPosition::class,
            'drawer_open_edge' => DrawerEdge::class,
        ];
    }

    /**
     * Normalise any book URL to canonical leading-slash format.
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
     * Return canonical baseline layout flags for a Book URL following the Zone Layout Profiles.
     *
     * @return array<string, string>
     */
    public static function defaultLayoutAttributesForUrl(string $url): array
    {
        $normalised = strtolower(self::normaliseUrl($url));

        if ($normalised === '/admin' || str_starts_with($normalised, '/admin/')) {
            return [
                'container_width' => ContainerWidth::Full->value,
                'nav_orientation' => NavOrientation::Vertical->value,
                'dock_edge' => DockEdge::Left->value,
                'mobile_nav_mode' => MobileNavMode::Drawer->value,
                'drawer_button_pos' => DrawerButtonPosition::Start->value,
                'drawer_open_edge' => DrawerEdge::Right->value,
            ];
        }

        if ($normalised === '/folios' || str_starts_with($normalised, '/folios/')) {
            return [
                'container_width' => ContainerWidth::Boxed->value,
                'nav_orientation' => NavOrientation::Vertical->value,
                'dock_edge' => DockEdge::Left->value,
                'mobile_nav_mode' => MobileNavMode::Drawer->value,
                'drawer_button_pos' => DrawerButtonPosition::End->value,
                'drawer_open_edge' => DrawerEdge::Left->value,
            ];
        }

        if ($normalised === '/') {
            return [
                'container_width' => ContainerWidth::Full->value,
                'nav_orientation' => NavOrientation::Horizontal->value,
                'dock_edge' => DockEdge::Left->value,
                'mobile_nav_mode' => MobileNavMode::Drawer->value,
                'drawer_button_pos' => DrawerButtonPosition::End->value,
                'drawer_open_edge' => DrawerEdge::Right->value,
            ];
        }

        return [
            'container_width' => ContainerWidth::Boxed->value,
            'nav_orientation' => NavOrientation::Horizontal->value,
            'dock_edge' => DockEdge::Left->value,
            'mobile_nav_mode' => MobileNavMode::Drawer->value,
            'drawer_button_pos' => DrawerButtonPosition::End->value,
            'drawer_open_edge' => DrawerEdge::Right->value,
        ];
    }

    /**
     * Backwards-compatible helper used by Controller::loadSystemBook() to apply
     * typed layout flags and JSON settings cleanly onto an in-memory Book instance.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function setAttrs(array $attributes): void
    {
        $settings = $this->settings ? $this->settings->getArrayCopy() : [];

        foreach ($attributes as $key => $value) {
            if (array_key_exists($key, self::LAYOUT_FLAG_RULES)) {
                $normalised = match ($value) {
                    'w-full' => ContainerWidth::Full->value,
                    'max-w-container' => ContainerWidth::Boxed->value,
                    default => $value,
                };
                $this->setAttribute($key, $normalised);
            } else {
                $settings[$key] = $value;
            }
        }

        if ($settings !== []) {
            $this->settings = new ArrayObject($settings);
        }
    }

    /**
     * Resolve and validate all six per-page layout flags from typed columns.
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
            $raw = $this->getAttribute($flag);
            $value = $raw instanceof BackedEnum
                ? (string) $raw->value
                : ($raw !== null ? trim((string) $raw) : '');

            if ($value === '') {
                if ($strict) {
                    throw new RuntimeException(
                        "Book [{$this->book_url}] is missing required layout flag [{$flag}]."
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
        $settings = $this->settings ? $this->settings->getArrayCopy() : [];
        $raw = strtolower(trim((string) ($settings['access_clearance'] ?? 'public')));

        return in_array($raw, self::ACCESS_CLEARANCE_MODES, true) ? $raw : 'public';
    }

    /**
     * Return the Book's optional Spatie permission gate, or null if none is set.
     */
    public function requiredPermission(): ?string
    {
        $settings = $this->settings ? $this->settings->getArrayCopy() : [];
        $perm = trim((string) ($settings['required_permission'] ?? ''));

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
     * @param  Builder<Book>  $query
     * @param  string|array<int, string>  $urls
     */
    #[Scope]
    protected function forUrl(Builder $query, string|array $urls): void
    {
        if (is_array($urls)) {
            $normalised = array_map(static fn (string $u): string => self::normaliseUrl($u), $urls);
            $query->whereIn('book_url', $normalised);

            return;
        }

        $query->where('book_url', self::normaliseUrl($urls));
    }

    /**
     * Scope to published books with eager-loaded grid blocks and visible ordered modules.
     *
     * @param  Builder<Book>  $query
     */
    #[Scope]
    protected function publishedWithLayout(Builder $query): void
    {
        // [FUTURE: Track 1 | PackBridgeService] Filter out disabled package books via pack_slug once Feature Pack Loader lands.
        $query->where('is_published', true)->with([
            'grid.gridModules',
            'modules' => static function ($moduleQuery): void {
                $moduleQuery->wherePivot('is_visible', true)
                    ->orderBy('book_modules.module_sort_order');
            },
        ]);
    }

    /**
     * Scope to Blank Core books (pack_slug is NULL) or books owned by a specific package slug.
     *
     * @param  Builder<Book>  $query
     */
    #[Scope]
    protected function forPack(Builder $query, ?string $packSlug): void
    {
        if ($packSlug === null) {
            $query->whereNull('pack_slug');

            return;
        }

        $query->where('pack_slug', $packSlug);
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
                'settings',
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
