<script setup lang="ts">
import { computed } from 'vue';
import type { StationSalesData } from '@/types/admin';

const props = defineProps<{
    series: StationSalesData;
}>();

const totalSales = computed(() =>
    props.series.data.reduce((sum, val) => sum + val, 0),
);

const radius = 64;
const circumference = 2 * Math.PI * radius;

const segments = computed(() => {
    const total = totalSales.value;
    let offset = 0;

    return props.series.data.map((value, idx) => {
        const pct = total > 0 ? value / total : 0;
        const dash = pct * circumference;
        const seg = {
            label: props.series.labels[idx] ?? `Estación ${idx + 1}`,
            value,
            percentage: Math.round(pct * 1000) / 10,
            color: props.series.colors[idx] ?? '#f59e0b',
            dashArray: `${dash} ${circumference - dash}`,
            dashOffset: -offset,
        };
        offset += dash;
        return seg;
    });
});

const formatMoney = (v: number): string =>
    `Bs. ${v.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
</script>

<template>
    <div
        class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
    >
        <div class="mb-4">
            <h3 class="text-sm font-black text-white">
                Distribución por Estación &amp; Categorías
            </h3>
            <p class="text-xs text-slate-400">
                Proporción de ingresos entre Cocina y Bar en el periodo
            </p>
        </div>

        <div class="flex flex-col items-center gap-6 sm:flex-row">
            <div
                class="relative flex h-44 w-44 shrink-0 items-center justify-center"
            >
                <svg
                    viewBox="0 0 180 180"
                    class="h-full w-full -rotate-90"
                    role="img"
                    aria-label="Distribución de ventas por estación"
                >
                    <circle
                        cx="90"
                        cy="90"
                        :r="radius"
                        fill="none"
                        stroke="#1e293b"
                        stroke-width="22"
                    />
                    <template v-if="totalSales > 0">
                        <circle
                            v-for="(seg, idx) in segments"
                            :key="idx"
                            cx="90"
                            cy="90"
                            :r="radius"
                            fill="none"
                            :stroke="seg.color"
                            stroke-width="22"
                            :stroke-dasharray="seg.dashArray"
                            :stroke-dashoffset="seg.dashOffset"
                        />
                    </template>
                </svg>
                <div
                    class="absolute inset-0 flex flex-col items-center justify-center text-center"
                >
                    <span class="text-[10px] font-bold text-slate-400 uppercase"
                        >Total</span
                    >
                    <span class="text-xs font-black text-white">
                        {{ formatMoney(totalSales) }}
                    </span>
                </div>
            </div>

            <div class="w-full flex-1 space-y-3">
                <div
                    v-for="(seg, idx) in segments"
                    :key="idx"
                    class="flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950/60 px-3.5 py-2.5"
                >
                    <div class="flex items-center gap-2.5">
                        <span
                            class="h-3 w-3 shrink-0 rounded-full"
                            :style="{ backgroundColor: seg.color }"
                        />
                        <div>
                            <p class="text-xs font-bold text-slate-200">
                                {{ seg.label }}
                            </p>
                            <p class="text-[11px] text-slate-400">
                                {{ seg.percentage }}% del total
                            </p>
                        </div>
                    </div>
                    <span class="font-mono text-xs font-black text-white">
                        {{ formatMoney(seg.value) }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
