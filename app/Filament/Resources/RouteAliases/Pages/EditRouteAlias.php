<?php

namespace App\Filament\Resources\RouteAliases\Pages;

use App\Filament\Resources\RouteAliases\RouteAliasResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRouteAlias extends EditRecord
{
    protected static string $resource = RouteAliasResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
