<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContentParameters;

use App\Filament\Resources\TableOfContentParameters\Pages;
use App\Models\TableOfContentParameter;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing Table of Contents grouping
 * and display parameters (with locked system parameter deletion guards via Policy).
 */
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
        return $schema->components([
            Select::make('parameter_mode')
                ->label(__('admin.fields.parameter_mode'))
                ->options([
                    'group' => __('admin.options.param_group'),
                    'display_location' => __('admin.options.param_display_location'),
                    'access_clearance' => __('admin.options.param_access_clearance'),
                ])
                ->default('group')
                ->required(),

            TextInput::make('parameter_value')
                ->label(__('admin.fields.parameter_value'))
                ->required()
                ->maxLength(100),

            TextInput::make('parameter_title')
                ->label(__('admin.fields.parameter_title'))
                ->required()
                ->maxLength(255),

            TextInput::make('parameter_sort_order')
                ->label(__('admin.fields.sort_order'))
                ->numeric()
                ->default(0)
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('parameter_sort_order')
            ->defaultSort('parameter_sort_order')
            ->columns([
                TextColumn::make('parameter_mode')
                    ->label(__('admin.columns.parameter_mode'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('parameter_value')
                    ->label(__('admin.columns.parameter_value'))
                    ->searchable(),

                TextColumn::make('parameter_title')
                    ->label(__('admin.columns.parameter_title'))
                    ->searchable(),

                TextColumn::make('parameter_sort_order')
                    ->label(__('admin.columns.sort_order'))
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
            'index' => Pages\ListTableOfContentParameters::route('/'),
            'create' => Pages\CreateTableOfContentParameter::route('/create'),
            'edit' => Pages\EditTableOfContentParameter::route('/{record}/edit'),
        ];
    }
}