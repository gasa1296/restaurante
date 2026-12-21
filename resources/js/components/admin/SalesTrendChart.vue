<script setup lang="ts">
import { computed, ref } from 'vue';
import type { SalesTrendData } from '@/types/admin';

const props = defineProps<{
    series: SalesTrendData;
}>();

const hoveredIndex = ref<number | null>(null);

const width = 640;
const height = 240;
const padLeft = 56;
const padRight = 20;
const padTop = 20;
const padBottom = 34;

const plotWidth = width - padLeft - padRight;
const plotHeight = height - padTop - padBottom;

const maxVal = computed(() => {
    const m = Math.max(...props.series.data, 0);
    return m > 0 ? m * 1.15 : 100;
});

const points = computed(() => {
    const count = props.series.data.length;
    if (count === 0) return [];
    return props.series.data.map((value, idx) => {
        const x =
            count === 1
                ? padLeft + plotWidth / 2
                : padLeft + (idx / (count - 1)) * plotWidth;
        const y = padTop + plotHeight - (value / maxVal.value) * plotHeight;
        return {
            x,
            y,
            value,
            label: props.series.labels[idx] ?? '',
        };
    });
});

const linePath = computed(() => {
    if (points.value.length === 0) return '';
    return points.value
        .map(
            (p, i) =>
                `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`,
        )
        .join(' ');
});

const areaPath = computed(() => {
    if (points.value.length === 0) return '';
    const first = points.value[0];
    const last = points.value[points.value.length - 1];
    const baseline = padTop + plotHeight;
    return `${linePath.value} L ${last.x.toFixed(1)} ${baseline} L ${first.x.toFixed(1)} ${baseline} Z`;
});

const yTicks = computed(() => {
    const steps = 4;
    return Array.from({ length: steps + 1 }, (_, idx) => {
        const ratio = idx / steps;
        const val = maxVal.value * (1 - ratio);
        const y = padTop + plotHeight * ratio;
        return { val, y };
    });
});

const xTickStep = computed(() => {
    const len = props.series.labels.length;
    if (len <= 8) return 1;
    return Math.ceil(len / 8);
});

const formatMoney = (v: number): string =>
    `Bs. ${v.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
</script>

<template>
    <div
        class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
    >
        <div class="mb-4 flex items-start justify-between gap-2">
            <div>
                <h3 class="text-sm font-black text-white">
                    Tendencia de Ventas &amp; Facturación
                </h3>
                <p class="text-xs text-slate-400">
                    {{ series.label }} — Evolución del volumen de ventas
                </p>
            </div>
            <span
                v-if="hoveredIndex !== null && points[hoveredIndex]"
                class="rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-1 font-mono text-xs font-bold text-emerald-300"
            >
                {{ points[hoveredIndex].label }}:
                {{ formatMoney(points[hoveredIndex].value) }}
            </span>
        </div>

        <div class="w-full overflow-x-auto">
            <svg
                :viewBox="`0 0 ${width} ${height}`"
                class="h-56 w-full min-w-[440px]"
                role="img"
                aria-label="Gráfico de tendencia de ventas"
            >
                <defs>
                    <linearGradient
                        id="salesAreaGrad"
                        x1="0"
                        y1="0"
                        x2="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stop-color="#10b981"
                            stop-opacity="0.35"
                        />
                        <stop
                            offset="100%"
                            stop-color="#10b981"
                            stop-opacity="0.02"
                        />
                    </linearGradient>
                </defs>

                <!-- Horizontal Grid & Y Labels -->
                <g v-for="(tick, idx) in yTicks" :key="idx">
                    <line
                        :x1="padLeft"
                        :y1="tick.y"
                        :x2="width - padRight"
                        :y2="tick.y"
                        stroke="#1e293b"
                        stroke-dasharray="3 3"
                    />
                    <text
                        :x="padLeft - 8"
                        :y="tick.y + 4"
                        text-anchor="end"
                        class="fill-slate-400 text-[10px]"
                    >
                        {{ Math.round(tick.val) }}
                    </text>
                </g>

                <!-- Area + Line -->
                <path
                    v-if="areaPath"
                    :d="areaPath"
                    fill="url(#salesAreaGrad)"
                />
                <path
                    v-if="linePath"
                    :d="linePath"
                    fill="none"
                    stroke="#10b981"
                    stroke-width="2.5"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                />

                <!-- X Axis Labels -->
                <template v-for="(pt, idx) in points" :key="`x-${idx}`">
                    <text
                        v-if="
                            idx % xTickStep === 0 || idx === points.length - 1
                        "
                        :x="pt.x"
                        :y="height - 10"
                        text-anchor="middle"
                        class="fill-slate-400 text-[10px]"
                    >
                        {{ pt.label }}
                    </text>
                </template>

                <!-- Interactive Points -->
                <g v-for="(pt, idx) in points" :key="`pt-${idx}`">
                    <circle
                        :cx="pt.x"
                        :cy="pt.y"
                        :r="hoveredIndex === idx ? 5.5 : 3"
                        :fill="hoveredIndex === idx ? '#34d399' : '#10b981'"
                        stroke="#020617"
                        stroke-width="1.5"
                        class="cursor-pointer transition-all"
                        @mouseenter="hoveredIndex = idx"
                        @mouseleave="hoveredIndex = null"
                    />
                </g>
            </svg>
        </div>
    </div>
</template>
