<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContentParameters\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class TableOfContentParametersTable
{
    public static function configure(Table $table): Table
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
}
