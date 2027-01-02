<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContentParameters\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

final class TableOfContentParameterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('parameter_mode')
                ->label(__('admin.fields.parameter_mode'))
                ->options([
                    'group' => __('admin.options.param_group'),
                    'display_location' => __('admin.options.param_display_location'),
                    'access_clearance' => __('admin.options.param_access_clearance'),
                ])
                ->default('group')
                ->required(),

            TextInput::make('parameter_value')
                ->label(__('admin.fields.parameter_value'))
                ->required()
                ->maxLength(100),

            TextInput::make('parameter_title')
                ->label(__('admin.fields.parameter_title'))
                ->required()
                ->maxLength(255),

            TextInput::make('parameter_sort_order')
                ->label(__('admin.fields.sort_order'))
                ->numeric()
                ->default(0)
                ->required(),
        ]);
    }
}
