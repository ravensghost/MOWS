<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Tables;

use App\Events\SiteBuilderStructureChanged;
use App\Models\Book;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class BooksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('book_title')
                    ->label(__('admin.columns.book_title'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('book_url')
                    ->label(__('admin.columns.book_url'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grid.grid_title')
                    ->label(__('admin.columns.grid'))
                    ->sortable(),

                TextColumn::make('nav_orientation')
                    ->label(__('admin.columns.nav_orientation'))
                    ->badge(),

                IconColumn::make('is_published')
                    ->label(__('admin.columns.is_published'))
                    ->boolean(),

                TextColumn::make('updated_at')
                    ->label(__('admin.columns.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('clone')
                    ->label(__('admin.actions.clone'))
                    ->icon('heroicon-o-document-duplicate')
                    ->authorize('clone')
                    ->action(static function (Book $record): void {
                        $copy = $record->replicate();
                        $copy->book_title = $record->book_title.' (Copy)';
                        $copy->book_url = rtrim((string) $record->book_url, '/').'-copy-'.time();
                        $copy->is_published = false;
                        $copy->save();

                        SiteBuilderStructureChanged::dispatch('book', 'cloned', $copy->id, null, auth()->user());
                    }),
                DeleteAction::make(),
            ]);
    }
}
