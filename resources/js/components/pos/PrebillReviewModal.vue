<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';
import type { ScreenPrebillSummary } from '@/types/pos';

const props = defineProps<{
    show: boolean;
    summary: ScreenPrebillSummary | null;
    canCharge: boolean;
}>();

const emit = defineEmits<{
    close: [];
    proceedToPayment: [];
}>();

const onKeydown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && props.show) {
        emit('close');
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
});

const fmt = (value: number): string =>
    value.toLocaleString('es-VE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
</script>

<template>
    <div
        v-if="show && summary"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/80 p-0 backdrop-blur-xs sm:items-center sm:p-4 print:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="Revisión de consumo en pantalla"
        @click.self="emit('close')"
    >
        <div
            class="flex max-h-[92dvh] w-full max-w-2xl flex-col rounded-t-3xl border border-slate-800 bg-slate-900 p-4 shadow-2xl sm:rounded-2xl sm:p-6"
        >
            <!-- Header -->
            <div
                class="flex items-start justify-between gap-3 border-b border-slate-800 pb-3"
            >
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-base font-black text-white sm:text-lg"
                            >👁️ Revisión de Consumo en Pantalla</span
                        >
                        <span
                            class="rounded border border-amber-500/50 bg-amber-500/20 px-2 py-0.5 text-[10px] font-black text-amber-300 uppercase"
                        >
                            Solo lectura · No imprimible
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-slate-400">
                        Comanda
                        <span class="font-mono text-slate-200">{{
                            summary.order_code
                        }}</span>
                        · {{ summary.table_identifier }} ·
                        {{ summary.generated_at }}
                    </p>
                </div>
                <button
                    type="button"
                    class="cursor-pointer rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-bold text-slate-300 hover:bg-slate-700"
                    aria-label="Cerrar revisión"
                    @click="emit('close')"
                >
                    ✕
                </button>
            </div>

            <!-- Scrollable Content -->
            <div class="mt-4 flex-1 space-y-4 overflow-y-auto pr-1">
                <!-- SENIAT Compliance Notice -->
                <div
                    class="rounded-xl border border-rose-500/40 bg-rose-950/40 p-3 text-xs text-rose-200"
                >
                    <p class="font-black text-rose-300">
                        ⚠️ {{ summary.compliance_reference }}
                    </p>
                    <p class="mt-1 leading-relaxed text-rose-200/90">
                        {{ summary.legal_notice }}
                    </p>
                </div>

                <!-- Metadata -->
                <div
                    class="grid grid-cols-1 gap-2.5 rounded-xl border border-slate-800 bg-slate-950/60 p-3 text-xs sm:grid-cols-2"
                >
                    <div>
                        <span class="block text-[10px] text-slate-400 uppercase"
                            >Cliente</span
                        >
                        <span class="font-bold text-white">{{
                            summary.customer.name
                        }}</span>
                        <span class="ml-1.5 font-mono text-slate-400">{{
                            summary.customer.identification
                        }}</span>
                    </div>
                    <div class="sm:text-right">
                        <span class="block text-[10px] text-slate-400 uppercase"
                            >Consultado por</span
                        >
                        <span class="font-semibold text-slate-200">{{
                            summary.emitted_by
                        }}</span>
                    </div>
                </div>

                <!-- Items -->
                <div class="overflow-x-auto rounded-xl border border-slate-800">
                    <table
                        class="min-w-full divide-y divide-slate-800 text-left text-xs"
                    >
                        <thead
                            class="bg-slate-950 text-[10px] font-bold text-slate-400 uppercase"
                        >
                            <tr>
                                <th class="px-3 py-2">Cant.</th>
                                <th class="px-3 py-2">Descripción</th>
                                <th class="px-3 py-2 text-center">Alíc.</th>
                                <th class="px-3 py-2 text-right">
                                    P. Unit. (IVA Inc.)
                                </th>
                                <th class="px-3 py-2 text-right">
                                    IVA Inc. (Bs.)
                                </th>
                                <th class="px-3 py-2 text-right">
                                    Subtotal (Bs.)
                                </th>
                            </tr>
                        </thead>
                        <tbody
                            class="divide-y divide-slate-800/80 bg-slate-950/40"
                        >
                            <tr v-for="item in summary.items" :key="item.id">
                                <td class="px-3 py-2 font-bold text-white">
                                    {{ item.quantity }}x
                                </td>
                                <td class="px-3 py-2 text-slate-200">
                                    {{ item.name }}
                                </td>
                                <td
                                    class="px-3 py-2 text-center font-mono text-amber-300"
                                >
                                    ({{ item.tax_code }}) {{ item.tax_rate }}%
                                </td>
                                <td
                                    class="px-3 py-2 text-right font-mono text-slate-300"
                                >
                                    Bs. {{ fmt(item.unit_price) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right font-mono text-slate-400"
                                >
                                    Bs. {{ fmt(item.tax) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right font-mono font-bold text-white"
                                >
                                    Bs. {{ fmt(item.subtotal) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tax Breakdown -->
                <div
                    class="space-y-1.5 rounded-xl border border-slate-800 bg-slate-950/70 p-3.5 text-xs"
                >
                    <div class="flex justify-between text-slate-400">
                        <span>Exento / Exonerado (E 0%)</span>
                        <span class="font-mono"
                            >Bs. {{ fmt(summary.exempt_amount) }}</span
                        >
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Base Imponible General (G 16%)</span>
                        <span class="font-mono"
                            >Bs.
                            {{
                                fmt(summary.tax_breakdown.taxable_base_general)
                            }}</span
                        >
                    </div>
                    <div
                        v-if="summary.tax_breakdown.taxable_base_reduced > 0"
                        class="flex justify-between text-slate-400"
                    >
                        <span>Base Imponible Reducida (R 8%)</span>
                        <span class="font-mono"
                            >Bs.
                            {{
                                fmt(summary.tax_breakdown.taxable_base_reduced)
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between text-slate-300">
                        <span>Subtotal (IVA Incluido)</span>
                        <span class="font-mono"
                            >Bs. {{ fmt(summary.subtotal) }}</span
                        >
                    </div>
                    <div class="flex justify-between text-amber-300/90">
                        <span>Del Total corresponde a IVA</span>
                        <span class="font-mono"
                            >Bs. {{ fmt(summary.tax) }}</span
                        >
                    </div>
                    <div
                        v-if="summary.discount > 0"
                        class="flex justify-between text-emerald-300"
                    >
                        <span>Descuento</span>
                        <span class="font-mono"
                            >-Bs. {{ fmt(summary.discount) }}</span
                        >
                    </div>
                    <div
                        v-if="summary.tip > 0"
                        class="flex justify-between text-slate-300"
                    >
                        <span>Servicio / Propina</span>
                        <span class="font-mono"
                            >Bs. {{ fmt(summary.tip) }}</span
                        >
                    </div>
                    <div
                        class="flex items-baseline justify-between border-t border-slate-800 pt-2 text-base font-black text-white"
                    >
                        <span>TOTAL REFERENCIAL (Bs.)</span>
                        <span class="font-mono text-lg text-amber-400"
                            >Bs. {{ fmt(summary.total) }}</span
                        >
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400"
                    >
                        <span>
                            BCV USD ({{ fmt(summary.exchange_rates.USD) }}):
                            <strong class="font-mono text-emerald-400"
                                >${{
                                    fmt(summary.exchange_rates.total_usd)
                                }}</strong
                            >
                        </span>
                        <span>
                            BCV EUR ({{ fmt(summary.exchange_rates.EUR) }}):
                            <strong class="font-mono text-sky-400"
                                >€{{
                                    fmt(summary.exchange_rates.total_eur)
                                }}</strong
                            >
                        </span>
                    </div>
                    <div
                        class="flex justify-between border-t border-slate-800/80 pt-1.5 text-[11px] text-amber-300/90"
                    >
                        <span>IGTF Referencial (3% si paga en Divisas)</span>
                        <span class="font-mono"
                            >Bs. {{ fmt(summary.igtf_amount) }}</span
                        >
                    </div>
                </div>
            </div>

            <!-- Footer (NO Print / NO PDF Button) -->
            <div
                class="mt-4 flex flex-col justify-between gap-2 border-t border-slate-800 pt-3 sm:flex-row sm:items-center"
            >
                <span class="text-[11px] text-slate-400">
                    Para entregar un comprobante con montos debe emitirse la
                    Factura Fiscal.
                </span>
                <div class="flex items-center justify-end gap-2">
                    <button
                        type="button"
                        class="cursor-pointer rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                        @click="emit('close')"
                    >
                        Cerrar
                    </button>
                    <button
                        v-if="canCharge"
                        type="button"
                        class="cursor-pointer rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow transition hover:bg-emerald-500"
                        @click="emit('proceedToPayment')"
                    >
                        💳 Cobrar y Emitir Factura Fiscal
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
