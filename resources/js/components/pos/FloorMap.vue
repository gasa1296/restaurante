<script setup lang="ts">
import type { Area, DiningTable } from '@/types/pos';

defineProps<{
    areas: Area[];
    selectedAreaIndex: number;
    activeTable: DiningTable | null;
    selectedTableId: number | null;
    usdRate: number;
    mobileActiveSection: 'tables' | 'catalog' | 'order';
    isFloorMapExpanded: boolean;
}>();

const emit = defineEmits<{
    'update:selectedAreaIndex': [index: number];
    'update:isFloorMapExpanded': [expanded: boolean];
    selectTable: [
        table: DiningTable,
        targetMobileSection?: 'catalog' | 'order',
    ];
}>();
</script>

<template>
    <section
        class="flex flex-col"
        :class="mobileActiveSection === 'tables' ? 'flex-1 lg:flex-none' : ''"
    >
        <div
            class="flex items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/90 px-3 py-2 sm:px-5"
            :class="
                mobileActiveSection === 'catalog' ? 'hidden lg:flex' : 'flex'
            "
        >
            <div
                class="no-scrollbar flex items-center gap-1.5 overflow-x-auto py-0.5 sm:gap-2"
            >
                <button
                    v-for="(area, index) in areas"
                    :key="area.id"
                    type="button"
                    @click="emit('update:selectedAreaIndex', index)"
                    class="shrink-0 cursor-pointer rounded-xl px-3 py-2 text-xs font-bold transition active:scale-95 sm:px-4 sm:text-sm"
                    :class="
                        selectedAreaIndex === index
                            ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20'
                            : 'bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white'
                    "
                >
                    {{ area.name }}
                    <span
                        class="py-0.2 ml-1 rounded-full px-1.5 text-[10px]"
                        :class="
                            selectedAreaIndex === index
                                ? 'bg-slate-950/20 text-slate-950'
                                : 'bg-slate-950 text-slate-400'
                        "
                    >
                        {{ area.tables.length }}
                    </span>
                </button>
            </div>

            <button
                type="button"
                @click="emit('update:isFloorMapExpanded', !isFloorMapExpanded)"
                class="hidden shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border border-slate-700/80 bg-slate-800/80 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-slate-700 lg:flex"
            >
                <span>🗺️</span>
                <span>{{
                    isFloorMapExpanded ? 'Compactar Plano' : 'Ver Plano Mesas'
                }}</span>
            </button>
        </div>

        <div
            v-show="isFloorMapExpanded || mobileActiveSection === 'tables'"
            class="overflow-y-auto border-b border-slate-800 bg-slate-900/50 p-3 transition-all sm:p-4"
            :class="
                mobileActiveSection === 'tables'
                    ? 'flex-1 lg:max-h-56 lg:flex-none'
                    : 'hidden lg:block lg:max-h-56'
            "
        >
            <div
                class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400"
            >
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1"
                        ><span
                            class="h-2.5 w-2.5 rounded-full bg-emerald-500"
                        ></span>
                        Libre</span
                    >
                    <span class="inline-flex items-center gap-1"
                        ><span
                            class="h-2.5 w-2.5 rounded-full bg-amber-500"
                        ></span>
                        Ocupada</span
                    >
                    <span class="inline-flex items-center gap-1"
                        ><span
                            class="h-2.5 w-2.5 animate-ping rounded-full bg-emerald-400"
                        ></span>
                        Platillo Listo</span
                    >
                </div>
                <span class="font-medium text-slate-400">
                    Seleccionada:
                    <strong class="text-amber-400">{{
                        activeTable?.identifier || 'Ninguna'
                    }}</strong>
                </span>
            </div>

            <div
                class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3 md:grid-cols-4 xl:grid-cols-6"
            >
                <div
                    v-for="table in areas[selectedAreaIndex]?.tables"
                    :key="table.id"
                    @click="emit('selectTable', table)"
                    class="relative flex min-h-[104px] cursor-pointer flex-col justify-between rounded-2xl border p-3 text-left shadow-md transition duration-150 active:scale-98 sm:p-3.5"
                    :class="{
                        'border-emerald-600/50 bg-emerald-950/30 text-emerald-300 hover:border-emerald-400':
                            table.status === 'available',
                        'border-amber-500/80 bg-amber-950/40 text-amber-300 ring-1 ring-amber-500/30 hover:border-amber-400':
                            table.status === 'occupied' &&
                            !table.has_ready_items,
                        'border-blue-500/80 bg-blue-950/40 text-blue-300':
                            table.status === 'billed',
                        'animate-pulse border-emerald-400 bg-emerald-950/90 text-white shadow-lg ring-2 shadow-emerald-500/20 ring-emerald-400':
                            table.has_ready_items,
                        'ring-2 shadow-amber-500/10 ring-white':
                            selectedTableId === table.id,
                    }"
                >
                    <div
                        v-if="table.has_ready_items"
                        class="absolute -top-2.5 -right-1.5 rounded-full bg-emerald-400 px-2 py-0.5 text-[10px] font-black tracking-wider text-slate-950 uppercase shadow-md"
                    >
                        🔔 ¡Listo! ({{ table.ready_items_count }})
                    </div>

                    <div class="flex items-center justify-between gap-1">
                        <span
                            class="text-base font-black tracking-wide text-white sm:text-lg"
                            >{{ table.identifier }}</span
                        >
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                            :class="{
                                'bg-emerald-900/70 text-emerald-300':
                                    table.status === 'available',
                                'bg-amber-900/80 text-amber-200':
                                    table.status === 'occupied',
                                'bg-blue-900/80 text-blue-200':
                                    table.status === 'billed',
                            }"
                        >
                            {{
                                table.status === 'available'
                                    ? 'Libre'
                                    : table.status === 'occupied'
                                      ? 'Ocupada'
                                      : 'Precuenta'
                            }}
                        </span>
                    </div>

                    <div class="mt-2">
                        <div v-if="table.active_order" class="space-y-0.5">
                            <span
                                class="block text-sm leading-tight font-black text-white sm:text-base"
                            >
                                Bs. {{ table.active_order.total.toFixed(2) }}
                            </span>
                            <span
                                class="block text-[11px] font-semibold text-emerald-400"
                            >
                                ≈ ${{
                                    (
                                        table.active_order.total / usdRate
                                    ).toFixed(2)
                                }}
                                • {{ table.active_order.items.length }} ítem(s)
                            </span>
                        </div>
                        <span v-else class="block text-xs text-slate-400">
                            👥 Cap: {{ table.capacity }} pers.
                        </span>
                    </div>

                    <div
                        v-if="table.active_order"
                        class="mt-2.5 flex items-center gap-1.5 border-t border-white/10 pt-2 lg:hidden"
                    >
                        <button
                            type="button"
                            @click.stop="emit('selectTable', table, 'catalog')"
                            class="flex-1 rounded-lg border border-amber-400/40 bg-amber-500/20 py-1 text-center text-[10px] font-bold text-amber-200 hover:bg-amber-500/30"
                        >
                            ＋ Menú
                        </button>
                        <button
                            type="button"
                            @click.stop="emit('selectTable', table, 'order')"
                            class="flex-1 rounded-lg border border-white/15 bg-slate-950/70 py-1 text-center text-[10px] font-bold text-white hover:bg-slate-900"
                        >
                            🧾 Cuenta
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
