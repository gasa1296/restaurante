<?php

namespace App\Providers;

use App\Contracts\Kds\KdsBroadcasterInterface;
use App\Contracts\Printing\PrintDriverInterface;
use App\Services\Billing\FiscalDocumentService;
use App\Services\Billing\PaymentGatewayRegistry;
use App\Services\Billing\Strategies\BinancePayPaymentStrategy;
use App\Services\Billing\Strategies\CardPaymentStrategy;
use App\Services\Billing\Strategies\CasheaPaymentStrategy;
use App\Services\Billing\Strategies\CashEurPaymentStrategy;
use App\Services\Billing\Strategies\CashPaymentStrategy;
use App\Services\Billing\Strategies\CashUsdPaymentStrategy;
use App\Services\Billing\Strategies\PagoMovilPaymentStrategy;
use App\Services\Billing\Strategies\SplitPaymentStrategy;
use App\Services\Billing\Strategies\TransferPaymentStrategy;
use App\Services\Billing\TaxCalculationService;
use App\Services\Currency\ExchangeRateService;
use App\Services\Kds\Broadcasters\NullKdsBroadcaster;
use App\Services\Printing\Drivers\PdfPrintDriver;
use Illuminate\Support\ServiceProvider;

class DomainServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(ExchangeRateService::class);
        $this->app->singleton(TaxCalculationService::class);
        $this->app->singleton(FiscalDocumentService::class);

        $this->app->singleton(
            KdsBroadcasterInterface::class,
            NullKdsBroadcaster::class
        );

        $this->app->singleton(
            PrintDriverInterface::class,
            PdfPrintDriver::class
        );

        $this->app->singleton(PaymentGatewayRegistry::class, function ($app): PaymentGatewayRegistry {
            $currencyService = $app->make(ExchangeRateService::class);

            $registry = new PaymentGatewayRegistry([
                new CashPaymentStrategy,
                new CashUsdPaymentStrategy($currencyService),
                new CashEurPaymentStrategy($currencyService),
                new CardPaymentStrategy,
                new PagoMovilPaymentStrategy,
                new CasheaPaymentStrategy,
                new BinancePayPaymentStrategy,
                new TransferPaymentStrategy,
            ]);

            $registry->register(new SplitPaymentStrategy($registry));

            return $registry;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
