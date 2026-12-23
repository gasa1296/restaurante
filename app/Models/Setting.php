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

    public const KEY_FISCAL_EMISSION_MODE = 'fiscal_emission_mode';

    public const KEY_ISSUER_IS_SPECIAL_TAXPAYER = 'issuer_is_special_taxpayer';

    public const KEY_CONTROL_NUMBER_RANGE = 'control_number_range';

    public const KEY_AUTHORIZED_PRINTER_NAME = 'authorized_printer_name';

    public const KEY_AUTHORIZED_PRINTER_RIF = 'authorized_printer_rif';

    public const KEY_AUTHORIZED_PRINTER_PROVIDENCE = 'authorized_printer_providence';

    public const KEY_AUTHORIZED_PRINTER_DATE = 'authorized_printer_date';

    public const EMISSION_MODE_FISCAL_MACHINE = 'fiscal_machine';

    public const EMISSION_MODE_AUTHORIZED_PRINTER = 'authorized_printer';

    public const EMISSION_MODE_DIGITAL_PRINTER = 'digital_printer';

    public const KEY_PAGO_MOVIL_BANKS = 'pago_movil_banks';

    public const KEY_CARD_BANKS = 'card_banks';

    public const KEY_TRANSFER_BANKS = 'transfer_banks';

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
     * @return array<string, string>
     */
    public static function availableFiscalEmissionModes(): array
    {
        return [
            self::EMISSION_MODE_FISCAL_MACHINE => 'Máquina Fiscal Homologada (Art. 14 Prov. 0071)',
            self::EMISSION_MODE_AUTHORIZED_PRINTER => 'Formas Libres / Imprenta Autorizada (Art. 13 Prov. 0071)',
            self::EMISSION_MODE_DIGITAL_PRINTER => 'Imprenta Digital Autorizada (Prov. SNAT/2024/000102)',
        ];
    }

    public static function isSpecialTaxpayer(): bool
    {
        return static::getValue(self::KEY_ISSUER_IS_SPECIAL_TAXPAYER, '1') === '1';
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
     * Get the Venezuelan fiscal issuer (restaurant) identification data for fiscal invoices.
     *
     * @return array{
     *     business_name: string,
     *     rif: string,
     *     address: string,
     *     phone: string,
     *     fiscal_machine_serial: string,
     *     seniat_providence: string,
     *     emission_mode: string,
     *     is_special_taxpayer: bool,
     *     control_number_range: string,
     *     authorized_printer_name: string,
     *     authorized_printer_rif: string,
     *     authorized_printer_providence: string,
     *     authorized_printer_date: string
     * }
     */
    public static function getFiscalIssuerData(): array
    {
        $values = static::allValues();
        $emissionMode = $values[self::KEY_FISCAL_EMISSION_MODE] ?? self::EMISSION_MODE_FISCAL_MACHINE;
        if (! array_key_exists($emissionMode, self::availableFiscalEmissionModes())) {
            $emissionMode = self::EMISSION_MODE_FISCAL_MACHINE;
        }

        return [
            'business_name' => $values[self::KEY_ISSUER_BUSINESS_NAME] ?? 'RESTAURANT PRO GOURMET, C.A.',
            'rif' => $values[self::KEY_ISSUER_RIF] ?? 'J-41234567-8',
            'address' => $values[self::KEY_ISSUER_ADDRESS] ?? 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060',
            'phone' => $values[self::KEY_ISSUER_PHONE] ?? '0212-9910000',
            'fiscal_machine_serial' => $values[self::KEY_FISCAL_MACHINE_SERIAL] ?? 'Z1B8094512',
            'seniat_providence' => $values[self::KEY_SENIAT_PROVIDENCE] ?? 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
            'emission_mode' => $emissionMode,
            'is_special_taxpayer' => ($values[self::KEY_ISSUER_IS_SPECIAL_TAXPAYER] ?? '1') === '1',
            'control_number_range' => $values[self::KEY_CONTROL_NUMBER_RANGE] ?? 'Desde el N° 00-00000001 hasta el N° 00-00050000',
            'authorized_printer_name' => $values[self::KEY_AUTHORIZED_PRINTER_NAME] ?? 'IMPRENTA FISCAL AUTORIZADA, C.A.',
            'authorized_printer_rif' => $values[self::KEY_AUTHORIZED_PRINTER_RIF] ?? 'J-30123456-0',
            'authorized_printer_providence' => $values[self::KEY_AUTHORIZED_PRINTER_PROVIDENCE] ?? 'Providencia SNAT/INTI/GRTI/2020/0001 del 15/01/2020',
            'authorized_printer_date' => $values[self::KEY_AUTHORIZED_PRINTER_DATE] ?? '01/01/2026',
        ];
    }

    /**
     * Normalize a bank list: trim whitespace, drop empty entries, and deduplicate case-insensitively.
     *
     * @param  array<int, mixed>  $banks
     * @return list<string>
     */
    public static function normalizeBankList(array $banks): array
    {
        $normalized = [];
        $seen = [];

        foreach ($banks as $bank) {
            if (! is_scalar($bank)) {
                continue;
            }

            $trimmed = trim((string) $bank);
            if ($trimmed === '') {
                continue;
            }

            $key = mb_strtolower($trimmed);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $trimmed;
        }

        return $normalized;
    }

    /**
     * Decode a JSON-stored bank list setting safely.
     *
     * @return list<string>
     */
    protected static function decodeBankList(string $key): array
    {
        $values = static::allValues();
        $raw = $values[$key] ?? '';

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        return static::normalizeBankList(array_values($decoded));
    }

    /**
     * @return list<string>
     */
    public static function getPagoMovilBanks(): array
    {
        return static::decodeBankList(self::KEY_PAGO_MOVIL_BANKS);
    }

    /**
     * @return list<string>
     */
    public static function getCardBanks(): array
    {
        return static::decodeBankList(self::KEY_CARD_BANKS);
    }

    /**
     * @return list<string>
     */
    public static function getTransferBanks(): array
    {
        return static::decodeBankList(self::KEY_TRANSFER_BANKS);
    }

    /**
     * @return array{pago_movil: list<string>, card: list<string>, transfer: list<string>}
     */
    public static function getPaymentBanks(): array
    {
        return [
            'pago_movil' => static::getPagoMovilBanks(),
            'card' => static::getCardBanks(),
            'transfer' => static::getTransferBanks(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function getBanksForMethod(string $method): array
    {
        return match ($method) {
            Invoice::METHOD_PAGO_MOVIL => static::getPagoMovilBanks(),
            Invoice::METHOD_CARD => static::getCardBanks(),
            Invoice::METHOD_TRANSFER => static::getTransferBanks(),
            default => [],
        };
    }

    /**
     * @param  array<int, mixed>  $banks
     */
    public static function setPagoMovilBanks(array $banks): self
    {
        $encoded = json_encode(static::normalizeBankList($banks), JSON_UNESCAPED_UNICODE);

        return static::setValue(
            key: self::KEY_PAGO_MOVIL_BANKS,
            value: $encoded !== false ? $encoded : '[]',
            label: 'Bancos para Pago Móvil',
            group: 'payments',
            description: 'Lista de bancos receptores habilitados para cobros por Pago Móvil.'
        );
    }

    /**
     * @param  array<int, mixed>  $banks
     */
    public static function setCardBanks(array $banks): self
    {
        $encoded = json_encode(static::normalizeBankList($banks), JSON_UNESCAPED_UNICODE);

        return static::setValue(
            key: self::KEY_CARD_BANKS,
            value: $encoded !== false ? $encoded : '[]',
            label: 'Bancos para Punto de Venta / Tarjeta',
            group: 'payments',
            description: 'Lista de bancos receptores habilitados para cobros por Punto de Venta / Tarjeta.'
        );
    }

    /**
     * @param  array<int, mixed>  $banks
     */
    public static function setTransferBanks(array $banks): self
    {
        $encoded = json_encode(static::normalizeBankList($banks), JSON_UNESCAPED_UNICODE);

        return static::setValue(
            key: self::KEY_TRANSFER_BANKS,
            value: $encoded !== false ? $encoded : '[]',
            label: 'Bancos para Transferencia Bancaria',
            group: 'payments',
            description: 'Lista de bancos receptores habilitados para cobros por Transferencia Bancaria.'
        );
    }
}
