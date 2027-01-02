<?php

declare(strict_types=1);

namespace App\Filament\Resources\Modules\Schemas;

use App\Enums\ModuleRenderMode;
use App\Models\Module;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

final class ModuleForm
{
    public static function configure(Schema $schema): Schema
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
}
