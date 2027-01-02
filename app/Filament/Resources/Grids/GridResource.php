<?php

declare(strict_types=1);

namespace App\Filament\Resources\Grids;

use App\Filament\Resources\Grids\Pages;
use App\Filament\Resources\Grids\Schemas\GridForm;
use App\Filament\Resources\Grids\Tables\GridsTable;
use App\Models\Grid;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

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
        return GridForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GridsTable::configure($table);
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