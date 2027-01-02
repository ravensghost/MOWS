<?php

declare(strict_types=1);

namespace App\Filament\Resources\Grids\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class GridsTable
{
    public static function configure(Table $table): Table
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
}
