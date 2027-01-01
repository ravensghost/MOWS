<?php

namespace App\Filament\Resources\TableOfContentParameters\Pages;

use App\Filament\Resources\TableOfContentParameters\TableOfContentParameterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTableOfContentParameters extends ListRecords
{
    protected static string $resource = TableOfContentParameterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
