<?php

declare(strict_types=1);

namespace App\Filament\Resources\Grids;

use App\Filament\Resources\Grids\Pages;
use App\Models\Grid;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing 12-column Grids and their
 * 7-slot GridModule cells with native Repeater ordering.
 */
final class GridResource extends Resource
{
    protected static ?string $model = Grid::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $recordTitleAttribute = 'grid_title';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.grid.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.grid.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.sections.grid_identity'))
                ->schema([
                    TextInput::make('grid_title')
                        ->label(__('admin.fields.grid_title'))
                        ->required()
                        ->unique(Grid::class, 'grid_title', ignoreRecord: true)
                        ->maxLength(255),

                    Textarea::make('grid_synopsis')
                        ->label(__('admin.fields.grid_synopsis'))
                        ->rows(2)
                        ->nullable(),
                ]),

            Section::make(__('admin.sections.grid_cells'))
                ->schema([
                    Repeater::make('gridModules')
                        ->label(__('admin.fields.grid_modules'))
                        ->relationship()
                        ->orderColumn('grid_module_sort_order')
                        ->columns(3)
                        ->schema([
                            TextInput::make('grid_module_title')
                                ->label(__('admin.fields.slot_title'))
                                ->required()
                                ->maxLength(100),

                            TextInput::make('column_span')
                                ->label(__('admin.fields.column_span'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(12)
                                ->default(12)
                                ->required(),

                            TextInput::make('row_span')
                                ->label(__('admin.fields.row_span'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(24)
                                ->default(1)
                                ->required(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('grid_title')
                    ->label(__('admin.columns.grid_title'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grid_modules_count')
                    ->label(__('admin.columns.slots_count'))
                    ->counts('gridModules')
                    ->sortable(),

                TextColumn::make('books_count')
                    ->label(__('admin.columns.books_count'))
                    ->counts('books')
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('admin.columns.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGrids::route('/'),
            'create' => Pages\CreateGrid::route('/create'),
            'edit' => Pages\EditGrid::route('/{record}/edit'),
        ];
    }
}