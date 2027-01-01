<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContents;

use App\Filament\Resources\TableOfContents\Pages;
use App\Models\TableOfContent;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament 5 Admin Resource for managing primary and Context Drawer
 * Table of Contents navigation links, hierarchy, Spatie clearance, and ordering.
 */
final class TableOfContentResource extends Resource
{
    protected static ?string $model = TableOfContent::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bars-3-bottom-left';

    protected static ?string $recordTitleAttribute = 'translation_code_key';

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.site_builder');
    }

    public static function getModelLabel(): string
    {
        return __('admin.resources.table_of_content.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.resources.table_of_content.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.sections.navigation_link'))
                ->columns(2)
                ->schema([
                    TextInput::make('translation_code_key')
                        ->label(__('admin.fields.translation_code_key'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('destination_url')
                        ->label(__('admin.fields.destination_url'))
                        ->required()
                        ->maxLength(255),

                    Select::make('parent_entry_id')
                        ->label(__('admin.fields.parent_entry'))
                        ->relationship('parent', 'translation_code_key')
                        ->searchable()
                        ->preload()
                        ->nullable(),

                    Select::make('display_location')
                        ->label(__('admin.fields.display_location'))
                        ->options([
                            'primary' => __('admin.options.primary_nav'),
                            'drawer' => __('admin.options.context_drawer'),
                        ])
                        ->default('primary')
                        ->required(),

                    TextInput::make('group_title')
                        ->label(__('admin.fields.group_title'))
                        ->default('Public')
                        ->required()
                        ->maxLength(100),

                    TextInput::make('group_sort_order')
                        ->label(__('admin.fields.group_sort_order'))
                        ->numeric()
                        ->default(0)
                        ->required(),

                    TextInput::make('entry_sort_order')
                        ->label(__('admin.fields.entry_sort_order'))
                        ->numeric()
                        ->default(10)
                        ->required(),

                    Select::make('window_target')
                        ->label(__('admin.fields.window_target'))
                        ->options([
                            '_self' => __('admin.options.same_window'),
                            '_blank' => __('admin.options.new_tab'),
                        ])
                        ->default('_self')
                        ->required(),
                ]),

            Section::make(__('admin.sections.access_clearance'))
                ->columns(3)
                ->schema([
                    Select::make('access_clearance')
                        ->label(__('admin.fields.access_clearance'))
                        ->options([
                            'public' => __('admin.options.clearance_public'),
                            'guest' => __('admin.options.clearance_guest'),
                            'auth' => __('admin.options.clearance_auth'),
                            'admin' => __('admin.options.clearance_admin'),
                            'super_admin' => __('admin.options.clearance_super_admin'),
                        ])
                        ->default('public')
                        ->required(),

                    TextInput::make('required_permission')
                        ->label(__('admin.fields.required_permission'))
                        ->maxLength(128)
                        ->nullable(),

                    Toggle::make('is_visible')
                        ->label(__('admin.fields.is_visible'))
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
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

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTableOfContents::route('/'),
            'create' => Pages\CreateTableOfContent::route('/create'),
            'edit' => Pages\EditTableOfContent::route('/{record}/edit'),
        ];
    }
}