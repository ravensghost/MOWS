<?php

declare(strict_types=1);

namespace App\Filament\Resources\RouteAliases\Schemas;

use App\Models\RouteAlias;
use App\Services\RouteAliasService;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

final class RouteAliasForm
{
    public static function configure(Schema $schema): Schema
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
}
