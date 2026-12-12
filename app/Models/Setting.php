<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $key
 * @property string $label
 * @property string $value
 * @property string $group
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'label', 'value', 'group', 'description'])]
class Setting extends Model
{
    public const CACHE_KEY = 'app.settings.all';

    public const KEY_INVOICE_PRINT_METHOD = 'invoice_print_method';

    public const KEY_REPORT_PRINT_METHOD = 'report_print_method';

    public const KEY_ISSUER_BUSINESS_NAME = 'issuer_business_name';

    public const KEY_ISSUER_RIF = 'issuer_rif';

    public const KEY_ISSUER_ADDRESS = 'issuer_address';

    public const KEY_ISSUER_PHONE = 'issuer_phone';

    public const KEY_FISCAL_MACHINE_SERIAL = 'fiscal_machine_serial';

    public const KEY_SENIAT_PROVIDENCE = 'seniat_providence';

    public const PRINT_METHOD_PDF = 'pdf';

    /**
     * @return array<string, string>
     */
    public static function availablePrintMethods(): array
    {
        return [
            self::PRINT_METHOD_PDF => 'PDF',
        ];
    }

    /**
     * Load all key-value settings from cache (single query on cache miss).
     *
     * @return array<string, string>
     */
    public static function allValues(): array
    {
        try {
            /** @var array<string, string> $cached */
            $cached = Cache::rememberForever(self::CACHE_KEY, function (): array {
                return static::query()
                    ->pluck('value', 'key')
                    ->map(fn ($v): string => (string) $v)
                    ->all();
            });

            return $cached;
        } catch (QueryException) {
            return [];
        }
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function getValue(string $key, string $default = self::PRINT_METHOD_PDF): string
    {
        $values = static::allValues();

        return $values[$key] ?? $default;
    }

    public static function setValue(
        string $key,
        string $value,
        ?string $label = null,
        string $group = 'printing',
        ?string $description = null
    ): self {
        $setting = static::query()->updateOrCreate(
            ['key' => $key],
            array_filter([
                'label' => $label ?? $key,
                'value' => $value,
                'group' => $group,
                'description' => $description,
            ], fn ($v) => $v !== null)
        );

        static::clearCache();

        return $setting;
    }

    public static function getInvoicePrintMethod(): string
    {
        return static::getValue(self::KEY_INVOICE_PRINT_METHOD, self::PRINT_METHOD_PDF);
    }

    public static function getReportPrintMethod(): string
    {
        return static::getValue(self::KEY_REPORT_PRINT_METHOD, self::PRINT_METHOD_PDF);
    }

    /**
     * Get the Venezuelan fiscal issuer (restaurant) identification data for invoices and prebills.
     *
     * @return array{business_name: string, rif: string, address: string, phone: string, fiscal_machine_serial: string, seniat_providence: string}
     */
    public static function getFiscalIssuerData(): array
    {
        $values = static::allValues();

        return [
            'business_name' => $values[self::KEY_ISSUER_BUSINESS_NAME] ?? 'RESTAURANT PRO GOURMET, C.A.',
            'rif' => $values[self::KEY_ISSUER_RIF] ?? 'J-41234567-8',
            'address' => $values[self::KEY_ISSUER_ADDRESS] ?? 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060',
            'phone' => $values[self::KEY_ISSUER_PHONE] ?? '0212-9910000',
            'fiscal_machine_serial' => $values[self::KEY_FISCAL_MACHINE_SERIAL] ?? 'Z1B8094512',
            'seniat_providence' => $values[self::KEY_SENIAT_PROVIDENCE] ?? 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
        ];
    }
}
