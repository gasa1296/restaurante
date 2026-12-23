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

        Setting::setValue(
            key: Setting::KEY_FISCAL_EMISSION_MODE,
            value: Setting::EMISSION_MODE_FISCAL_MACHINE,
            label: 'Medio de Emisión Fiscal',
            group: 'fiscal',
            description: 'Medio autorizado por el SENIAT para la emisión de facturas fiscales.'
        );

        Setting::setValue(
            key: Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER,
            value: '1',
            label: 'Sujeto Pasivo Especial (IGTF 3%)',
            group: 'fiscal',
            description: 'Indica si el emisor es agente de percepción del IGTF (Providencia SNAT/2022/000013).'
        );

        Setting::setValue(
            key: Setting::KEY_CONTROL_NUMBER_RANGE,
            value: 'Desde el N° 00-00000001 hasta el N° 00-00050000',
            label: 'Rango de Números de Control',
            group: 'fiscal',
            description: 'Rango asignado de números de control (Art. 13 Num. 4 Prov. 0071).'
        );

        Setting::setValue(
            key: Setting::KEY_AUTHORIZED_PRINTER_NAME,
            value: 'IMPRENTA FISCAL AUTORIZADA, C.A.',
            label: 'Razón Social de Imprenta Autorizada',
            group: 'fiscal',
            description: 'Nombre o razón social de la imprenta autorizada o digital (Art. 13 Num. 15 Prov. 0071).'
        );

        Setting::setValue(
            key: Setting::KEY_AUTHORIZED_PRINTER_RIF,
            value: 'J-30123456-0',
            label: 'RIF de Imprenta Autorizada',
            group: 'fiscal',
            description: 'RIF de la imprenta autorizada o digital.'
        );

        Setting::setValue(
            key: Setting::KEY_AUTHORIZED_PRINTER_PROVIDENCE,
            value: 'Providencia SNAT/INTI/GRTI/2020/0001 del 15/01/2020',
            label: 'Providencia de Imprenta Autorizada',
            group: 'fiscal',
            description: 'Nomenclatura y fecha de la providencia que autoriza a la imprenta.'
        );

        Setting::setValue(
            key: Setting::KEY_AUTHORIZED_PRINTER_DATE,
            value: '01/01/2026',
            label: 'Fecha de Elaboración de Imprenta',
            group: 'fiscal',
            description: 'Fecha de elaboración del tiraje en formato DD/MM/AAAA (Art. 13 Num. 16 Prov. 0071).'
        );

        Setting::setPagoMovilBanks([]);
        Setting::setCardBanks([]);
        Setting::setTransferBanks([]);
    }
}
