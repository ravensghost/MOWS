<?php

declare(strict_types=1);

namespace App\Filament\Resources\RouteAliases;

use App\Filament\Resources\RouteAliases\Pages;
use App\Filament\Resources\RouteAliases\Schemas\RouteAliasForm;
use App\Filament\Resources\RouteAliases\Tables\RouteAliasesTable;
use App\Models\RouteAlias;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

final class RouteAliasResource extends Resource
{
    protected static ?string $model = RouteAlias::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $recordTitleAttribute = 'alias_path';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.route_alias.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.route_alias.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return RouteAliasForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RouteAliasesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRouteAliases::route('/'),
            'create' => Pages\CreateRouteAlias::route('/create'),
            'edit' => Pages\EditRouteAlias::route('/{record}/edit'),
        ];
    }
}