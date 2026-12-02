<?php

namespace App\Filament\Resources\ExchangeRates\Pages;

use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use App\Services\Currency\ExchangeRateService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListExchangeRates extends ListRecords
{
    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Sincronizar Tasas Oficiales')
                ->icon('heroicon-m-arrow-path')
                ->action(function (ExchangeRateService $service) {
                    $rates = $service->syncRates();

                    Notification::make()
                        ->title('Tasas de cambio actualizadas')
                        ->body("USD: {$rates['USD']} VES | EUR: {$rates['EUR']} VES")
                        ->success()
                        ->send();
                }),
        ];
    }
}
