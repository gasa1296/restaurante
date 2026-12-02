<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print_pdf')
                ->label('Imprimir Factura (PDF)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('primary')
                ->url(fn (Invoice $record): string => route('pos.invoices.print', ['invoice' => $record->id, 'format' => 'pdf']))
                ->openUrlInNewTab(),
        ];
    }
}
