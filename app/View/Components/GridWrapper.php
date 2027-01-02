<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\Book;
use App\Services\ModuleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\ComponentSlot;
use RuntimeException;

/**
 * Class-based Blade component for the 12-column 7-slot Hybrid Grid CMS shell.
 *
 * Resolves and validates Book layout flags, applies per-user width overrides,
 * and prepares static Tailwind CSS v4 span classes for the Blade view.
 */
final class GridWrapper extends Component
{
    public readonly object $activeBook;

    /**
     * @var array{
     *     container_width: string,
     *     nav_orientation: string,
     *     dock_edge: string,
     *     mobile_nav_mode: string,
     *     drawer_button_pos: string,
     *     drawer_open_edge: string
     * }
     */
    public readonly array $layoutFlags;

    /**
     * @var Collection<int, mixed>
     */
    public readonly Collection $gridModules;

    /**
     * @var Collection<int, mixed>
     */
    public readonly Collection $bookModules;

    public readonly string $containerClass;

    public readonly bool $isDockMode;

    public readonly string $bottomBarPaddingClass;

    /**
     * @var array<string, string>
     */
    public readonly array $navPartialProps;

    public function __construct(
        private readonly ModuleService $moduleService,
        ?object $book = null,
        ?object $volume = null,
        public readonly mixed $newsItems = null,
        public readonly mixed $storyPosts = null,
        ?string $containerWidth = null,
        ?string $navOrientation = null,
        ?string $dockEdge = null,
        ?string $mobileNavMode = null,
        ?string $drawerButtonPos = null,
        ?string $drawerOpenEdge = null,
    ) {
        $resolvedBook = $book ?? $volume;

        if ($resolvedBook === null) {
            throw new RuntimeException('Grid wrapper requires a Book instance with a configured Grid layout.');
        }

        $this->activeBook = $resolvedBook;

        $grid = $resolvedBook->grid ?? null;
        $this->gridModules = ($grid && isset($grid->gridModules) && $grid->gridModules instanceof Collection)
            ? $grid->gridModules
            : collect();

        if ($resolvedBook instanceof Book) {
            if (! $grid || $this->gridModules->isEmpty()) {
                throw new RuntimeException("Book [{$resolvedBook->book_url}] has no configured Grid layout assigned.");
            }

            $flags = $resolvedBook->resolveLayoutFlags(strict: true);
        } else {
            // Lightweight stdClass test doubles (zero-DB unit tests) still enforce strict flag allowlists
            $flags = Book::defaultLayoutAttributesForUrl((string) ($resolvedBook->book_url ?? '/'));
        }

        $flags = $this->applyUserWidthOverride($resolvedBook, $flags, $containerWidth);
        $flags = $this->applyPropOverrides($flags, [
            'container_width' => $containerWidth,
            'nav_orientation' => $navOrientation,
            'dock_edge' => $dockEdge,
            'mobile_nav_mode' => $mobileNavMode,
            'drawer_button_pos' => $drawerButtonPos,
            'drawer_open_edge' => $drawerOpenEdge,
        ]);

        /** @var array{container_width: string, nav_orientation: string, dock_edge: string, mobile_nav_mode: string, drawer_button_pos: string, drawer_open_edge: string} $flags */
        $this->layoutFlags = $flags;

        $this->bookModules = (isset($resolvedBook->modules) && $resolvedBook->modules instanceof Collection)
            ? $resolvedBook->modules->filter(static fn (mixed $m): bool => (bool) ($m->pivot->is_visible ?? true))
            : collect();

        $this->containerClass = in_array($this->layoutFlags['container_width'], ['full', 'w-full'], true)
            ? 'w-full px-4'
            : 'w-full max-w-site mx-auto px-4';

        $this->isDockMode = $this->layoutFlags['nav_orientation'] === 'dock';

        $this->bottomBarPaddingClass = $this->layoutFlags['mobile_nav_mode'] === 'bottom_bar'
            ? 'pb-16 md:pb-0'
            : '';

        $this->navPartialProps = [
            'navOrientation' => $this->layoutFlags['nav_orientation'],
            'dockEdge' => $this->layoutFlags['dock_edge'],
            'mobileNavMode' => $this->layoutFlags['mobile_nav_mode'],
            'drawerButtonPos' => $this->layoutFlags['drawer_button_pos'],
            'drawerOpenEdge' => $this->layoutFlags['drawer_open_edge'],
        ];
    }

    public function render(): View
    {
        return view('components.grid-wrapper');
    }

