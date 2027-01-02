<?php

declare(strict_types=1);

namespace App\Filament\Resources\Grids\Schemas;

use App\Models\Grid;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class GridForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.sections.grid_identity'))
                ->schema([
                    TextInput::make('grid_title')
                        ->label(__('admin.fields.grid_title'))
                        ->required()
                        ->unique(Grid::class, 'grid_title', ignoreRecord: true)
                        ->maxLength(255),

                    Textarea::make('grid_synopsis')
                        ->label(__('admin.fields.grid_synopsis'))
                        ->rows(2)
                        ->nullable(),
                ]),

            Section::make(__('admin.sections.grid_cells'))
                ->schema([
                    Repeater::make('gridModules')
                        ->label(__('admin.fields.grid_modules'))
                        ->relationship()
                        ->orderColumn('grid_module_sort_order')
                        ->columns(3)
                        ->schema([
                            TextInput::make('grid_module_title')
                                ->label(__('admin.fields.slot_title'))
                                ->required()
                                ->maxLength(100),

                            TextInput::make('column_span')
                                ->label(__('admin.fields.column_span'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(12)
                                ->default(12)
                                ->required(),

                            TextInput::make('row_span')
                                ->label(__('admin.fields.row_span'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(24)
                                ->default(1)
                                ->required(),
                        ]),
                ]),
        ]);
    }
}
