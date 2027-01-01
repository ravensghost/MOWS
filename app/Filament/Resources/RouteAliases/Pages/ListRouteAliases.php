<?php

namespace App\Filament\Resources\RouteAliases\Pages;

use App\Filament\Resources\RouteAliases\RouteAliasResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRouteAliases extends ListRecords
{
    protected static string $resource = RouteAliasResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
