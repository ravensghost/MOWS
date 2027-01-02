<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContentParameters;

use App\Filament\Resources\TableOfContentParameters\Pages;
use App\Filament\Resources\TableOfContentParameters\Schemas\TableOfContentParameterForm;
use App\Filament\Resources\TableOfContentParameters\Tables\TableOfContentParametersTable;
use App\Models\TableOfContentParameter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

final class TableOfContentParameterResource extends Resource
{
    protected static ?string $model = TableOfContentParameter::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $recordTitleAttribute = 'parameter_title';

    protected static ?int $navigationSort = 50;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.table_of_content_parameter.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.table_of_content_parameter.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return TableOfContentParameterForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TableOfContentParametersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTableOfContentParameters::route('/'),
            'create' => Pages\CreateTableOfContentParameter::route('/create'),
            'edit' => Pages\EditTableOfContentParameter::route('/{record}/edit'),
        ];
    }
}