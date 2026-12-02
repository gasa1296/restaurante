<?php

namespace App\Console\Commands;

use App\Services\Currency\ExchangeRateService;
use Illuminate\Console\Command;

class SyncExchangeRatesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'currency:sync-rates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincronizar las tasas de cambio oficiales (USD y EUR vs VES) cada 6 horas';

    /**
     * Execute the console command.
     */
    public function handle(ExchangeRateService $service): int
    {
        $this->info('Sincronizando tasas de cambio oficiales...');

        $rates = $service->syncRates();

        $this->table(
            ['Moneda', 'Tasa en Bolívares (VES)'],
            [
                ['USD ($)', number_format($rates['USD'], 4)],
                ['EUR (€)', number_format($rates['EUR'], 4)],
            ]
        );

        $this->info('Tasas de cambio actualizadas correctamente.');

        return Command::SUCCESS;
    }
}
