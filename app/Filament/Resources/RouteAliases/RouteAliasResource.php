<?php

declare(strict_types=1);

namespace App\Filament\Resources\RouteAliases;

use App\Filament\Resources\RouteAliases\Pages;
use App\Models\RouteAlias;
use App\Services\RouteAliasService;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing thematic route masking aliases
 * with reserved-prefix validation and automatic RouteAliasObserver cache flushing.
 */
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
        $reservedGuard = static function (): Closure {
            return static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && app(RouteAliasService::class)->isReservedPath($value)) {
                    $fail(__('admin.validation.reserved_route_path'));
                }
            };
        };

        return $schema->components([
            TextInput::make('canonical_path')
                ->label(__('admin.fields.canonical_path'))
                ->placeholder('/volumes')
                ->required()
                ->rules([$reservedGuard()])
                ->maxLength(255),

            TextInput::make('alias_path')
                ->label(__('admin.fields.alias_path'))
                ->placeholder('/missions')
                ->required()
                ->unique(RouteAlias::class, 'alias_path', ignoreRecord: true)
                ->rules([$reservedGuard()])
                ->maxLength(255),

            Toggle::make('is_redirect_canonical')
                ->label(__('admin.fields.is_redirect_canonical'))
                ->default(true),

            Toggle::make('is_active')
                ->label(__('admin.fields.is_active'))
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('canonical_path')
                    ->label(__('admin.columns.canonical_path'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('alias_path')
                    ->label(__('admin.columns.alias_path'))
                    ->searchable()
                    ->sortable(),

                IconColumn::make('is_redirect_canonical')
                    ->label(__('admin.columns.is_redirect_canonical'))
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label(__('admin.columns.is_active'))
                    ->boolean(),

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
            'index' => Pages\ListRouteAliases::route('/'),
            'create' => Pages\CreateRouteAlias::route('/create'),
            'edit' => Pages\EditRouteAlias::route('/{record}/edit'),
        ];
    }
}