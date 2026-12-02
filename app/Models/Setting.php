<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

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

    public static function getValue(string $key, string $default = self::PRINT_METHOD_PDF): string
    {
        if (! Schema::hasTable('settings')) {
            return $default;
        }

        $setting = static::query()->where('key', $key)->first();

        return $setting ? (string) $setting->value : $default;
    }

    public static function setValue(
        string $key,
        string $value,
        ?string $label = null,
        string $group = 'printing',
        ?string $description = null
    ): self {
        return static::query()->updateOrCreate(
            ['key' => $key],
            array_filter([
                'label' => $label ?? $key,
                'value' => $value,
                'group' => $group,
                'description' => $description,
            ], fn ($v) => $v !== null)
        );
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
        return [
            'business_name' => static::getValue(self::KEY_ISSUER_BUSINESS_NAME, 'RESTAURANT PRO GOURMET, C.A.'),
            'rif' => static::getValue(self::KEY_ISSUER_RIF, 'J-41234567-8'),
            'address' => static::getValue(self::KEY_ISSUER_ADDRESS, 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060'),
            'phone' => static::getValue(self::KEY_ISSUER_PHONE, '0212-9910000'),
            'fiscal_machine_serial' => static::getValue(self::KEY_FISCAL_MACHINE_SERIAL, 'Z1B8094512'),
            'seniat_providence' => static::getValue(self::KEY_SENIAT_PROVIDENCE, 'Providencia Administrativa SENIAT N° SNAT/2011/00071'),
        ];
    }
}
