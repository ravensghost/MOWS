<?php

declare(strict_types=1);

namespace App\Filament\Resources\Modules\Tables;

use App\Models\Module;
use App\Services\ModuleService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class ModulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('module_title')
                    ->label(__('admin.columns.module_title'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('module_token')
                    ->label(__('admin.columns.module_token'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('render_mode')
                    ->label(__('admin.columns.render_mode'))
                    ->badge(),

                TextColumn::make('updated_at')
                    ->label(__('admin.columns.updated_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([
                Action::make('syncFromDisk')
                    ->label(__('admin.actions.sync_modules'))
                    ->icon('heroicon-o-arrow-path')
                    ->visible(static fn (): bool => (bool) auth()->user()?->can('sync', Module::class))
                    ->action(static function (ModuleService $moduleService): void {
                        $result = $moduleService->syncFromDisk();

                        Notification::make()
                            ->title(__('admin.notifications.modules_synced', ['count' => $result['synced_count']]))
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
