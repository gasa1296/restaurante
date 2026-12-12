<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    extractIncludedTax,
    type ActiveOrder,
    type DiningTable,
    type PosAuthUser,
    type PrintDocument,
    type TableItem,
} from '@/types/pos';

const props = defineProps<{
    activeTable: DiningTable | null;
    activeOrder: ActiveOrder | null;
    usdRate: number;
    eurRate: number;
    authUser: PosAuthUser;
    invoicePrintMethod: string;
    mobileActiveSection: 'tables' | 'catalog' | 'order';
}>();

const emit = defineEmits<{
    switchToTables: [];
    reprintPrebill: [doc: PrintDocument];
    deliverItem: [item: TableItem];
    deliverAllReady: [];
    removeItem: [item: TableItem];
    dispatchToKitchen: [];
    printPrebill: [];
    openPayment: [];
}>();

const confirmingRemoveId = ref<number | null>(null);

const readyItems = computed(
    () =>
        props.activeOrder?.items.filter((i) => i.kds_status === 'ready') || [],
);

const activeOrderTotalUsd = computed(() => {
    if (!props.activeOrder) return 0;
    return Math.round((props.activeOrder.total / props.usdRate) * 100) / 100;
});

const activeOrderTotalEur = computed(() => {
    if (!props.activeOrder) return 0;
    return Math.round((props.activeOrder.total / props.eurRate) * 100) / 100;
});

const activeOrderExemptAmount = computed(() => {
    if (!props.activeOrder) return 0;
    return (
        Math.round(
            props.activeOrder.items
                .filter((item) => (item.tax_rate ?? 16) <= 0)
                .reduce((sum, item) => sum + item.subtotal, 0) * 100,
        ) / 100
    );
});

const activeOrderTaxableBase = computed(() => {
    if (!props.activeOrder) return 0;
    return (
        Math.round(
            props.activeOrder.items
                .filter((item) => (item.tax_rate ?? 16) > 0)
                .reduce((sum, item) => {
                    const rate = item.tax_rate ?? 16;
                    const extracted = extractIncludedTax(item.subtotal, rate);
                    const itemTax = item.tax ?? extracted.tax;
                    return sum + Math.max(0, item.subtotal - itemTax);
                }, 0) * 100,
        ) / 100
    );
});

function itemDisplayTax(item: TableItem): number {
    if (item.tax !== undefined) return item.tax;
    return extractIncludedTax(item.subtotal, item.tax_rate ?? 16).tax;
}

function canRemoveItem(item: TableItem): boolean {
    return (
        item.kds_status === 'pending' ||
        Boolean(props.authUser.can_modify_sent_order)
    );
}

function requestRemove(item: TableItem) {
    if (confirmingRemoveId.value === item.id) {
        confirmingRemoveId.value = null;
        emit('removeItem', item);
    } else {
        confirmingRemoveId.value = item.id;
    }
}
</script>

