<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->is_active && $user->can('settings.manage'), 403);

        $issuer = Setting::getFiscalIssuerData();

        return Inertia::render('Admin/Settings/Edit', [
            'settings' => [
                Setting::KEY_INVOICE_PRINT_METHOD => Setting::getInvoicePrintMethod(),
                Setting::KEY_REPORT_PRINT_METHOD => Setting::getReportPrintMethod(),
                Setting::KEY_ISSUER_BUSINESS_NAME => $issuer['business_name'],
                Setting::KEY_ISSUER_RIF => $issuer['rif'],
                Setting::KEY_ISSUER_ADDRESS => $issuer['address'],
                Setting::KEY_ISSUER_PHONE => $issuer['phone'],
                Setting::KEY_FISCAL_MACHINE_SERIAL => $issuer['fiscal_machine_serial'],
                Setting::KEY_SENIAT_PROVIDENCE => $issuer['seniat_providence'],
                Setting::KEY_FISCAL_EMISSION_MODE => $issuer['emission_mode'],
                Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER => $issuer['is_special_taxpayer'],
                Setting::KEY_CONTROL_NUMBER_RANGE => $issuer['control_number_range'],
                Setting::KEY_AUTHORIZED_PRINTER_NAME => $issuer['authorized_printer_name'],
                Setting::KEY_AUTHORIZED_PRINTER_RIF => $issuer['authorized_printer_rif'],
                Setting::KEY_AUTHORIZED_PRINTER_PROVIDENCE => $issuer['authorized_printer_providence'],
                Setting::KEY_AUTHORIZED_PRINTER_DATE => $issuer['authorized_printer_date'],
                Setting::KEY_PAGO_MOVIL_BANKS => Setting::getPagoMovilBanks(),
                Setting::KEY_CARD_BANKS => Setting::getCardBanks(),
                Setting::KEY_TRANSFER_BANKS => Setting::getTransferBanks(),
            ],
            'availablePrintMethods' => Setting::availablePrintMethods(),
            'availableEmissionModes' => Setting::availableFiscalEmissionModes(),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $state = $request->validated();

        Setting::setValue(
            key: Setting::KEY_INVOICE_PRINT_METHOD,
            value: (string) ($state[Setting::KEY_INVOICE_PRINT_METHOD] ?? Setting::PRINT_METHOD_PDF),
            label: 'Método de Impresión de Facturas',
            group: 'printing',
            description: 'Formato de salida para la impresión de facturas y tickets fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_REPORT_PRINT_METHOD,
            value: (string) ($state[Setting::KEY_REPORT_PRINT_METHOD] ?? Setting::PRINT_METHOD_PDF),
            label: 'Método de Impresión de Reportes',
            group: 'printing',
            description: 'Formato de salida para la impresión de reportes operativos y Corte Z.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_BUSINESS_NAME,
            value: (string) ($state[Setting::KEY_ISSUER_BUSINESS_NAME] ?? 'RESTAURANT PRO GOURMET, C.A.'),
            label: 'Razón Social del Emisor',
            group: 'fiscal',
            description: 'Nombre o Razón Social oficial registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_RIF,
            value: (string) ($state[Setting::KEY_ISSUER_RIF] ?? 'J-41234567-8'),
            label: 'RIF del Emisor',
            group: 'fiscal',
            description: 'Registro Único de Información Fiscal (RIF) del restaurante.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_ADDRESS,
            value: (string) ($state[Setting::KEY_ISSUER_ADDRESS] ?? 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060'),
            label: 'Domicilio Fiscal del Emisor',
            group: 'fiscal',
            description: 'Dirección del domicilio fiscal registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_PHONE,
            value: (string) ($state[Setting::KEY_ISSUER_PHONE] ?? '0212-9910000'),
            label: 'Teléfono del Emisor',
            group: 'fiscal',
            description: 'Número telefónico de contacto impreso en facturas fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_FISCAL_MACHINE_SERIAL,
            value: (string) ($state[Setting::KEY_FISCAL_MACHINE_SERIAL] ?? 'Z1B8094512'),
            label: 'Serial de Máquina Fiscal / Registro Fiscal',
            group: 'fiscal',
            description: 'Serial de máquina fiscal o identificación de imprenta autorizada SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_SENIAT_PROVIDENCE,
            value: (string) ($state[Setting::KEY_SENIAT_PROVIDENCE] ?? 'Providencia Administrativa SENIAT N° SNAT/2011/00071'),
            label: 'Providencia Administrativa SENIAT',
            group: 'fiscal',
            description: 'Normativa legal de facturación impresa al pie de la factura.'
        );

        if (array_key_exists(Setting::KEY_FISCAL_EMISSION_MODE, $state) && $state[Setting::KEY_FISCAL_EMISSION_MODE] !== null) {
            Setting::setValue(
                key: Setting::KEY_FISCAL_EMISSION_MODE,
                value: (string) $state[Setting::KEY_FISCAL_EMISSION_MODE],
                label: 'Medio de Emisión Fiscal',
                group: 'fiscal',
                description: 'Medio autorizado por el SENIAT para la emisión de facturas fiscales.'
            );
        }

        if (array_key_exists(Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER, $state)) {
            Setting::setValue(
                key: Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER,
                value: (bool) $state[Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER] ? '1' : '0',
                label: 'Sujeto Pasivo Especial (IGTF 3%)',
                group: 'fiscal',
                description: 'Indica si el emisor es agente de percepción del IGTF (Providencia SNAT/2022/000013).'
            );
        }

        $optionalFiscalFields = [
            Setting::KEY_CONTROL_NUMBER_RANGE => ['Rango de Números de Control', 'Rango asignado de números de control (Art. 13 Num. 4 Prov. 0071).'],
            Setting::KEY_AUTHORIZED_PRINTER_NAME => ['Razón Social de Imprenta Autorizada', 'Nombre o razón social de la imprenta autorizada o digital (Art. 13 Num. 15 Prov. 0071).'],
            Setting::KEY_AUTHORIZED_PRINTER_RIF => ['RIF de Imprenta Autorizada', 'RIF de la imprenta autorizada o digital.'],
            Setting::KEY_AUTHORIZED_PRINTER_PROVIDENCE => ['Providencia de Imprenta Autorizada', 'Nomenclatura y fecha de la providencia que autoriza a la imprenta.'],
            Setting::KEY_AUTHORIZED_PRINTER_DATE => ['Fecha de Elaboración de Imprenta', 'Fecha de elaboración del tiraje en formato DD/MM/AAAA (Art. 13 Num. 16 Prov. 0071).'],
        ];

        foreach ($optionalFiscalFields as $key => [$label, $description]) {
            if (array_key_exists($key, $state) && $state[$key] !== null) {
                Setting::setValue(
                    key: $key,
                    value: trim((string) $state[$key]),
                    label: $label,
                    group: 'fiscal',
                    description: $description
                );
            }
        }

        if (array_key_exists(Setting::KEY_PAGO_MOVIL_BANKS, $state)) {
            /** @var array<int, mixed> $pagoMovilBanks */
            $pagoMovilBanks = is_array($state[Setting::KEY_PAGO_MOVIL_BANKS]) ? $state[Setting::KEY_PAGO_MOVIL_BANKS] : [];
            Setting::setPagoMovilBanks($pagoMovilBanks);
        }

        if (array_key_exists(Setting::KEY_CARD_BANKS, $state)) {
            /** @var array<int, mixed> $cardBanks */
            $cardBanks = is_array($state[Setting::KEY_CARD_BANKS]) ? $state[Setting::KEY_CARD_BANKS] : [];
            Setting::setCardBanks($cardBanks);
        }

        if (array_key_exists(Setting::KEY_TRANSFER_BANKS, $state)) {
            /** @var array<int, mixed> $transferBanks */
            $transferBanks = is_array($state[Setting::KEY_TRANSFER_BANKS]) ? $state[Setting::KEY_TRANSFER_BANKS] : [];
            Setting::setTransferBanks($transferBanks);
        }

        return back()->with('success', 'Configuraciones actualizadas correctamente.');
    }
}
