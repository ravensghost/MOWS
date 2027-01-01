<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books;

use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\MobileNavMode;
use App\Enums\NavOrientation;
use App\Events\SiteBuilderStructureChanged;
use App\Filament\Resources\Books\Pages;
use App\Models\Book;
use App\Rules\SafeRouteSlug;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing database-driven Books,
 * their assigned 12-column Grids, typed layout flags, and JSON settings.
 */
final class BookResource extends Resource
{
    protected static ?string $model = Book::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $recordTitleAttribute = 'book_title';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.book.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.book.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.sections.book_identity'))
                ->columns(2)
                ->schema([
                    TextInput::make('book_title')
                        ->label(__('admin.fields.book_title'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('book_url')
                        ->label(__('admin.fields.book_url'))
                        ->required()
                        ->unique(Book::class, 'book_url', ignoreRecord: true)
                        ->rules([new SafeRouteSlug()])
                        ->maxLength(255),

                    Select::make('grid_id')
                        ->label(__('admin.fields.grid'))
                        ->relationship('grid', 'grid_title')
                        ->searchable()
                        ->preload()
                        ->nullable(),

                    Toggle::make('is_published')
                        ->label(__('admin.fields.is_published'))
                        ->default(true),
                ]),

            Section::make(__('admin.sections.layout_flags'))
                ->columns(3)
                ->schema([
                    Select::make('container_width')
                        ->label(__('admin.fields.container_width'))
                        ->options(ContainerWidth::class)
                        ->default(ContainerWidth::Default)
                        ->required(),

                    Select::make('nav_orientation')
                        ->label(__('admin.fields.nav_orientation'))
                        ->options(NavOrientation::class)
                        ->default(NavOrientation::Horizontal)
                        ->required(),

                    Select::make('dock_edge')
                        ->label(__('admin.fields.dock_edge'))
                        ->options(DockEdge::class)
                        ->default(DockEdge::Left)
                        ->required(),

                    Select::make('mobile_nav_mode')
                        ->label(__('admin.fields.mobile_nav_mode'))
                        ->options(MobileNavMode::class)
                        ->default(MobileNavMode::Drawer)
                        ->required(),

                    Select::make('drawer_button_pos')
                        ->label(__('admin.fields.drawer_button_pos'))
                        ->options(DrawerButtonPosition::class)
                        ->default(DrawerButtonPosition::End)
                        ->required(),

                    Select::make('drawer_open_edge')
                        ->label(__('admin.fields.drawer_open_edge'))
                        ->options(DrawerEdge::class)
                        ->default(DrawerEdge::Right)
                        ->required(),
                ]),

            Section::make(__('admin.sections.access_and_settings'))
                ->schema([
                    KeyValue::make('settings')
                        ->label(__('admin.fields.settings'))
                        ->reorderable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('book_title')
                    ->label(__('admin.columns.book_title'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('book_url')
                    ->label(__('admin.columns.book_url'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grid.grid_title')
                    ->label(__('admin.columns.grid'))
                    ->sortable(),

                TextColumn::make('nav_orientation')
                    ->label(__('admin.columns.nav_orientation'))
                    ->badge(),

                IconColumn::make('is_published')
                    ->label(__('admin.columns.is_published'))
                    ->boolean(),

                TextColumn::make('updated_at')
                    ->label(__('admin.columns.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('clone')
                    ->label(__('admin.actions.clone'))
                    ->icon('heroicon-o-document-duplicate')
                    ->authorize('clone')
                    ->action(static function (Book $record): void {
                        $copy = $record->replicate();
                        $copy->book_title = $record->book_title.' (Copy)';
                        $copy->book_url = rtrim((string) $record->book_url, '/').'-copy-'.time();
                        $copy->is_published = false;
                        $copy->save();

                        SiteBuilderStructureChanged::dispatch('book', 'cloned', $copy->id, null, auth()->user());
                    }),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit' => Pages\EditBook::route('/{record}/edit'),
        ];
    }
}