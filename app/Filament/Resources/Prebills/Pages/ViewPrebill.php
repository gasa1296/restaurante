<?php

namespace App\Filament\Resources\Prebills\Pages;

use App\Filament\Resources\Prebills\PrebillResource;
use App\Models\Prebill;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPrebill extends ViewRecord
{
    protected static string $resource = PrebillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print_pdf')
                ->label('Imprimir Precuenta (PDF)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('primary')
                ->url(fn (Prebill $record): string => route('pos.prebills.print', ['prebill' => $record->id, 'format' => 'pdf']))
                ->openUrlInNewTab(),
        ];
    }
}
