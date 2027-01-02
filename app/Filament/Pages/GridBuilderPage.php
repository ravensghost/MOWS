<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\ModuleRenderMode;
use App\Events\SiteBuilderStructureChanged;
use App\Models\Book;
use App\Models\BookModule;
use App\Models\GridModule;
use App\Models\InstalledPack;
use App\Models\Module;
use BackedEnum;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Str;

/**
 * Interactive 12-column Book & Grid Module layout builder managing
 * book_modules slot placements, sort order, visibility, and JSON settings.
 *
 * @property Schema $form
 */
final class GridBuilderPage extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.pages.grid-builder-page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('manage_books') || $user->can('manage_pages'));
    }

    public static function getNavigationGroup(): string
    {
        return __('admin.nav.site_builder');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.pages.grid_builder.nav_label');
    }

    public function getTitle(): string
    {
        return __('admin.pages.grid_builder.title');
    }

    public function mount(): void
    {
        $firstBook = Book::query()->orderBy('book_url')->first();

        $this->loadBookModules($firstBook?->id);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.sections.select_book'))
                    ->schema([
                        Select::make('book_id')
                            ->label(__('admin.fields.book'))
                            ->options(static fn (): array => Book::query()
                                ->orderBy('book_url')
                                ->pluck('book_title', 'id')
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                $this->loadBookModules($state !== null ? (int) $state : null);
                            })
                            ->required(),
                    ]),

                Section::make(__('admin.sections.module_placements'))
                    ->schema([
                        Repeater::make('placements')
                            ->label(__('admin.fields.module_placements'))
                            ->reorderable()
                            ->collapsible()
                            ->columns(3)
                            ->schema([
                                Select::make('module_id')
                                    ->label(__('admin.fields.module'))
                                    ->options(static fn (): array => self::groupedModuleOptions())
                                    ->searchable()
                                    ->required(),

                                Select::make('grid_module_id')
                                    ->label(__('admin.fields.grid_slot'))
                                    ->options(function (): array {
                                        $bookId = (int) ($this->data['book_id'] ?? 0);
                                        $book = $bookId > 0 ? Book::find($bookId) : null;

                                        if (! $book || ! $book->grid_id) {
                                            return [];
                                        }

                                        return GridModule::query()
                                            ->where('grid_id', $book->grid_id)
                                            ->orderBy('grid_module_sort_order')
                                            ->pluck('grid_module_title', 'id')
                                            ->all();
                                    })
                                    ->required(),

                                Toggle::make('is_visible')
                                    ->label(__('admin.fields.is_visible'))
                                    ->default(true),

                                KeyValue::make('settings')
                                    ->label(__('admin.fields.settings'))
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    /**
     * Group available Grid Modules into Core, Packages (sub-grouped by Package name,
     * auto-hidden when empty), and Custom / Declarative Blueprints.
     *
     * @return array<string, array<int, string>>
     */
    public static function groupedModuleOptions(): array
    {
        $modules = Module::query()
            ->orderBy('module_title')
            ->get(['id', 'module_title', 'module_token', 'render_mode', 'default_settings']);

        $packTitles = [];
        if (DbSchema::hasTable('installed_packs')) {
            /** @var array<string, string> $packTitles */
            $packTitles = InstalledPack::query()
                ->where('is_enabled', true)
                ->pluck('pack_title', 'pack_slug')
                ->all();
        }

        $coreGroup = [];
        /** @var array<string, array<int, string>> $packageGroups */
        $packageGroups = [];
        $customGroup = [];

        foreach ($modules as $module) {
            $moduleId = (int) $module->id;
            $title = (string) $module->module_title;
            $token = trim((string) $module->module_token);
            $defaults = $module->default_settings ? $module->default_settings->getArrayCopy() : [];

            if ($module->render_mode === ModuleRenderMode::Declarative) {
                $customGroup[$moduleId] = $title;

                continue;
            }

            // Detect package ownership via explicit metadata or on-disk packs/{slug}/resources/views/modules/
            $packSlug = is_string($defaults['pack_slug'] ?? null) ? trim($defaults['pack_slug']) : '';
            if ($packSlug === '' && $token !== '') {
                foreach (array_keys($packTitles) as $slug) {
                    if (File::exists(base_path("packs/{$slug}/resources/views/modules/{$token}.blade.php"))) {
                        $packSlug = (string) $slug;
                        break;
                    }
                }
            }

            if ($packSlug !== '') {
                $packLabel = $packTitles[$packSlug] ?? Str::headline($packSlug);
                $groupKey = 'Packages — '.$packLabel;
                $packageGroups[$groupKey][$moduleId] = $title;

                continue;
            }

            if ($token !== '' && File::exists(resource_path("views/modules/core/{$token}.blade.php"))) {
                $coreGroup[$moduleId] = $title;

                continue;
            }

            $customGroup[$moduleId] = $title;
        }

        ksort($packageGroups, SORT_NATURAL | SORT_FLAG_CASE);

        $grouped = [];

        if ($coreGroup !== []) {
            $grouped['Core'] = $coreGroup;
        }

        foreach ($packageGroups as $groupLabel => $options) {
            if ($options !== []) {
                $grouped[$groupLabel] = $options;
            }
        }

        if ($customGroup !== []) {
            $grouped['Custom / Declarative Blueprints'] = $customGroup;
        }

        return $grouped;
    }

    public function loadBookModules(?int $bookId): void
    {
        if (! $bookId) {
            $this->form->fill([
                'book_id' => null,
                'placements' => [],
            ]);

            return;
        }

        $placements = BookModule::query()
            ->where('book_id', $bookId)
            ->orderBy('module_sort_order')
            ->get()
            ->map(static fn (BookModule $row): array => [
                'module_id' => $row->module_id,
                'grid_module_id' => $row->grid_module_id,
                'is_visible' => (bool) $row->is_visible,
                'settings' => $row->settings ? $row->settings->getArrayCopy() : [],
            ])
            ->all();

        $this->form->fill([
            'book_id' => $bookId,
            'placements' => $placements,
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $bookId = (int) ($state['book_id'] ?? 0);
        $book = Book::findOrFail($bookId);

        $placements = is_array($state['placements'] ?? null) ? array_values($state['placements']) : [];

        DB::transaction(static function () use ($book, $placements): void {
            BookModule::where('book_id', $book->id)->delete();

            foreach ($placements as $index => $item) {
                BookModule::create([
                    'book_id' => $book->id,
                    'module_id' => (int) $item['module_id'],
                    'grid_module_id' => (int) $item['grid_module_id'],
                    'module_sort_order' => $index,
                    'is_visible' => (bool) ($item['is_visible'] ?? true),
                    'settings' => is_array($item['settings'] ?? null) ? $item['settings'] : [],
                ]);
            }

            $book->touch();
        });

        SiteBuilderStructureChanged::dispatch('grid_builder', 'updated', $book->id, null, auth()->user());

        Notification::make()
            ->title(__('admin.notifications.grid_layout_saved'))
            ->success()
            ->send();
    }
}
