<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, router, usePoll } from '@inertiajs/vue3';
import { useAudioChime } from '@/composables/useAudioChime';
import type { KdsItem, KdsOrder, KdsPermissions } from '@/types/pos';

const props = withDefaults(
    defineProps<{
        station: string;
        orders: KdsOrder[];
        permissions?: KdsPermissions;
    }>(),
    {
        permissions: () => ({
            can_view_kitchen: true,
            can_view_bar: true,
            can_view_pos: true,
            can_access_admin: false,
        }),
    },
);

const isBar = computed(() => props.station === 'bar');
const warnMinutes = computed(() => (isBar.value ? 8 : 10));
const criticalMinutes = computed(() => (isBar.value ? 15 : 20));

usePoll(4000, { only: ['orders'] });

const currentTime = ref(new Date().toLocaleTimeString());
let timerInterval: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    timerInterval = setInterval(() => {
        currentTime.value = new Date().toLocaleTimeString();
    }, 1000);
});

onUnmounted(() => {
    if (timerInterval) clearInterval(timerInterval);
});

const { playChime } = useAudioChime();
const soundEnabled = ref(false);
const previousCount = ref(props.orders.length);

watch(
    () => props.orders.length,
    (newCount, oldCount) => {
        if (soundEnabled.value && newCount > (oldCount || 0)) {
            playChime(isBar.value ? 'bar' : 'kitchen');
        }
        previousCount.value = newCount;
    },
);

const getSlaClass = (minutes: number) => {
    if (minutes >= criticalMinutes.value) {
        return {
            border: 'border-red-500 shadow-red-950/40 shadow-lg ring-1 ring-red-500/50',
            headerBg:
                'bg-gradient-to-r from-red-950/90 to-red-900/60 text-red-200 border-b border-red-800/60',
            badge: 'bg-red-500/20 text-red-400 border border-red-500/40 animate-pulse',
            status: `CRÍTICO (>${criticalMinutes.value}m)`,
        };
    }
    if (minutes >= warnMinutes.value) {
        return {
            border: 'border-amber-500/80 shadow-amber-950/30 shadow-md ring-1 ring-amber-500/30',
            headerBg:
                'bg-gradient-to-r from-amber-950/90 to-amber-900/50 text-amber-200 border-b border-amber-800/60',
            badge: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            status: 'DEMORADO',
        };
    }
    if (isBar.value) {
        return {
            border: 'border-cyan-600/60 shadow-cyan-950/20 shadow-md ring-1 ring-cyan-500/20',
            headerBg:
                'bg-gradient-to-r from-cyan-950/90 to-blue-950/70 text-cyan-200 border-b border-cyan-800/60',
            badge: 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40',
            status: 'A TIEMPO',
        };
    }
    return {
        border: 'border-emerald-600/60 shadow-emerald-950/20 shadow-md ring-1 ring-emerald-500/20',
        headerBg:
            'bg-gradient-to-r from-emerald-950/90 to-emerald-900/50 text-emerald-200 border-b border-emerald-800/60',
        badge: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
        status: 'A TIEMPO',
    };
};

const activeFilter = ref<'all' | 'in_preparation' | 'urgent'>('all');

const criticalOrdersCount = computed(() => {
    return props.orders.filter(
        (o) => o.elapsed_minutes >= criticalMinutes.value,
    ).length;
});

const delayedOrdersCount = computed(() => {
    return props.orders.filter(
        (o) =>
            o.elapsed_minutes >= warnMinutes.value &&
            o.elapsed_minutes < criticalMinutes.value,
    ).length;
});

const inPrepOrdersCount = computed(() => {
    return props.orders.filter((o) =>
        o.items.some((i) => i.kds_status === 'in_preparation'),
    ).length;
});

const filteredOrders = computed(() => {
    if (activeFilter.value === 'urgent') {
        return props.orders.filter(
            (o) => o.elapsed_minutes >= warnMinutes.value,
        );
    }
    if (activeFilter.value === 'in_preparation') {
        return props.orders.filter((o) =>
            o.items.some((i) => i.kds_status === 'in_preparation'),
        );
    }
    return props.orders;
});

const getOrderProgress = (order: KdsOrder) => {
    if (!order.items.length) return 0;
    const readyCount = order.items.filter(
        (i) => i.kds_status === 'ready',
    ).length;
    return Math.round((readyCount / order.items.length) * 100);
};

