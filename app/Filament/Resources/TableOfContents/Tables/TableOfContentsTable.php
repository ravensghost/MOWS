<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContents\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class TableOfContentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('entry_sort_order')
            ->defaultSort('group_sort_order')
            ->columns([
                TextColumn::make('translation_code_key')
                    ->label(__('admin.columns.translation_code_key'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('destination_url')
                    ->label(__('admin.columns.destination_url'))
                    ->searchable(),

                TextColumn::make('display_location')
                    ->label(__('admin.columns.display_location'))
                    ->badge(),

                TextColumn::make('group_title')
                    ->label(__('admin.columns.group_title'))
                    ->sortable(),

                TextColumn::make('access_clearance')
                    ->label(__('admin.columns.access_clearance'))
                    ->badge(),

                IconColumn::make('is_visible')
                    ->label(__('admin.columns.is_visible'))
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
