<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from '@/composables/useToast';
import type { ShiftSummary } from '@/types/pos';

const props = defineProps<{
    show: boolean;
    hasOpenShift: boolean;
}>();

const emit = defineEmits<{
    close: [];
}>();

const toast = useToast();

const cashModalTab = ref<'summary' | 'open' | 'movement' | 'close' | 'report'>(
    'summary',
);
const initialCashInput = ref(500);
const openShiftNotes = ref('');
const movementType = ref<'in' | 'out'>('in');
const movementAmount = ref(100);
const movementReason = ref('');
const countedClosingCash = ref(0);
const closeShiftNotes = ref('');
const confirmCloseStep = ref(false);
const shiftReportData = ref<ShiftSummary | null>(null);
const isLoadingShift = ref(false);

watch(
    () => props.show,
    async (isOpen) => {
        if (!isOpen) return;
        confirmCloseStep.value = false;
        if (props.hasOpenShift) {
            await fetchCurrentShiftSummary();
            cashModalTab.value = 'summary';
        } else {
            cashModalTab.value = 'open';
        }
    },
);

async function fetchCurrentShiftSummary() {
    try {
        isLoadingShift.value = true;
        const res = await fetch('/cashier/shift/current', {
            headers: { Accept: 'application/json' },
        });
        const data = (await res.json()) as { shift?: ShiftSummary | null };
        if (data.shift) {
            shiftReportData.value = data.shift;
            countedClosingCash.value = data.shift.expected_cash || 0;
        }
    } catch {
        toast.error('No se pudo consultar el resumen de caja.');
    } finally {
        isLoadingShift.value = false;
    }
}

function submitOpenShift() {
    router.post(
        '/cashier/shift/open',
        {
            initial_amount: initialCashInput.value,
            notes: openShiftNotes.value,
        },
        {
            preserveScroll: true,
            onSuccess: async () => {
                toast.success('Turno de caja abierto exitosamente.');
                await fetchCurrentShiftSummary();
                cashModalTab.value = 'summary';
            },
        },
    );
}

function submitCashMovement() {
    if (!movementReason.value.trim()) {
        toast.warning(
            'Debe ingresar un motivo o justificación para el movimiento.',
        );
        return;
    }

    router.post(
        '/cashier/shift/movement',
        {
            type: movementType.value,
            amount: movementAmount.value,
            reason: movementReason.value.trim(),
        },
        {
            preserveScroll: true,
            onSuccess: async () => {
                toast.success('Movimiento registrado en caja.');
                movementReason.value = '';
                movementAmount.value = 100;
                await fetchCurrentShiftSummary();
                cashModalTab.value = 'summary';
            },
        },
    );
}

function submitCloseShift() {
    if (!confirmCloseStep.value) {
        confirmCloseStep.value = true;
        return;
    }

    router.post(
        '/cashier/shift/close',
        {
            actual_cash: countedClosingCash.value,
            notes: closeShiftNotes.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (shiftReportData.value) {
                    const expected = shiftReportData.value.expected_cash || 0;
                    shiftReportData.value = {
                        ...shiftReportData.value,
                        status: 'closed',
                        closed_at: new Date().toLocaleString(),
                        actual_cash: countedClosingCash.value,
                        difference:
                            Math.round(
                                (countedClosingCash.value - expected) * 100,
                            ) / 100,
                    };
                }
                confirmCloseStep.value = false;
                cashModalTab.value = 'report';
                toast.success('Turno de caja cerrado y arqueado.');
            },
        },
    );
}

function formatMethodLabel(method: string | number): string {
    return String(method).replace(/_/g, ' ');
}

