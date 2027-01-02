<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Schemas;

use App\Enums\ContainerWidth;
use App\Enums\DockEdge;
use App\Enums\DrawerButtonPosition;
use App\Enums\DrawerEdge;
use App\Enums\MobileNavMode;
use App\Enums\NavOrientation;
use App\Models\Book;
use App\Rules\SafeRouteSlug;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class BookForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.sections.book_identity'))
                ->columns(2)
                ->schema([
                    TextInput::make('book_title')
                        ->label(__('admin.fields.book_title'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('book_url')
                        ->label(__('admin.fields.book_url'))
                        ->required()
                        ->unique(Book::class, 'book_url', ignoreRecord: true)
                        ->rules([new SafeRouteSlug()])
                        ->maxLength(255),

                    Select::make('grid_id')
                        ->label(__('admin.fields.grid'))
                        ->relationship('grid', 'grid_title')
                        ->searchable()
                        ->preload()
                        ->nullable(),

                    Toggle::make('is_published')
                        ->label(__('admin.fields.is_published'))
                        ->default(true),
                ]),

            Section::make(__('admin.sections.layout_flags'))
                ->columns(3)
                ->schema([
                    Select::make('container_width')
                        ->label(__('admin.fields.container_width'))
                        ->options(ContainerWidth::class)
                        ->default(ContainerWidth::Default)
                        ->required(),

                    Select::make('nav_orientation')
                        ->label(__('admin.fields.nav_orientation'))
                        ->options(NavOrientation::class)
                        ->default(NavOrientation::Horizontal)
                        ->required(),

                    Select::make('dock_edge')
                        ->label(__('admin.fields.dock_edge'))
                        ->options(DockEdge::class)
                        ->default(DockEdge::Left)
                        ->required(),

                    Select::make('mobile_nav_mode')
                        ->label(__('admin.fields.mobile_nav_mode'))
                        ->options(MobileNavMode::class)
                        ->default(MobileNavMode::Drawer)
                        ->required(),

                    Select::make('drawer_button_pos')
                        ->label(__('admin.fields.drawer_button_pos'))
                        ->options(DrawerButtonPosition::class)
                        ->default(DrawerButtonPosition::End)
                        ->required(),

                    Select::make('drawer_open_edge')
                        ->label(__('admin.fields.drawer_open_edge'))
                        ->options(DrawerEdge::class)
                        ->default(DrawerEdge::Right)
                        ->required(),
                ]),

            Section::make(__('admin.sections.access_and_settings'))
                ->schema([
                    KeyValue::make('settings')
                        ->label(__('admin.fields.settings'))
                        ->reorderable(),
                ]),
        ]);
    }
}