<?php

namespace App\Filament\Resources\TableOfContentParameters\Pages;

use App\Filament\Resources\TableOfContentParameters\TableOfContentParameterResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTableOfContentParameter extends EditRecord
{
    protected static string $resource = TableOfContentParameterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
