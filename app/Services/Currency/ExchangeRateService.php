<?php

namespace App\Services\Currency;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ExchangeRateService
{
    public const BASE_CURRENCY = 'VES';

    public const CACHE_KEY = 'app.exchange_rates.current';

    public const CACHE_TTL_SECONDS = 300;

    public const FALLBACK_USD_RATE = 45.5000;

    public const FALLBACK_EUR_RATE = 49.5000;

    public function getBaseCurrency(): string
    {
        return self::BASE_CURRENCY;
    }

    /**
     * Get latest exchange rate for a given foreign currency against VES.
     */
    public function getRate(string $currency): float
    {
        $currency = strtoupper($currency);

        if ($currency === self::BASE_CURRENCY) {
            return 1.0;
        }

        $rates = $this->getAllCurrentRates();

        if (isset($rates[$currency]) && $rates[$currency] > 0.0) {
            return $rates[$currency];
        }

        return $this->queryLatestRate($currency);
    }

    /**
     * Convert an amount from one currency to another.
     */
    public function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return round($amount, 2);
        }

        $amountInBase = ($from === self::BASE_CURRENCY)
            ? $amount
            : $amount * $this->getRate($from);

        if ($to === self::BASE_CURRENCY) {
            return round($amountInBase, 2);
        }

        $targetRate = $this->getRate($to);

        return $targetRate > 0 ? round($amountInBase / $targetRate, 2) : round($amountInBase, 2);
    }

    /**
     * Convert an amount in base currency (VES) to another currency.
     */
    public function convertFromBase(float $amountInBase, string $to): float
    {
        return $this->convert($amountInBase, self::BASE_CURRENCY, $to);
    }

    /**
     * Convert an amount in foreign currency to base currency (VES).
     */
    public function convertToBase(float $amount, string $from): float
    {
        return $this->convert($amount, $from, self::BASE_CURRENCY);
    }

    /**
     * Manually record or update an exchange rate.
     */
    public function updateRate(string $currency, float $rate, string $source = 'Manual'): ExchangeRate
    {
        if ($rate <= 0.0) {
            throw new InvalidArgumentException("La tasa de cambio para [{$currency}] debe ser mayor a cero.");
        }

        $record = ExchangeRate::create([
            'currency' => strtoupper($currency),
            'rate' => $rate,
            'source' => $source,
            'fetched_at' => now(),
        ]);

        $this->clearCache();

        return $record;
    }

    /**
     * Get all active rates formatted for frontend/POS consumption (cached).
     *
     * @return array<string, float>
     */
    public function getAllCurrentRates(): array
    {
        /** @var array<string, float> $rates */
        $rates = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            return [
                'VES' => 1.0,
                'USD' => $this->queryLatestRate('USD'),
                'EUR' => $this->queryLatestRate('EUR'),
            ];
        });

        return $rates;
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Get the date (DD/MM/YYYY) of the most recent active BCV exchange rate.
     */
    public function getLatestRateDate(): string
    {
        $latest = ExchangeRate::query()
            ->whereIn('currency', ['USD', 'EUR'])
            ->latest('fetched_at')
            ->latest('id')
            ->first();

        if ($latest !== null) {
            return $latest->fetched_at->format('d/m/Y');
        }

        return now()->format('d/m/Y');
    }

    /**
     * Sync exchange rates from external BCV API.
     * NEVER overwrites existing valid database rates with hardcoded fallback values when offline.
     *
     * @return array{USD: float, EUR: float}
     */
    public function syncRates(): array
    {
        $fetchedUsd = null;
        $fetchedEur = null;

        try {
            $response = Http::timeout(3)->get('https://ve.dolarapi.com/v1/dolares/oficial');
            if ($response->successful()) {
                $promedio = (float) ($response->json('promedio') ?? 0);
                if ($promedio > 0.0) {
                    $fetchedUsd = $promedio;
                }
            }
        } catch (Throwable $e) {
            Log::warning('ExchangeRateService: No se pudo obtener tasa USD desde BCV API; se conserva la última tasa vigente.', [
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $eurResponse = Http::timeout(3)->get('https://ve.dolarapi.com/v1/euros/oficial');
            if ($eurResponse->successful()) {
                $promedio = (float) ($eurResponse->json('promedio') ?? 0);
                if ($promedio > 0.0) {
                    $fetchedEur = $promedio;
                }
            }
        } catch (Throwable $e) {
            Log::warning('ExchangeRateService: No se pudo obtener tasa EUR desde BCV API; se conserva la última tasa vigente.', [
                'error' => $e->getMessage(),
            ]);
        }

        $usdRate = $this->persistSyncedOrPreserve('USD', $fetchedUsd, self::FALLBACK_USD_RATE);
        $eurRate = $this->persistSyncedOrPreserve('EUR', $fetchedEur, self::FALLBACK_EUR_RATE);

        $this->clearCache();

        return [
            'USD' => $usdRate,
            'EUR' => $eurRate,
        ];
    }

    protected function persistSyncedOrPreserve(string $currency, ?float $fetchedRate, float $bootstrapFallback): float
    {
        if ($fetchedRate !== null && $fetchedRate > 0.0) {
            ExchangeRate::create([
                'currency' => $currency,
                'rate' => $fetchedRate,
                'source' => 'BCV API',
                'fetched_at' => now(),
            ]);

            return $fetchedRate;
        }

        $existing = ExchangeRate::query()
            ->where('currency', $currency)
            ->latest('fetched_at')
            ->latest('id')
            ->first();

        if ($existing && (float) $existing->rate > 0.0) {
            return (float) $existing->rate;
        }

        // Bootstrap initial seed rate only when the database has zero records for this currency
        ExchangeRate::create([
            'currency' => $currency,
            'rate' => $bootstrapFallback,
            'source' => 'BCV (Contingencia Inicial)',
            'fetched_at' => now(),
        ]);

        return $bootstrapFallback;
    }

    protected function queryLatestRate(string $currency): float
    {
        $latest = ExchangeRate::query()
            ->where('currency', $currency)
            ->latest('fetched_at')
            ->latest('id')
            ->first();

        if ($latest && (float) $latest->rate > 0.0) {
            return (float) $latest->rate;
        }

        return match ($currency) {
            'USD' => self::FALLBACK_USD_RATE,
            'EUR' => self::FALLBACK_EUR_RATE,
            default => 1.0,
        };
    }
}