const toggleItemStatus = (item: KdsItem) => {
    let nextStatus = 'in_preparation';
    if (item.kds_status === 'pending') nextStatus = 'in_preparation';
    else if (item.kds_status === 'in_preparation') nextStatus = 'ready';
    else if (item.kds_status === 'ready') nextStatus = 'in_preparation';

    router.patch(
        `/kds/items/${item.id}/status`,
        { status: nextStatus },
        { preserveScroll: true },
    );
};

const bumpOrder = (orderId: number) => {
    router.post(
        `/kds/orders/${orderId}/bump/${props.station}`,
        {},
        { preserveScroll: true },
    );
};

const isFullscreen = ref(false);
const toggleFullscreen = () => {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(() => undefined);
        isFullscreen.value = true;
    } else if (document.exitFullscreen) {
        void document.exitFullscreen();
        isFullscreen.value = false;
    }
};
</script>

<template>
    <div
        class="flex min-h-dvh flex-col bg-zinc-950 font-sans text-zinc-100 antialiased select-none"
    >
        <header
            class="sticky top-0 z-40 border-b border-zinc-800 bg-zinc-900/95 px-3 py-2.5 shadow-lg backdrop-blur-md sm:px-6 sm:py-3.5"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2.5 sm:gap-4"
            >
                <div class="flex min-w-0 items-center gap-2.5 sm:gap-3.5">
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border text-lg font-black shadow-inner sm:h-11 sm:w-11 sm:text-xl"
                        :class="
                            isBar
                                ? 'border-cyan-500/40 bg-gradient-to-br from-cyan-500/30 to-blue-600/20 text-cyan-400'
                                : 'border-orange-500/40 bg-gradient-to-br from-orange-500/30 to-amber-600/20 text-orange-400'
                        "
                    >
                        {{ isBar ? '🍸' : '🍳' }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h1
                                class="truncate text-base font-black tracking-wide text-white uppercase sm:text-xl"
                            >
                                {{
                                    isBar
                                        ? 'KDS Bar & Bebidas'
                                        : 'KDS Cocina Caliente'
                                }}
                            </h1>
                            <span
                                class="hidden items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold sm:inline-flex"
                                :class="
                                    isBar
                                        ? 'border-cyan-500/30 bg-cyan-500/20 text-cyan-300'
                                        : 'border-orange-500/30 bg-orange-500/20 text-orange-300'
                                "
                            >
                                {{ isBar ? 'Estación Bar' : 'Estación Cocina' }}
                            </span>
                        </div>
                        <div
                            class="flex items-center gap-2 text-[11px] text-zinc-400"
                        >
                            <span class="truncate">{{
                                isBar
                                    ? 'Coctelería, cervezas y bebidas'
                                    : 'Comandas en tiempo real'
                            }}</span>
                            <span
                                class="font-mono font-bold sm:hidden"
                                :class="
                                    isBar ? 'text-cyan-400' : 'text-emerald-400'
                                "
                            >
                                • {{ currentTime }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-1.5 sm:gap-2.5">
                    <div class="mr-1 hidden flex-col items-end sm:flex">
                        <span
                            class="font-mono text-sm font-bold tracking-widest sm:text-base"
                            :class="
                                isBar ? 'text-cyan-400' : 'text-emerald-400'
                            "
                        >
                            {{ currentTime }}
                        </span>
                        <span
                            class="text-[10px] tracking-wider text-zinc-500 uppercase"
                            >En Línea</span
                        >
                    </div>

                    <button
                        type="button"
                        @click="soundEnabled = !soundEnabled"
                        :class="[
                            'flex cursor-pointer items-center gap-1.5 rounded-xl border px-2.5 py-2 text-xs font-bold transition-all active:scale-95 sm:px-3',
                            soundEnabled
                                ? isBar
                                    ? 'border-cyan-500/50 bg-cyan-500/20 text-cyan-300'
                                    : 'border-emerald-500/50 bg-emerald-500/20 text-emerald-300'
                                : 'border-zinc-700 bg-zinc-800/90 text-zinc-400 hover:text-zinc-200',
                        ]"
                        :title="
                            soundEnabled
                                ? 'Alerta sonora activada'
                                : 'Alerta sonora silenciada'
                        "
                    >
                        <span>{{ soundEnabled ? '🔔' : '🔕' }}</span>
                        <span class="hidden md:inline">{{
                            soundEnabled ? 'Alerta ON' : 'Alerta OFF'
                        }}</span>
                    </button>

                    <Link
                        v-if="!isBar && permissions.can_view_bar"
                        href="/kds/bar"
                        class="flex items-center gap-1.5 rounded-xl border border-blue-700/50 bg-blue-950/50 px-2.5 py-2 text-xs font-bold text-blue-300 transition-colors hover:bg-blue-900/60 sm:px-3"
                    >
                        <span>🍸</span>
                        <span class="hidden sm:inline">Ver Bar</span>
                    </Link>

                    <Link
                        v-if="isBar && permissions.can_view_kitchen"
                        href="/kds/kitchen"
                        class="flex items-center gap-1.5 rounded-xl border border-orange-700/50 bg-orange-950/50 px-2.5 py-2 text-xs font-bold text-orange-300 transition-colors hover:bg-orange-900/60 sm:px-3"
                    >
                        <span>🍳</span>
                        <span class="hidden sm:inline">Ver Cocina</span>
                    </Link>

                    <Link
                        v-if="permissions.can_view_pos"
                        href="/pos"
                        class="flex items-center gap-1.5 rounded-xl border border-zinc-700 bg-zinc-800 px-2.5 py-2 text-xs font-bold text-zinc-300 transition-colors hover:bg-zinc-700 sm:px-3"
                    >
                        <span>💻</span>
                        <span class="hidden sm:inline">POS</span>
                    </Link>

                    <button
                        type="button"
                        @click="toggleFullscreen"
                        class="cursor-pointer rounded-xl border border-zinc-700 bg-zinc-800 p-2 text-xs font-bold text-zinc-300 transition-colors hover:bg-zinc-700 sm:text-sm"
                        title="Pantalla Completa"
                    >
                        ⛶
                    </button>

                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="cursor-pointer rounded-xl border border-zinc-700 bg-zinc-800 px-2.5 py-2 text-xs font-bold text-rose-400 transition-colors hover:border-rose-800 hover:bg-rose-950/70"
                        title="Cerrar sesión"
                    >
                        🚪 <span class="hidden md:inline">Salir</span>
                    </Link>
                </div>
            </div>

            <div
                class="no-scrollbar mt-2.5 flex items-center justify-between gap-2 overflow-x-auto border-t border-zinc-800/80 pt-2.5"
            >
                <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                    <button
                        type="button"
                        @click="activeFilter = 'all'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition"
                        :class="
                            activeFilter === 'all'
                                ? isBar
                                    ? 'bg-cyan-500 text-zinc-950 shadow'
                                    : 'bg-orange-500 text-zinc-950 shadow'
                                : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'
                        "
                    >
                        <span>📋 Todas</span>
                        <span
                            class="py-0.2 rounded-full px-1.5 text-[10px] font-black"
                            :class="
                                activeFilter === 'all'
                                    ? 'bg-zinc-950/20 text-zinc-950'
                                    : 'bg-zinc-950 text-zinc-400'
                            "
                        >
                            {{ orders.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="activeFilter = 'in_preparation'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition"
                        :class="
                            activeFilter === 'in_preparation'
                                ? isBar
                                    ? 'bg-blue-500 text-white shadow'
                                    : 'bg-amber-500 text-zinc-950 shadow'
                                : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'
                        "
                    >
                        <span>{{
                            isBar ? '🍹 Preparando' : '🔥 En Fuego'
                        }}</span>
                        <span
                            class="py-0.2 rounded-full px-1.5 text-[10px] font-black"
                            :class="
                                activeFilter === 'in_preparation'
                                    ? isBar
                                        ? 'bg-black/25 text-white'
                                        : 'bg-zinc-950/20 text-zinc-950'
                                    : isBar
                                      ? 'bg-zinc-950 text-cyan-400'
                                      : 'bg-zinc-950 text-amber-400'
                            "
                        >
                            {{ inPrepOrdersCount }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="activeFilter = 'urgent'"
                        class="flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold transition"
                        :class="
                            activeFilter === 'urgent'
                                ? 'bg-red-500 text-white shadow'
                                : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'
                        "
                    >
                        <span>⚠️ Demora / Críticas</span>
                        <span
                            class="py-0.2 rounded-full px-1.5 text-[10px] font-black"
                            :class="
                                activeFilter === 'urgent'
                                    ? 'bg-black/30 text-white'
                                    : 'bg-zinc-950 text-red-400'
                            "
                        >
                            {{ delayedOrdersCount + criticalOrdersCount }}
                        </span>
                    </button>
                </div>

                <div
                    class="hidden shrink-0 items-center gap-2 text-[11px] lg:flex"
                >
                    <span
                        class="rounded-lg border px-2.5 py-1 font-semibold"
                        :class="
                            isBar
                                ? 'border-cyan-500/30 bg-cyan-500/10 text-cyan-300'
                                : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                        "
                    >
                        🟢 A Tiempo (&lt;{{ warnMinutes }}m)
                    </span>
                    <span
                        v-if="delayedOrdersCount > 0"
                        class="rounded-lg border border-amber-500/40 bg-amber-500/15 px-2.5 py-1 font-bold text-amber-300"
                    >
                        🟡 Demora ({{ warnMinutes }}m+):
                        {{ delayedOrdersCount }}
                    </span>
                    <span
                        v-if="criticalOrdersCount > 0"
                        class="animate-pulse rounded-lg border border-red-500/50 bg-red-500/20 px-2.5 py-1 font-black text-red-200"
                    >
                        🔴 Urgentes ({{ criticalMinutes }}m+):
                        {{ criticalOrdersCount }}
                    </span>
                </div>
            </div>
        </header>

        <main class="flex-1 overflow-y-auto p-3 sm:p-5 lg:p-6">
            <div
                v-if="filteredOrders.length === 0"
                class="flex min-h-[65dvh] flex-col items-center justify-center rounded-3xl border-2 border-dashed border-zinc-800/80 bg-zinc-900/30 p-6 text-center sm:p-8"
            >
                <div
                    class="mb-4 flex h-20 w-20 items-center justify-center rounded-full bg-zinc-800/60 text-4xl shadow-inner sm:h-24 sm:w-24 sm:text-5xl"
                >
                    {{ isBar ? '🍹' : '✨' }}
                </div>
                <h2
                    class="mb-2 text-xl font-black tracking-wide text-zinc-200 sm:text-2xl"
                >
                    {{
                        isBar
                            ? '¡Barra limpia y al día!'
                            : '¡Todo al día en Cocina!'
                    }}
                </h2>
                <p class="mb-6 max-w-md text-xs text-zinc-400 sm:text-sm">
                    {{
                        isBar
                            ? 'No hay comandas de bebidas o licores pendientes con el filtro seleccionado. Las comandas enviadas desde el POS aparecerán al instante.'
                            : 'No hay comandas pendientes de preparación con el filtro seleccionado. Las nuevas órdenes enviadas desde el POS aparecerán automáticamente.'
                    }}
                </p>
                <div
                    class="flex items-center gap-2 font-mono text-xs text-zinc-500"
                >
                    <span
                        class="h-2.5 w-2.5 animate-ping rounded-full"
                        :class="isBar ? 'bg-cyan-500' : 'bg-emerald-500'"
                    ></span>
                    {{
                        isBar
                            ? 'Escuchando comandas del Bar...'
                            : 'Escuchando nuevas comandas...'
                    }}
                </div>
            </div>

            <div
                v-else
                class="grid grid-cols-1 items-start gap-3.5 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
            >
                <article
                    v-for="order in filteredOrders"
                    :key="order.id"
                    :class="[
                        'flex flex-col overflow-hidden rounded-2xl border bg-zinc-900/95 shadow-xl transition-all duration-200',
                        getSlaClass(order.elapsed_minutes).border,
                    ]"
                >
                    <div
                        :class="[
                            'flex items-center justify-between gap-2 px-4 py-3',
                            getSlaClass(order.elapsed_minutes).headerBg,
                        ]"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span
                                    class="truncate text-lg font-black tracking-wide text-white"
                                    >{{ order.table }}</span
                                >
                                <span
                                    class="shrink-0 rounded-md border border-white/10 bg-black/35 px-2 py-0.5 font-mono text-[11px] font-bold"
                                >
                                    {{ order.code }}
                                </span>
                            </div>
                            <div
                                class="mt-0.5 truncate text-[11px] font-medium opacity-85"
                            >
                                📍 {{ order.area }} • 👤 {{ order.waiter }}
                            </div>
                        </div>

                        <div class="shrink-0 text-right">
                            <div
                                :class="[
                                    'flex items-center gap-1 rounded-xl px-2.5 py-1 text-xs font-black tracking-wider',
                                    getSlaClass(order.elapsed_minutes).badge,
                                ]"
                            >
                                ⏱️ {{ order.elapsed_minutes }} min
                            </div>
                            <div
                                class="mt-0.5 text-[10px] font-bold tracking-tight uppercase opacity-90"
                            >
                                {{ getSlaClass(order.elapsed_minutes).status }}
                            </div>
                        </div>
                    </div>

                    <div class="h-1.5 w-full overflow-hidden bg-zinc-950">
                        <div
                            class="h-full transition-all duration-300"
                            :class="
                                isBar
                                    ? 'bg-gradient-to-r from-cyan-500 to-emerald-500'
                                    : 'bg-gradient-to-r from-orange-500 to-emerald-500'
                            "
                            :style="{ width: `${getOrderProgress(order)}%` }"
                        ></div>
                    </div>

                    <div
                        class="flex-1 space-y-2 divide-y divide-zinc-800/60 p-3 sm:p-3.5"
                    >
                        <div
                            v-for="item in order.items"
                            :key="item.id"
                            @click="toggleItemStatus(item)"
                            :class="[
                                '-mx-1 cursor-pointer rounded-xl p-2 pt-2.5 transition first:pt-0 hover:bg-zinc-800/40 active:scale-98',
                                item.kds_status === 'ready' ? 'opacity-50' : '',
                            ]"
                        >
                            <div
                                class="flex items-start justify-between gap-2.5"
                            >
                                <div class="flex min-w-0 items-start gap-2.5">
                                    <span
                                        class="inline-flex h-8 min-w-8 shrink-0 items-center justify-center rounded-xl border border-zinc-700 bg-zinc-800 px-1.5 text-sm font-black text-white"
                                    >
                                        {{ item.quantity }}x
                                    </span>
                                    <div class="min-w-0">
                                        <h3
                                            class="text-sm leading-snug font-bold text-zinc-100 sm:text-base"
                                            :class="
                                                item.kds_status === 'ready'
                                                    ? 'text-zinc-400 line-through'
                                                    : ''
                                            "
                                        >
                                            {{ item.name }}
                                        </h3>

                                        <div
                                            v-if="
                                                item.modifiers &&
                                                (item.modifiers.notes ||
                                                    item.modifiers
                                                        .customization)
                                            "
                                            class="mt-1.5 flex flex-wrap gap-1"
                                        >
                                            <span
                                                class="inline-flex items-center rounded-lg border px-2 py-0.5 text-[11px] font-bold"
                                                :class="
                                                    isBar
                                                        ? 'border-cyan-500/40 bg-cyan-500/20 text-cyan-300'
                                                        : 'border-amber-500/40 bg-amber-500/20 text-amber-300'
                                                "
                                            >
                                                {{ isBar ? '🧊' : '⚡' }}
                                                {{
                                                    item.modifiers.notes ||
                                                    item.modifiers.customization
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    @click.stop="toggleItemStatus(item)"
                                    :class="[
                                        'flex min-h-[40px] shrink-0 cursor-pointer items-center rounded-xl border px-3 py-2 text-xs font-extrabold transition-all',
                                        item.kds_status === 'pending'
                                            ? 'border-zinc-600 bg-zinc-800 text-zinc-200 hover:bg-zinc-700'
                                            : item.kds_status ===
                                                'in_preparation'
                                              ? isBar
                                                  ? 'animate-pulse border-cyan-500/60 bg-cyan-500/25 text-cyan-200 hover:bg-cyan-500/35'
                                                  : 'animate-pulse border-amber-500/60 bg-amber-500/25 text-amber-200 hover:bg-amber-500/35'
                                              : 'border-emerald-500/60 bg-emerald-500/25 text-emerald-200 hover:bg-emerald-500/35',
                                    ]"
                                    :title="
                                        item.kds_status === 'ready'
                                            ? 'Marcar en preparación'
                                            : 'Avanzar estado'
                                    "
                                >
                                    <span v-if="item.kds_status === 'pending'"
                                        >🕒 Pendiente</span
                                    >
                                    <span
                                        v-else-if="
                                            item.kds_status === 'in_preparation'
                                        "
                                        >{{
                                            isBar
                                                ? '🍹 Preparando'
                                                : '🔥 Cocinando'
                                        }}</span
                                    >
                                    <span v-else>{{
                                        isBar ? '✅ Servido' : '✅ Listo'
                                    }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-zinc-800/80 bg-zinc-950/80 p-3">
                        <button
                            type="button"
                            @click="bumpOrder(order.id)"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-3 text-xs font-black tracking-wider text-white uppercase shadow-lg transition-all active:scale-95 sm:text-sm"
                            :class="
                                isBar
                                    ? 'bg-gradient-to-r from-cyan-600 to-blue-600 shadow-cyan-950/50 hover:from-cyan-500 hover:to-blue-500'
                                    : 'bg-gradient-to-r from-emerald-600 to-teal-600 shadow-emerald-950/50 hover:from-emerald-500 hover:to-teal-500'
                            "
                        >
                            <span>{{
                                isBar
                                    ? '🍹 DESPACHAR BEBIDAS'
                                    : '🚀 BUMP / DESPACHAR TICKET'
                            }}</span>
                        </button>
                    </div>
                </article>
            </div>
        </main>
    </div>
</template>