function printCorteZ() {
    window.print();
}
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/80 p-0 backdrop-blur-xs sm:items-center sm:p-4"
    >
        <div
            class="max-h-[92dvh] w-full max-w-2xl overflow-y-auto rounded-t-3xl border border-slate-800 bg-slate-900 p-4 shadow-2xl sm:rounded-2xl sm:p-6"
        >
            <div
                class="flex items-center justify-between border-b border-slate-800 pb-3"
            >
                <div class="flex items-center space-x-2">
                    <span class="text-2xl">💼</span>
                    <div>
                        <h2 class="text-base font-bold text-white sm:text-lg">
                            Gestión Operativa de Caja
                        </h2>
                        <p class="text-xs text-slate-400">
                            Control de Turnos, Arqueos, Movimientos y Corte Z
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    class="cursor-pointer px-2 text-lg text-slate-400 hover:text-white"
                >
                    ✕
                </button>
            </div>

            <div
                class="mt-4 flex gap-1 overflow-x-auto rounded-xl border-b border-slate-800 bg-slate-950 p-1"
            >
                <button
                    v-if="hasOpenShift"
                    type="button"
                    @click="cashModalTab = 'summary'"
                    class="flex-1 shrink-0 cursor-pointer rounded-lg px-2.5 py-2 text-xs font-semibold transition"
                    :class="
                        cashModalTab === 'summary'
                            ? 'bg-amber-500 font-bold text-slate-950'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    📊 Resumen en Vivo
                </button>
                <button
                    v-if="!hasOpenShift"
                    type="button"
                    @click="cashModalTab = 'open'"
                    class="flex-1 shrink-0 cursor-pointer rounded-lg px-2.5 py-2 text-xs font-semibold transition"
                    :class="
                        cashModalTab === 'open'
                            ? 'bg-amber-500 font-bold text-slate-950'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    🔓 Apertura de Turno
                </button>
                <button
                    v-if="hasOpenShift"
                    type="button"
                    @click="cashModalTab = 'movement'"
                    class="flex-1 shrink-0 cursor-pointer rounded-lg px-2.5 py-2 text-xs font-semibold transition"
                    :class="
                        cashModalTab === 'movement'
                            ? 'bg-amber-500 font-bold text-slate-950'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    💸 Entradas / Salidas
                </button>
                <button
                    v-if="hasOpenShift"
                    type="button"
                    @click="
                        cashModalTab = 'close';
                        confirmCloseStep = false;
                    "
                    class="flex-1 shrink-0 cursor-pointer rounded-lg px-2.5 py-2 text-xs font-semibold transition"
                    :class="
                        cashModalTab === 'close'
                            ? 'bg-amber-500 font-bold text-slate-950'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    🔒 Cierre &amp; Arqueo
                </button>
                <button
                    v-if="shiftReportData"
                    type="button"
                    @click="cashModalTab = 'report'"
                    class="flex-1 shrink-0 cursor-pointer rounded-lg px-2.5 py-2 text-xs font-semibold transition"
                    :class="
                        cashModalTab === 'report'
                            ? 'bg-amber-500 font-bold text-slate-950'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    🧾 Corte Z
                </button>
            </div>

            <div
                v-if="isLoadingShift"
                class="py-10 text-center text-xs text-slate-400"
            >
                Cargando resumen de caja...
            </div>

            <div v-else-if="cashModalTab === 'open'" class="mt-4 space-y-4">
                <div
                    class="rounded-xl border border-amber-600/40 bg-amber-950/30 p-4 text-xs text-amber-200"
                >
                    No hay ningún turno de caja abierto en este momento. Ingrese
                    el fondo inicial de efectivo para habilitar el cobro y las
                    operaciones del restaurante.
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Fondo Inicial en Efectivo (Bs.)</label
                    >
                    <input
                        v-model.number="initialCashInput"
                        type="number"
                        min="0"
                        step="10"
                        class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-base font-bold text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Notas / Observaciones de Apertura</label
                    >
                    <input
                        v-model="openShiftNotes"
                        type="text"
                        placeholder="Fondo de caja turno matutino / cajero..."
                        class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
                <button
                    type="button"
                    @click="submitOpenShift"
                    class="w-full cursor-pointer rounded-xl bg-emerald-500 py-3 text-xs font-bold text-slate-950 transition hover:bg-emerald-400"
                >
                    Confirmar Apertura de Caja
                </button>
            </div>

            <div
                v-else-if="cashModalTab === 'summary' && shiftReportData"
                class="mt-4 space-y-4"
            >
                <div
                    class="grid grid-cols-2 gap-2.5 text-center sm:grid-cols-4 sm:gap-3"
                >
                    <div
                        class="rounded-xl border border-slate-800 bg-slate-950 p-3"
                    >
                        <span
                            class="block text-[10px] font-semibold text-slate-400 uppercase"
                            >Fondo Inicial</span
                        >
                        <span class="text-sm font-black text-white"
                            >Bs.
                            {{
                                (shiftReportData.initial_amount || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div
                        class="rounded-xl border border-slate-800 bg-slate-950 p-3"
                    >
                        <span
                            class="block text-[10px] font-semibold text-slate-400 uppercase"
                            >Ventas Efectivo Bs.</span
                        >
                        <span class="text-sm font-black text-emerald-400"
                            >+ Bs.
                            {{
                                (shiftReportData.cash_sales || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div
                        class="rounded-xl border border-slate-800 bg-slate-950 p-3"
                    >
                        <span
                            class="block text-[10px] font-semibold text-slate-400 uppercase"
                            >Mov. Manuales</span
                        >
                        <span class="text-sm font-black text-sky-400">
                            +{{
                                (shiftReportData.manual_entries || 0).toFixed(2)
                            }}
                            / -{{
                                (shiftReportData.manual_exits || 0).toFixed(2)
                            }}
                        </span>
                    </div>
                    <div
                        class="rounded-xl border border-amber-600/60 bg-amber-950/20 p-3"
                    >
                        <span
                            class="block text-[10px] font-semibold text-amber-300 uppercase"
                            >Saldo Esperado Bs.</span
                        >
                        <span class="text-sm font-black text-amber-400"
                            >Bs.
                            {{
                                (shiftReportData.expected_cash || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                </div>

                <div
                    v-if="(shiftReportData.foreign_cash_ves || 0) > 0"
                    class="flex items-center justify-between rounded-xl border border-emerald-800/50 bg-emerald-950/20 px-4 py-2.5 text-xs"
                >
                    <span class="font-semibold text-emerald-300"
                        >Efectivo en Divisas (USD/EUR equiv. Bs., caja
                        separada):</span
                    >
                    <span class="font-black text-emerald-400"
                        >Bs.
                        {{
                            (shiftReportData.foreign_cash_ves || 0).toFixed(2)
                        }}</span
                    >
                </div>

                <div
                    class="rounded-xl border border-slate-800 bg-slate-950 p-4"
                >
                    <h3 class="mb-2 text-xs font-bold text-slate-300 uppercase">
                        Desglose de Cobros por Método (Sin Duplicación)
                    </h3>
                    <div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                        <div
                            v-for="(info, method) in shiftReportData.financials
                                ?.by_method"
                            :key="String(method)"
                            class="flex justify-between border-b border-slate-900 pb-1"
                        >
                            <span class="text-slate-400 capitalize"
                                >{{ formatMethodLabel(method) }}:</span
                            >
                            <span class="font-bold text-white"
                                >Bs. {{ (info.total || 0).toFixed(2) }} ({{
                                    info.count
                                }})</span
                            >
                        </div>
                    </div>
                    <div
                        v-if="
                            shiftReportData.financials?.split_summary &&
                            shiftReportData.financials.split_summary.count > 0
                        "
                        class="mt-2 flex justify-between border-t border-slate-800 pt-2 text-[11px] text-slate-400"
                    >
                        <span
                            >Facturas con Pago Mixto (ya desglosadas
                            arriba):</span
                        >
                        <span class="font-semibold text-slate-200">
                            {{ shiftReportData.financials.split_summary.count }}
                            fac • Bs.
                            {{
                                shiftReportData.financials.split_summary.total.toFixed(
                                    2,
                                )
                            }}
                        </span>
                    </div>
                </div>
            </div>

            <div v-else-if="cashModalTab === 'movement'" class="mt-4 space-y-4">
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        @click="movementType = 'in'"
                        class="cursor-pointer rounded-xl border p-3 text-xs font-bold transition"
                        :class="
                            movementType === 'in'
                                ? 'border-emerald-500 bg-emerald-950/40 text-emerald-300'
                                : 'border-slate-800 bg-slate-950 text-slate-400'
                        "
                    >
                        📥 Entrada de Efectivo (Ingreso)
                    </button>
                    <button
                        type="button"
                        @click="movementType = 'out'"
                        class="cursor-pointer rounded-xl border p-3 text-xs font-bold transition"
                        :class="
                            movementType === 'out'
                                ? 'border-rose-500 bg-rose-950/40 text-rose-300'
                                : 'border-slate-800 bg-slate-950 text-slate-400'
                        "
                    >
                        📤 Salida de Efectivo (Egreso)
                    </button>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Monto (Bs.)</label
                    >
                    <input
                        v-model.number="movementAmount"
                        type="number"
                        min="0.5"
                        step="1"
                        class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-base font-bold text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Motivo / Justificación *</label
                    >
                    <input
                        v-model="movementReason"
                        type="text"
                        required
                        placeholder="Ej: Pago urgente a proveedor de hielo, reposición de sencillo..."
                        class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
                <button
                    type="button"
                    @click="submitCashMovement"
                    class="w-full cursor-pointer rounded-xl bg-amber-500 py-3 text-xs font-bold text-slate-950 transition hover:bg-amber-400"
                >
                    Registrar Movimiento en Caja
                </button>
            </div>

            <div v-else-if="cashModalTab === 'close'" class="mt-4 space-y-4">
                <div
                    class="space-y-2 rounded-xl border border-slate-800 bg-slate-950 p-4"
                >
                    <div class="flex justify-between text-xs text-slate-400">
                        <span>Saldo Teórico Esperado en Caja (Bs.):</span>
                        <span class="font-bold text-amber-400"
                            >Bs.
                            {{
                                (shiftReportData?.expected_cash || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-300"
                            >Conteo Real de Efectivo en Caja (Arqueo Físico)
                            *</label
                        >
                        <input
                            v-model.number="countedClosingCash"
                            type="number"
                            min="0"
                            step="0.5"
                            class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-900 px-4 py-2.5 text-lg font-black text-white focus:border-amber-500 focus:outline-none"
                        />
                    </div>

                    <div
                        class="flex items-center justify-between border-t border-slate-800 pt-2 text-xs"
                    >
                        <span class="font-semibold text-slate-300"
                            >Diferencia / Descuadre:</span
                        >
                        <span
                            class="rounded px-2 py-0.5 text-sm font-black"
                            :class="{
                                'bg-emerald-950 text-emerald-400':
                                    Math.abs(
                                        countedClosingCash -
                                            (shiftReportData?.expected_cash ||
                                                0),
                                    ) < 0.01,
                                'bg-blue-950 text-blue-400':
                                    countedClosingCash >
                                    (shiftReportData?.expected_cash || 0) +
                                        0.01,
                                'bg-rose-950 text-rose-400':
                                    countedClosingCash <
                                    (shiftReportData?.expected_cash || 0) -
                                        0.01,
                            }"
                        >
                            {{
                                countedClosingCash -
                                    (shiftReportData?.expected_cash || 0) >=
                                0
                                    ? '+'
                                    : ''
                            }}
                            Bs.
                            {{
                                (
                                    countedClosingCash -
                                    (shiftReportData?.expected_cash || 0)
                                ).toFixed(2)
                            }}
                            ({{
                                Math.abs(
                                    countedClosingCash -
                                        (shiftReportData?.expected_cash || 0),
                                ) < 0.01
                                    ? 'Cuadrado'
                                    : countedClosingCash >
                                        (shiftReportData?.expected_cash || 0)
                                      ? 'Sobrante'
                                      : 'Faltante'
                            }})
                        </span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Observaciones Finales del Cajero</label
                    >
                    <textarea
                        v-model="closeShiftNotes"
                        rows="2"
                        placeholder="Arqueo verificado, turno sin novedades..."
                        class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                    ></textarea>
                </div>

                <div
                    v-if="confirmCloseStep"
                    class="flex items-center justify-between gap-2 rounded-xl border border-rose-500/60 bg-rose-950/40 p-3 text-xs text-rose-200"
                >
                    <span
                        >Esta acción es irreversible. ¿Confirmas el cierre y
                        arqueo del turno?</span
                    >
                    <button
                        type="button"
                        @click="confirmCloseStep = false"
                        class="cursor-pointer rounded-lg bg-slate-800 px-2.5 py-1 text-[11px] font-bold text-slate-200"
                    >
                        Cancelar
                    </button>
                </div>

                <button
                    type="button"
                    @click="submitCloseShift"
                    class="w-full cursor-pointer rounded-xl bg-rose-600 py-3 text-xs font-bold text-white shadow-lg shadow-rose-600/20 transition hover:bg-rose-500"
                >
                    {{
                        confirmCloseStep
                            ? '✓ Sí, Confirmar Cierre Definitivo y Corte Z'
                            : 'Finalizar Turno y Generar Corte Z'
                    }}
                </button>
            </div>

            <div
                v-else-if="cashModalTab === 'report' && shiftReportData"
                class="mt-4 space-y-3 rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs"
            >
                <div class="border-b border-slate-800 pb-2 text-center">
                    <h3 class="text-sm font-bold text-white">
                        RESTAURANTE PRO - CORTE Z / CIERRE
                    </h3>
                    <p class="text-[10px] text-slate-400">
                        Turno #{{ shiftReportData.shift_id }} | Cajero:
                        {{ shiftReportData.cashier_name }}
                    </p>
                    <p class="text-[10px] text-slate-500">
                        Cierre: {{ shiftReportData.closed_at || 'En curso' }}
                    </p>
                </div>

                <div class="space-y-1">
                    <div class="flex justify-between">
                        <span>Fondo Inicial:</span>
                        <span
                            >Bs.
                            {{
                                (shiftReportData.initial_amount || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between text-emerald-400">
                        <span>Ventas en Efectivo Bs.:</span>
                        <span
                            >+Bs.
                            {{
                                (shiftReportData.cash_sales || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div
                        v-if="(shiftReportData.foreign_cash_ves || 0) > 0"
                        class="flex justify-between text-teal-400"
                    >
                        <span>Efectivo Divisas (Ref. Bs.):</span>
                        <span
                            >Bs.
                            {{
                                (shiftReportData.foreign_cash_ves || 0).toFixed(
                                    2,
                                )
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between text-sky-400">
                        <span>Entradas Manuales:</span>
                        <span
                            >+Bs.
                            {{
                                (shiftReportData.manual_entries || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between text-amber-400">
                        <span>Salidas Manuales:</span>
                        <span
                            >-Bs.
                            {{
                                (shiftReportData.manual_exits || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div
                        class="flex justify-between border-t border-slate-800 pt-1 font-bold text-white"
                    >
                        <span>Total Esperado en Efectivo Bs.:</span>
                        <span
                            >Bs.
                            {{
                                (shiftReportData.expected_cash || 0).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between font-bold text-amber-300">
                        <span>Efectivo Real Contado:</span>
                        <span
                            >Bs.
                            {{
                                (
                                    shiftReportData.actual_cash ??
                                    shiftReportData.expected_cash ??
                                    0
                                ).toFixed(2)
                            }}</span
                        >
                    </div>
                    <div
                        class="flex justify-between font-bold"
                        :class="
                            (shiftReportData.difference ?? 0) >= 0
                                ? 'text-emerald-400'
                                : 'text-rose-400'
                        "
                    >
                        <span>Descuadre / Diferencia:</span>
                        <span
                            >Bs.
                            {{
                                (shiftReportData.difference ?? 0).toFixed(2)
                            }}</span
                        >
                    </div>
                </div>

                <div class="border-t border-slate-800 pt-2 text-[11px]">
                    <span class="mb-1 block font-bold text-slate-300">
                        TOTAL FACTURADO: Bs.
                        {{
                            (
                                shiftReportData.financials?.gross_sales || 0
                            ).toFixed(2)
                        }}
                        ({{ shiftReportData.financials?.total_invoices || 0 }}
                        facturas)
                    </span>
                </div>

                <button
                    type="button"
                    @click="printCorteZ"
                    class="mt-2 w-full cursor-pointer rounded-lg bg-slate-800 py-2 text-xs font-bold text-slate-200 transition hover:bg-slate-700"
                >
                    🖨️ Imprimir Ticket Corte Z
                </button>
            </div>
        </div>
    </div>
</template>
