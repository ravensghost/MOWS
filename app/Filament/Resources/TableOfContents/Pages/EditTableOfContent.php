<?php

namespace App\Filament\Resources\TableOfContents\Pages;

use App\Filament\Resources\TableOfContents\TableOfContentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTableOfContent extends EditRecord
{
    protected static string $resource = TableOfContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
