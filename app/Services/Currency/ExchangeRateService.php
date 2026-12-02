<?php

namespace App\Services\Currency;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExchangeRateService
{
    public const BASE_CURRENCY = 'VES';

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

        $latest = ExchangeRate::where('currency', $currency)
            ->latest('fetched_at')
            ->first();

        if ($latest) {
            return (float) $latest->rate;
        }

        // Default baseline fallback if no record is in database yet
        return match ($currency) {
            'USD' => 45.0000,
            'EUR' => 49.0000,
            default => 1.0,
        };
    }

    /**
     * Convert an amount from one currency to another.
     */
    public function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return $amount;
        }

        // Step 1: Convert to base currency (VES)
        $amountInBase = ($from === self::BASE_CURRENCY)
            ? $amount
            : $amount * $this->getRate($from);

        // Step 2: Convert from base currency (VES) to target currency
        if ($to === self::BASE_CURRENCY) {
            return round($amountInBase, 2);
        }

        $targetRate = $this->getRate($to);

        return $targetRate > 0 ? round($amountInBase / $targetRate, 2) : $amountInBase;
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
        return ExchangeRate::create([
            'currency' => strtoupper($currency),
            'rate' => $rate,
            'source' => $source,
            'fetched_at' => now(),
        ]);
    }

    /**
     * Get all active rates formatted for frontend/POS consumption.
     *
     * @return array<string, float>
     */
    public function getAllCurrentRates(): array
    {
        return [
            'VES' => 1.0,
            'USD' => $this->getRate('USD'),
            'EUR' => $this->getRate('EUR'),
        ];
    }

    /**
     * Sync exchange rates from external API / BCV with reliable fallback.
     *
     * @return array<string, float>
     */
    public function syncRates(): array
    {
        $usdRate = 45.5000;
        $eurRate = 49.5000;
        $source = 'BCV (Simulado/Oráculo)';

        try {
            // Attempt to fetch from official or public exchange rate API if online
            $response = Http::timeout(3)->get('https://ve.dolarapi.com/v1/dolares/oficial');
            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['promedio'])) {
                    $usdRate = (float) $data['promedio'];
                    $source = 'BCV API';
                }
            }

            $eurResponse = Http::timeout(3)->get('https://ve.dolarapi.com/v1/euros/oficial');
            if ($eurResponse->successful()) {
                $eurData = $eurResponse->json();
                if (isset($eurData['promedio'])) {
                    $eurRate = (float) $eurData['promedio'];
                }
            }
        } catch (\Throwable $e) {
            Log::info('ExchangeRateService: Usando oráculo local de contingencia para tasas de cambio.', ['error' => $e->getMessage()]);
        }

        // Store USD
        ExchangeRate::create([
            'currency' => 'USD',
            'rate' => $usdRate,
            'source' => $source,
            'fetched_at' => now(),
        ]);

        // Store EUR
        ExchangeRate::create([
            'currency' => 'EUR',
            'rate' => $eurRate,
            'source' => $source,
            'fetched_at' => now(),
        ]);

        return [
            'USD' => $usdRate,
            'EUR' => $eurRate,
        ];
    }
}
