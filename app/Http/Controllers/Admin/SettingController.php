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
                Setting::KEY_PAGO_MOVIL_BANKS => Setting::getPagoMovilBanks(),
                Setting::KEY_CARD_BANKS => Setting::getCardBanks(),
                Setting::KEY_TRANSFER_BANKS => Setting::getTransferBanks(),
            ],
            'availablePrintMethods' => Setting::availablePrintMethods(),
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
