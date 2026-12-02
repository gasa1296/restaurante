<?php

namespace App\Filament\Resources\Prebills\Pages;

use App\Filament\Resources\Prebills\PrebillResource;
use Filament\Resources\Pages\ListRecords;

class ListPrebills extends ListRecords
{
    protected static string $resource = PrebillResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