    /**
     * Normalise any slot or grid-cell title into a lowercase alphanumeric key.
     */
    public function normaliseSlotName(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $name) ?? '');
    }

    /**
     * Extract all named ComponentSlots from the Blade view scope keyed by normalised slot name.
     *
     * @param  array<string, mixed>  $definedVars
     * @return Collection<string, ComponentSlot>
     */
    public function extractNamedSlots(array $definedVars): Collection
    {
        /** @var Collection<string, ComponentSlot> $slots */
        $slots = collect($definedVars)
            ->filter(static fn (mixed $value, string $name): bool => $name !== 'slot' && $value instanceof ComponentSlot)
            ->mapWithKeys(fn (ComponentSlot $value, string $name): array => [$this->normaliseSlotName($name) => $value]);

        return $slots;
    }

    /**
     * Resolve static Tailwind CSS v4 column span classes (collapsing to full width below 768px).
     */
    public function colSpanClass(int $span): string
    {
        return match ($span) {
            1 => 'col-span-12 md:col-span-1',
            2 => 'col-span-12 md:col-span-2',
            3 => 'col-span-12 md:col-span-3',
            4 => 'col-span-12 md:col-span-4',
            5 => 'col-span-12 md:col-span-5',
            6 => 'col-span-12 md:col-span-6',
            7 => 'col-span-12 md:col-span-7',
            8 => 'col-span-12 md:col-span-8',
            9 => 'col-span-12 md:col-span-9',
            10 => 'col-span-12 md:col-span-10',
            11 => 'col-span-12 md:col-span-11',
            default => 'col-span-12',
        };
    }

    /**
     * Resolve static Tailwind CSS v4 row span classes.
     */
    public function rowSpanClass(int $span): string
    {
        return match ($span) {
            2 => 'md:row-span-2',
            3 => 'md:row-span-3',
            4 => 'md:row-span-4',
            5 => 'md:row-span-5',
            6 => 'md:row-span-6',
            7 => 'md:row-span-7',
            8 => 'md:row-span-8',
            9 => 'md:row-span-9',
            10 => 'md:row-span-10',
            11 => 'md:row-span-11',
            12 => 'md:row-span-12',
            default => 'row-span-1',
        };
    }

    /**
     * Resolve a single Grid Module into its renderable view, settings, and hydrated data.
     *
     * @return array{view: string, settings: array<string, mixed>, hydrated: array<string, mixed>}|null
     */
    public function resolveModule(mixed $module): ?array
    {
        return $this->moduleService->resolveForRender($module);
    }

    /**
     * Apply per-user container_width_override (full | boxed) unless locked or explicitly overridden.
     *
     * @param  array<string, string>  $flags
     * @return array<string, string>
     */
    private function applyUserWidthOverride(object $book, array $flags, ?string $containerWidth): array
    {
        if ($containerWidth !== null && trim($containerWidth) !== '') {
            return $flags;
        }

        $bookUrl = strtolower(trim((string) ($book->book_url ?? '')));
        $bookSettings = ($book instanceof Book && $book->settings) ? $book->settings->getArrayCopy() : [];
        $isLocked = filter_var($bookSettings['container_width_locked'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || $bookUrl === '/admin/books-grid-builder';

        if ($isLocked) {
            return $flags;
        }

        $authUser = auth()->user();
        if ($authUser && method_exists($authUser, 'getAttr')) {
            $override = strtolower(trim((string) $authUser->getAttr('container_width_override', 'default')));
            if (in_array($override, ['full', 'boxed'], true)) {
                $flags['container_width'] = $override;
            }
        }

        return $flags;
    }

    /**
     * Validate and apply explicit component prop overrides against Book::LAYOUT_FLAG_RULES.
     *
     * @param  array<string, string>  $flags
     * @param  array<string, string|null>  $overrides
     * @return array<string, string>
     */
    private function applyPropOverrides(array $flags, array $overrides): array
    {
        foreach ($overrides as $flagKey => $overrideValue) {
            if ($overrideValue === null || trim($overrideValue) === '') {
                continue;
            }

            $trimmed = trim($overrideValue);
            if ($flagKey === 'container_width') {
                $trimmed = match ($trimmed) {
                    'w-full' => 'full',
                    'max-w-container' => 'boxed',
                    default => $trimmed,
                };
            }

            $permitted = Book::LAYOUT_FLAG_RULES[$flagKey] ?? [];
            if (! in_array($trimmed, $permitted, true)) {
                throw new RuntimeException(
                    "Invalid layout flag [{$flagKey}] value '{$trimmed}' passed to <x-grid-wrapper>. Permitted values: ".implode(', ', $permitted).'.'
                );
            }

            $flags[$flagKey] = $trimmed;
        }

        return $flags;
    }
}
