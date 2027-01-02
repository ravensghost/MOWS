<?php

declare(strict_types=1);

namespace App\Filament\Resources\TableOfContents;

use App\Filament\Resources\TableOfContents\Pages;
use App\Filament\Resources\TableOfContents\Schemas\TableOfContentForm;
use App\Filament\Resources\TableOfContents\Tables\TableOfContentsTable;
use App\Models\TableOfContent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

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
        return TableOfContentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TableOfContentsTable::configure($table);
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