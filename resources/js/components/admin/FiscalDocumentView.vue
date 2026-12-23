<script setup lang="ts">
import type { FiscalDocumentDetail } from '@/types/admin';

defineProps<{
    document: FiscalDocumentDetail;
}>();

const fmt = (value: number): string =>
    value.toLocaleString('es-VE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
</script>

<template>
    <div class="space-y-6">
        <!-- Section 1: Issuer & Fiscal Identification -->
        <section
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Identificación del Documento Fiscal y Datos del Emisor (SENIAT -
                Venezuela)
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                {{ document.issuer.seniat_providence }} — Datos del
                contribuyente emisor y numeración de control
            </p>

            <div
                class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span
                        class="block text-[11px] font-semibold text-slate-400"
                    >
                        N° de Factura
                    </span>
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-amber-300"
                    >
                        {{ document.document_number }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >N° de Control Fiscal (SENIAT)</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        {{ document.control_number }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span
                        class="block text-[11px] font-semibold text-slate-400"
                    >
                        Serial Máquina Fiscal / Imprenta
                    </span>
                    <span
                        class="mt-1 block text-sm font-semibold text-slate-200"
                    >
                        {{ document.issuer.fiscal_machine_serial }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Fecha y Hora de Emisión</span
                    >
                    <span
                        class="mt-1 block text-sm font-semibold text-slate-200"
                    >
                        {{
                            document.emitted_date && document.emitted_time
                                ? `${document.emitted_date} · ${document.emitted_time}`
                                : document.created_at_formatted
                        }}
                    </span>
                </div>

                <div
                    v-if="document.issuer.emission_mode_label"
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Medio de Emisión Fiscal</span
                    >
                    <span class="mt-1 block text-xs font-bold text-slate-200">
                        {{ document.issuer.emission_mode_label }}
                    </span>
                </div>

                <div
                    v-if="
                        document.issuer.authorized_printer &&
                        document.issuer.emission_mode !== 'fiscal_machine'
                    "
                    class="rounded-xl border border-amber-500/30 bg-amber-950/15 p-3 sm:col-span-2"
                >
                    <span class="block text-[11px] font-semibold text-amber-300"
                        >Imprenta Autorizada / Digital</span
                    >
                    <span class="mt-1 block text-xs font-bold text-white">
                        {{ document.issuer.authorized_printer.name }} ({{
                            document.issuer.authorized_printer.rif
                        }})
                    </span>
                    <span class="block text-[11px] text-slate-300">
                        {{ document.issuer.authorized_printer.providence }} ·
                        Elab.:
                        {{
                            document.issuer.authorized_printer.elaboration_date
                        }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Razón Social del Emisor</span
                    >
                    <span class="mt-1 block text-sm font-bold text-white">
                        {{ document.issuer.business_name }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >RIF del Emisor</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        {{ document.issuer.rif }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span
                        class="block text-[11px] font-semibold text-slate-400"
                    >
                        Condición de Operación
                    </span>
                    <span class="mt-1 block text-sm font-bold text-slate-200">
                        {{ document.payment_condition }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2 lg:col-span-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Domicilio Fiscal del Emisor</span
                    >
                    <span class="mt-1 block text-xs text-slate-300">
                        {{ document.issuer.address }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span
                        class="block text-[11px] font-semibold text-slate-400"
                    >
                        Comanda Asociada
                    </span>
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        {{ document.order_code }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Section 2: Customer Data -->
        <section
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Datos Fiscales del Adquiriente / Receptor (Cliente)
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                Identificación del cliente receptor del documento
            </p>

            <div
                class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Nombre Completo / Razón Social</span
                    >
                    <span class="mt-1 block text-sm font-bold text-white">
                        {{ document.customer.name }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Cédula / RIF / Pasaporte</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        {{ document.customer.identification }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Teléfono del Cliente</span
                    >
                    <span
                        class="mt-1 block text-sm font-semibold text-slate-200"
                    >
                        {{ document.customer.phone }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2 lg:col-span-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Domicilio Fiscal / Dirección del Cliente</span
                    >
                    <span class="mt-1 block text-xs text-slate-300">
                        {{ document.customer.address }}
                    </span>
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] font-semibold text-slate-400"
                        >Mesa / Ubicación</span
                    >
                    <span
                        class="mt-1 block text-sm font-semibold text-slate-200"
                    >
                        {{ document.table_identifier }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Section 3: Venezuelan Tax Breakdown -->
        <section
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Desglose Tributario Venezolano (LIVA / IGTF — Precios con IVA
                Incluido)
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                Los precios de los productos ya incluyen IVA. Aquí se discrimina
                cuánto del total corresponde a IVA, bases imponibles sin IVA e
                IGTF (3%).
            </p>

            <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Monto Exento (E 0%)</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        Bs. {{ fmt(document.amounts.exempt_amount) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Base Imponible (Sin IVA)</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        Bs. {{ fmt(document.amounts.taxable_base) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Subtotal (IVA Incluido)</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        Bs. {{ fmt(document.amounts.subtotal) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Del Total corresponde a IVA</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-emerald-300"
                    >
                        Bs. {{ fmt(document.amounts.tax) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Descuento / Bonificación</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        Bs. {{ fmt(document.amounts.discount) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Servicio / Propina</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        Bs. {{ fmt(document.amounts.tip) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400">
                        IGTF (3% Pagos en Divisas)
                    </span>
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-amber-300"
                    >
                        Bs. {{ fmt(document.amounts.igtf_amount) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-3"
                >
                    <span class="block text-[11px] font-bold text-amber-300">
                        Total Factura Fiscal
                    </span>
                    <span
                        class="mt-1 block font-mono text-base font-black text-white"
                    >
                        Bs. {{ fmt(document.amounts.total) }}
                    </span>
                </div>
            </div>

            <!-- SENIAT Tax Summary Table -->
            <div
                class="mt-4 overflow-x-auto rounded-xl border border-slate-800"
            >
                <table
                    class="min-w-full divide-y divide-slate-800 text-left text-xs"
                >
                    <thead
                        class="bg-slate-950 text-[11px] font-bold text-slate-400 uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2.5">
                                Concepto Tributario (SENIAT)
                            </th>
                            <th class="px-3 py-2.5 text-center">Alícuota</th>
                            <th class="px-3 py-2.5 text-right">
                                Base Imponible Sin IVA (Bs.)
                            </th>
                            <th class="px-3 py-2.5 text-right">
                                IVA Incluido en el Total (Bs.)
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 bg-slate-950/40">
                        <tr>
                            <td class="px-3 py-2 font-medium text-slate-200">
                                Ventas Exentas o Exoneradas (E)
                            </td>
                            <td
                                class="px-3 py-2 text-center font-mono text-slate-400"
                            >
                                0%
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{ fmt(document.tax_breakdown.exempt_amount) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-500"
                            >
                                Bs. 0,00
                            </td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-medium text-slate-200">
                                Alícuota General IVA (G)
                            </td>
                            <td
                                class="px-3 py-2 text-center font-mono text-slate-400"
                            >
                                16%
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .taxable_base_general,
                                    )
                                }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono font-semibold text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .tax_amount_general,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-medium text-slate-200">
                                Alícuota Reducida IVA (R)
                            </td>
                            <td
                                class="px-3 py-2 text-center font-mono text-slate-400"
                            >
                                8%
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .taxable_base_reduced,
                                    )
                                }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .tax_amount_reduced,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr
                            v-if="
                                (document.tax_breakdown
                                    .taxable_base_additional ?? 0) > 0
                            "
                        >
                            <td class="px-3 py-2 font-medium text-slate-200">
                                Alícuota General + Adicional IVA (A)
                            </td>
                            <td
                                class="px-3 py-2 text-center font-mono text-slate-400"
                            >
                                31%
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .taxable_base_additional ?? 0,
                                    )
                                }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-slate-100"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .tax_amount_additional ?? 0,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr class="bg-emerald-950/30 font-semibold">
                            <td colspan="2" class="px-3 py-2 text-emerald-300">
                                Del Total (Bs.
                                {{ fmt(document.tax_breakdown.total) }})
                                corresponde a Base sin IVA / IVA Incluido:
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-emerald-300"
                            >
                                Bs.
                                {{
                                    fmt(
                                        document.tax_breakdown
                                            .subtotal_without_tax,
                                    )
                                }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-emerald-300"
                            >
                                Bs. {{ fmt(document.tax_breakdown.total_iva) }}
                            </td>
                        </tr>
                        <tr class="bg-amber-950/30">
                            <td class="px-3 py-2 font-medium text-amber-300">
                                IGTF Percibido (3% Pagos en Divisas)
                            </td>
                            <td
                                class="px-3 py-2 text-center font-mono text-amber-400"
                            >
                                3%
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono text-amber-200"
                            >
                                Bs. {{ fmt(document.tax_breakdown.igtf_base) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right font-mono font-semibold text-amber-200"
                            >
                                Bs.
                                {{ fmt(document.tax_breakdown.igtf_amount) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-slate-950 font-semibold text-slate-300">
                        <tr>
                            <td colspan="2" class="px-3 py-2.5">
                                Equivalencia Referencial BCV{{
                                    document.tax_breakdown.rate_date
                                        ? ` (${document.tax_breakdown.rate_date})`
                                        : ''
                                }}
                                (USD: Bs.
                                {{ fmt(document.tax_breakdown.usd_rate) }} |
                                EUR: Bs.
                                {{ fmt(document.tax_breakdown.eur_rate) }})
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono text-emerald-400"
                            >
                                USD ${{ fmt(document.tax_breakdown.total_usd) }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono text-sky-400"
                            >
                                EUR €{{ fmt(document.tax_breakdown.total_eur) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <!-- Section 4: Payment & Reconciliation (Invoices) -->
        <section
            v-if="document.payment"
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Método de Cobro y Conciliación
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                Transacción, pasarela de pago, divisas BCV y turno de caja
            </p>

            <div
                class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
            >
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Método de Pago</span
                    >
                    <span class="mt-1 block text-sm font-bold text-white">
                        {{ document.payment.method_label }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Moneda de Pago</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        {{ document.payment.currency }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Tasa BCV Aplicada</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-emerald-300"
                    >
                        Bs./USD {{ fmt(document.payment.exchange_rate) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >N° Referencia / Folio</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        {{ document.payment.operation_id }}
                    </span>
                </div>
                <div
                    v-if="document.payment.bank"
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Banco Receptor</span
                    >
                    <span class="mt-1 block text-sm font-bold text-amber-300">
                        {{ document.payment.bank }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Monto Recibido</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-white"
                    >
                        Bs. {{ fmt(document.payment.received_amount) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Vuelto / Cambio</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-slate-200"
                    >
                        Bs. {{ fmt(document.payment.change_amount) }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3 sm:col-span-2"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Turno de Caja</span
                    >
                    <span
                        class="mt-1 block text-sm font-semibold text-slate-200"
                    >
                        {{ document.payment.cash_shift_label }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Section 5: Split Payments -->
        <section
            v-if="document.show_split_payments"
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Desglose de Pagos Mixtos
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                Detalle de cada método y monto aplicado para liquidar esta
                factura
            </p>

            <div
                v-if="document.split_payments.length === 0"
                class="mt-3 text-xs text-slate-400 italic"
            >
                No hay desglose de pagos múltiples registrado.
            </div>
            <div
                v-else
                class="mt-4 overflow-x-auto rounded-xl border border-slate-800"
            >
                <table
                    class="min-w-full divide-y divide-slate-800 text-left text-xs"
                >
                    <thead
                        class="bg-slate-950 text-[11px] font-bold text-slate-400 uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2.5">Método de Pago</th>
                            <th class="px-3 py-2.5">Banco</th>
                            <th class="px-3 py-2.5 text-right">
                                Monto Liquidado (Bs.)
                            </th>
                            <th class="px-3 py-2.5 text-center">
                                Referencia / Folio
                            </th>
                            <th class="px-3 py-2.5 text-right">Vuelto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 bg-slate-950/40">
                        <tr
                            v-for="(p, idx) in document.split_payments"
                            :key="idx"
                        >
                            <td class="px-3 py-2.5 font-semibold text-white">
                                {{ p.method_label }}
                            </td>
                            <td class="px-3 py-2.5 text-slate-300">
                                {{ p.bank || '-' }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono font-bold text-white"
                            >
                                Bs. {{ fmt(p.amount) }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-center font-mono text-slate-300"
                            >
                                {{ p.reference }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono text-slate-400"
                            >
                                {{
                                    p.change > 0 ? `Bs. ${fmt(p.change)}` : '-'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Section 6: Line Items -->
        <section
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
        >
            <h2 class="text-sm font-black text-white">
                Detalle de Renglones Facturados (Platillos y Bebidas)
            </h2>
            <p class="mt-0.5 text-xs text-slate-400">
                Listado de ítems con indicador de alícuota fiscal venezolana:
                (G) General 16%, (R) Reducida 8%, (E) Exento 0%
            </p>

            <div
                v-if="document.items.length === 0"
                class="mt-3 text-xs text-slate-400 italic"
            >
                No se registraron ítems desglosados en este documento.
            </div>
            <div
                v-else
                class="mt-4 overflow-x-auto rounded-xl border border-slate-800"
            >
                <table
                    class="min-w-full divide-y divide-slate-800 text-left text-xs"
                >
                    <thead
                        class="bg-slate-950 text-[11px] font-bold text-slate-400 uppercase"
                    >
                        <tr>
                            <th class="px-3 py-2.5">Cant.</th>
                            <th class="px-3 py-2.5">Código</th>
                            <th class="px-3 py-2.5">
                                Descripción del Platillo / Bebida
                            </th>
                            <th class="px-3 py-2.5 text-right">
                                Precio Unit. (IVA Inc.)
                            </th>
                            <th class="px-3 py-2.5 text-center">Alícuota</th>
                            <th class="px-3 py-2.5 text-right">IVA Incluido</th>
                            <th class="px-3 py-2.5 text-right">
                                Total Renglón (IVA Inc.)
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 bg-slate-950/40">
                        <tr
                            v-for="(item, idx) in document.items"
                            :key="idx"
                            class="hover:bg-slate-800/40"
                        >
                            <td class="px-3 py-2.5 font-bold text-white">
                                {{ item.quantity }}x
                            </td>
                            <td class="px-3 py-2.5 font-mono text-slate-400">
                                {{ item.sku }}
                            </td>
                            <td class="px-3 py-2.5 font-medium text-slate-100">
                                {{ item.name }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono text-slate-300"
                            >
                                Bs. {{ fmt(item.unit_price) }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-center font-mono font-semibold text-amber-300"
                            >
                                ({{ item.tax_code }}) {{ item.tax_rate }}%
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono text-slate-400"
                            >
                                Bs. {{ fmt(item.tax) }}
                            </td>
                            <td
                                class="px-3 py-2.5 text-right font-mono font-bold text-white"
                            >
                                Bs. {{ fmt(item.subtotal) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
