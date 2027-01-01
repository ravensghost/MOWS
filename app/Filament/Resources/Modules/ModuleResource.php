<?php

declare(strict_types=1);

namespace App\Filament\Resources\Modules;

use App\Enums\ModuleRenderMode;
use App\Filament\Resources\Modules\Pages;
use App\Models\Module;
use App\Services\ModuleService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing discovered Blade and Declarative
 * Grid Modules, syncing @ModuleManifest metadata, and editing default_settings JSON.
 */
final class ModuleResource extends Resource
{
    protected static ?string $model = Module::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $recordTitleAttribute = 'module_title';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.module.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.module.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('module_title')
                ->label(__('admin.fields.module_title'))
                ->required()
                ->maxLength(255),

            TextInput::make('module_token')
                ->label(__('admin.fields.module_token'))
                ->required()
                ->unique(Module::class, 'module_token', ignoreRecord: true)
                ->maxLength(100),

            Select::make('render_mode')
                ->label(__('admin.fields.render_mode'))
                ->options(ModuleRenderMode::class)
                ->default(ModuleRenderMode::Blade)
                ->required(),

            KeyValue::make('default_settings')
                ->label(__('admin.fields.default_settings'))
                ->reorderable(),
        ]);
    }

    public static function table(Table $table): Table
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListModules::route('/'),
            'create' => Pages\CreateModule::route('/create'),
            'edit' => Pages\EditModule::route('/{record}/edit'),
        ];
    }
}