<template>
    <aside
        class="flex w-full shrink-0 flex-col bg-slate-950 pb-16 shadow-2xl lg:w-88 lg:pb-0 xl:w-96"
        :class="mobileActiveSection === 'order' ? 'flex' : 'hidden lg:flex'"
    >
        <div class="border-b border-slate-800 bg-slate-900/40 p-3.5 sm:p-4">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="text-lg font-black text-amber-400">{{
                        activeTable?.identifier || 'Sin Mesa'
                    }}</span>
                    <span
                        v-if="activeOrder"
                        class="rounded-lg bg-slate-800 px-2 py-0.5 font-mono text-xs text-slate-300"
                    >
                        {{ activeOrder.code }}
                    </span>
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        v-if="
                            activeOrder?.has_prebill &&
                            activeOrder.latest_prebill
                        "
                        type="button"
                        @click="
                            emit('reprintPrebill', {
                                type: 'prebill',
                                id: activeOrder.latest_prebill.id,
                                code: activeOrder.latest_prebill.code,
                                method: invoicePrintMethod || 'pdf',
                                url:
                                    activeOrder.latest_prebill.print_url ||
                                    `/pos/prebills/${activeOrder.latest_prebill.id}/print`,
                            })
                        "
                        class="cursor-pointer rounded-lg border border-blue-700 bg-blue-900/80 px-2.5 py-1 text-[11px] font-bold text-blue-200 transition hover:bg-blue-800"
                        :title="`Ver / Reimprimir Precuenta #${activeOrder.latest_prebill.id}: ${activeOrder.latest_prebill.code}`"
                    >
                        🧾 Precuenta #{{ activeOrder.latest_prebill.id }}
                    </button>
                    <span
                        v-if="activeOrder"
                        class="rounded-lg border border-amber-700/50 bg-amber-900/80 px-2 py-0.5 text-[11px] font-bold text-amber-300 uppercase"
                    >
                        Activa
                    </span>
                </div>
            </div>
            <div
                v-if="activeOrder"
                class="mt-2 flex items-center justify-between text-xs text-slate-400"
            >
                <span
                    >👤 Mesero:
                    <strong class="text-slate-200">{{
                        activeOrder.waiter_name
                    }}</strong></span
                >
                <span class="max-w-[170px] truncate"
                    >🧾
                    {{ activeOrder.customer_name || 'Consumidor Final' }}</span
                >
            </div>

            <div
                v-if="readyItems.length > 0"
                class="mt-3 flex animate-pulse items-center justify-between gap-2 rounded-xl border border-emerald-500/70 bg-emerald-950/90 p-2.5"
            >
                <div
                    class="flex items-center gap-2 text-xs font-bold text-emerald-300"
                >
                    <span>🔔</span>
                    <span>{{ readyItems.length }} platillo(s) listo(s)</span>
                </div>
                <button
                    type="button"
                    @click="emit('deliverAllReady')"
                    class="cursor-pointer rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-black text-slate-950 shadow transition hover:bg-emerald-400"
                >
                    ✓ Entregar Todos
                </button>
            </div>
        </div>

        <div class="flex-1 space-y-2.5 overflow-y-auto p-3.5 sm:p-4">
            <div
                v-if="!activeOrder"
                class="flex h-full flex-col items-center justify-center p-6 text-center text-slate-500"
            >
                <span class="mb-2 text-4xl">📋</span>
                <p class="text-sm font-semibold text-slate-300">
                    Selecciona o abre una mesa para iniciar la comanda.
                </p>
                <button
                    type="button"
                    @click="emit('switchToTables')"
                    class="mt-4 cursor-pointer rounded-xl bg-amber-500 px-4 py-2 text-xs font-black text-slate-950 shadow lg:hidden"
                >
                    🪑 Ir al Plano de Mesas
                </button>
            </div>

            <div
                v-for="item in activeOrder?.items"
                :key="item.id"
                class="flex items-center justify-between gap-2 rounded-xl border border-slate-800/90 bg-slate-900/70 p-3 text-xs transition"
                :class="
                    item.kds_status === 'ready'
                        ? 'bg-emerald-950/30 ring-2 ring-emerald-500/70'
                        : ''
                "
            >
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex items-center justify-center rounded-lg border border-amber-500/40 bg-amber-500/20 px-2 py-0.5 text-xs font-black text-amber-300"
                        >
                            {{ item.quantity }}x
                        </span>
                        <span
                            class="truncate text-sm font-bold text-slate-100"
                            >{{ item.product_name }}</span
                        >
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <span
                            class="rounded-md px-2 py-0.5 text-[10px] font-bold uppercase"
                            :class="{
                                'bg-slate-800 text-slate-400':
                                    item.kds_status === 'pending',
                                'border border-sky-800/50 bg-sky-950 text-sky-300':
                                    item.kds_status === 'in_preparation',
                                'animate-pulse bg-emerald-900 font-extrabold text-emerald-200':
                                    item.kds_status === 'ready',
                                'bg-teal-950 font-bold text-teal-300':
                                    item.kds_status === 'delivered',
                            }"
                        >
                            {{
                                item.kds_status === 'ready'
                                    ? '🔔 LISTO PARA SERVIR'
                                    : item.kds_status === 'delivered'
                                      ? '✓ ENTREGADO'
                                      : item.kds_status === 'in_preparation'
                                        ? '🔥 PREPARANDO'
                                        : '⏳ PENDIENTE'
                            }}
                        </span>
                        <span
                            v-if="item.modifiers?.notes"
                            class="text-[11px] text-amber-300/90 italic"
                        >
                            "{{ item.modifiers.notes }}"
                        </span>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 text-right">
                    <div>
                        <span class="block text-sm font-black text-white"
                            >Bs. {{ item.subtotal.toFixed(2) }}</span
                        >
                        <span
                            class="block text-[10px] font-semibold text-emerald-400"
                        >
                            ${{ (item.subtotal / usdRate).toFixed(2) }} | €{{
                                (item.subtotal / eurRate).toFixed(2)
                            }}
                        </span>
                        <span
                            v-if="item.tax_rate !== undefined"
                            class="block text-[9px] text-amber-300/80"
                        >
                            IVA {{ item.tax_rate }}%: Bs.
                            {{ itemDisplayTax(item).toFixed(2) }}
                        </span>
                    </div>

                    <button
                        v-if="item.kds_status === 'ready'"
                        type="button"
                        @click="emit('deliverItem', item)"
                        class="flex cursor-pointer items-center gap-1 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white shadow transition hover:bg-emerald-500"
                        title="Marcar como entregado al comensal"
                    >
                        <span>✓ Entregar</span>
                    </button>

                    <div
                        v-if="canRemoveItem(item)"
                        class="flex items-center gap-1"
                    >
                        <button
                            v-if="confirmingRemoveId === item.id"
                            type="button"
                            @click="confirmingRemoveId = null"
                            class="h-8 cursor-pointer rounded-lg bg-slate-800 px-2 text-[10px] font-bold text-slate-300 hover:bg-slate-700"
                        >
                            No
                        </button>
                        <button
                            type="button"
                            @click="requestRemove(item)"
                            class="flex h-8 cursor-pointer items-center justify-center rounded-lg border font-bold transition"
                            :class="
                                confirmingRemoveId === item.id
                                    ? 'border-rose-500 bg-rose-600 px-2 text-[10px] text-white'
                                    : 'w-8 border-rose-800/50 bg-rose-950/60 text-rose-400 hover:bg-rose-900 hover:text-rose-200'
                            "
                            :title="
                                confirmingRemoveId === item.id
                                    ? 'Confirmar eliminación'
                                    : 'Eliminar ítem'
                            "
                        >
                            {{
                                confirmingRemoveId === item.id
                                    ? '¿Borrar?'
                                    : '✕'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="activeOrder"
            class="space-y-3 border-t border-slate-800 bg-slate-900/95 p-3.5 sm:p-4"
        >
            <div class="space-y-1 text-xs">
                <div
                    v-if="activeOrderExemptAmount > 0"
                    class="flex justify-between text-slate-400"
                >
                    <span>Exento (E 0%)</span>
                    <span>Bs. {{ activeOrderExemptAmount.toFixed(2) }}</span>
                </div>
                <div class="flex justify-between text-slate-400">
                    <span>Base Imponible (Sin IVA)</span>
                    <span>Bs. {{ activeOrderTaxableBase.toFixed(2) }}</span>
                </div>
                <div class="flex justify-between text-slate-400">
                    <span>Subtotal (IVA Incluido)</span>
                    <span>Bs. {{ activeOrder.subtotal.toFixed(2) }}</span>
                </div>
                <div class="flex justify-between font-medium text-amber-300/90">
                    <span>Del Total corresponde a IVA</span>
                    <span>Bs. {{ activeOrder.tax.toFixed(2) }}</span>
                </div>
                <div
                    class="flex items-baseline justify-between border-t border-slate-800 pt-2 text-lg font-black text-white"
                >
                    <div>
                        <span>TOTAL (IVA Incluido)</span>
                        <div class="text-[11px] font-semibold text-emerald-400">
                            ≈ ${{ activeOrderTotalUsd.toFixed(2) }} USD | €{{
                                activeOrderTotalEur.toFixed(2)
                            }}
                            EUR
                        </div>
                    </div>
                    <span class="text-xl text-amber-400"
                        >Bs. {{ activeOrder.total.toFixed(2) }}</span
                    >
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 pt-1">
                <button
                    type="button"
                    @click="emit('dispatchToKitchen')"
                    class="flex min-h-[52px] cursor-pointer flex-col items-center justify-center rounded-xl bg-orange-600 px-2 py-2.5 text-xs font-bold text-white shadow-md transition hover:bg-orange-500 active:scale-95"
                >
                    <span>🔔 Enviar</span>
                    <span class="text-[10px] font-normal">a Cocina/Bar</span>
                </button>

                <button
                    v-if="authUser.can_prebill"
                    type="button"
                    @click="emit('printPrebill')"
                    class="flex min-h-[52px] cursor-pointer flex-col items-center justify-center rounded-xl bg-blue-600 px-2 py-2.5 text-xs font-bold text-white shadow-md transition hover:bg-blue-500 active:scale-95"
                >
                    <span>🧾 Precuenta</span>
                    <span class="text-[10px] font-normal">Imprimir</span>
                </button>
                <div
                    v-else
                    class="flex min-h-[52px] cursor-not-allowed flex-col items-center justify-center rounded-xl bg-slate-800/50 px-2 py-2.5 text-xs font-bold text-slate-500"
                >
                    <span>🔒 Precuenta</span>
                    <span class="text-[10px] font-normal">Solo Caja</span>
                </div>

                <button
                    v-if="authUser.can_charge"
                    type="button"
                    @click="emit('openPayment')"
                    class="flex min-h-[52px] cursor-pointer flex-col items-center justify-center rounded-xl bg-emerald-600 px-2 py-2.5 text-xs font-bold text-white shadow-md transition hover:bg-emerald-500 active:scale-95"
                >
                    <span>💳 Cobrar</span>
                    <span class="text-[10px] font-normal">Facturar</span>
                </button>
                <div
                    v-else
                    class="flex min-h-[52px] cursor-not-allowed flex-col items-center justify-center rounded-xl bg-slate-800/50 px-2 py-2.5 text-xs font-bold text-slate-500"
                >
                    <span>🔒 Cobrar</span>
                    <span class="text-[10px] font-normal">Solo Caja</span>
                </div>
            </div>
        </div>
    </aside>
</template>
