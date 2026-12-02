<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Actions\ImportCatalogJsonAction;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportCatalogJsonAction::templateAction(),
            ImportCatalogJsonAction::exportAction(),
            ImportCatalogJsonAction::make(),
            CreateAction::make(),
        ];
    }
}
