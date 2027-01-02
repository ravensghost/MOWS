<?php

declare(strict_types=1);

namespace App\Filament\Resources\RouteAliases\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class RouteAliasesTable
{
    public static function configure(Table $table): Table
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
}
