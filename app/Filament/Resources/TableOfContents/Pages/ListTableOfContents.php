<?php

namespace App\Filament\Resources\TableOfContents\Pages;

use App\Filament\Resources\TableOfContents\TableOfContentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTableOfContents extends ListRecords
{
    protected static string $resource = TableOfContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
