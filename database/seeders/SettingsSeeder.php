<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Setting::setValue(
            key: Setting::KEY_INVOICE_PRINT_METHOD,
            value: Setting::PRINT_METHOD_PDF,
            label: 'Método de Impresión de Facturas',
            group: 'printing',
            description: 'Formato de salida para la impresión de facturas y tickets fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_REPORT_PRINT_METHOD,
            value: Setting::PRINT_METHOD_PDF,
            label: 'Método de Impresión de Reportes',
            group: 'printing',
            description: 'Formato de salida para la impresión de reportes operativos y Corte Z.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_BUSINESS_NAME,
            value: 'RESTAURANT PRO GOURMET, C.A.',
            label: 'Razón Social del Emisor',
            group: 'fiscal',
            description: 'Nombre o Razón Social oficial registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_RIF,
            value: 'J-41234567-8',
            label: 'RIF del Emisor',
            group: 'fiscal',
            description: 'Registro Único de Información Fiscal (RIF) del restaurante.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_ADDRESS,
            value: 'Av. Principal de Las Mercedes, Edif. Gourmet, Piso PB, Local 1, Caracas, Distrito Capital - Zona Postal 1060',
            label: 'Domicilio Fiscal del Emisor',
            group: 'fiscal',
            description: 'Dirección del domicilio fiscal registrada ante el SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_PHONE,
            value: '0212-9910000',
            label: 'Teléfono del Emisor',
            group: 'fiscal',
            description: 'Número telefónico de contacto impreso en facturas fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_FISCAL_MACHINE_SERIAL,
            value: 'Z1B8094512',
            label: 'Serial de Máquina Fiscal / Registro Fiscal',
            group: 'fiscal',
            description: 'Serial de máquina fiscal o identificación de imprenta autorizada SENIAT.'
        );

        Setting::setValue(
            key: Setting::KEY_SENIAT_PROVIDENCE,
            value: 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
            label: 'Providencia Administrativa SENIAT',
            group: 'fiscal',
            description: 'Normativa legal de facturación impresa al pie de la factura.'
        );

        Setting::setPagoMovilBanks([]);
        Setting::setCardBanks([]);
        Setting::setTransferBanks([]);
    }
}
