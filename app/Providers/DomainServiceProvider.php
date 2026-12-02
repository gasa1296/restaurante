<?php

namespace App\Providers;

use App\Contracts\Kds\KdsBroadcasterInterface;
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
use App\Services\Kds\Broadcasters\NullKdsBroadcaster;
use Illuminate\Support\ServiceProvider;

class DomainServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(
            KdsBroadcasterInterface::class,
            NullKdsBroadcaster::class
        );

        $this->app->singleton(PaymentGatewayRegistry::class, function ($app) {
            $registry = new PaymentGatewayRegistry([
                new CashPaymentStrategy,
                new CashUsdPaymentStrategy,
                new CashEurPaymentStrategy,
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
