<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import SalesTrendChart from '@/components/admin/SalesTrendChart.vue';
import StationDoughnutChart from '@/components/admin/StationDoughnutChart.vue';
import type {
    AdminColumnDef,
    DashboardStats,
    PaginatedData,
    SalesTrendData,
    StationSalesData,
    TopProductRow,
} from '@/types/admin';

const props = defineProps<{
    filters: {
        preset: string;
        startDate: string;
        endDate: string;
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    stats: DashboardStats;
    salesTrend: SalesTrendData;
    stationSales: StationSalesData;
    topProducts: PaginatedData<TopProductRow>;
}>();

const state = reactive({
    preset: props.filters.preset,
    startDate: props.filters.startDate,
    endDate: props.filters.endDate,
    search: props.filters.search,
    sort: props.filters.sort,
    direction: props.filters.direction,
    per_page: props.filters.per_page,
});

const reloadDashboard = () => {
    router.get(
        '/admin',
        {
            preset: state.preset,
            startDate: state.startDate,
            endDate: state.endDate,
            search: state.search || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const onPresetChange = () => {
    reloadDashboard();
};

const onPageVisit = (url: string) => {
    router.visit(url, { preserveState: true, preserveScroll: true });
};

const isCustomRange = computed(() => state.preset === 'custom');

const fmtBs = (v: number): string =>
    `Bs. ${v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const topColumns: AdminColumnDef[] = [
    { key: 'name', label: 'Producto', sortable: true },
    { key: 'category_name', label: 'Categoría' },
    { key: 'station', label: 'Estación' },
    { key: 'price', label: 'Precio Venta', sortable: true, align: 'right' },
    {
        key: 'sold_units',
        label: 'Uds. Vendidas',
        sortable: true,
        align: 'right',
    },
    {
        key: 'total_revenue',
        label: 'Ingresos Generados',
        sortable: true,
        align: 'right',
    },
    { key: 'available_stock', label: 'Stock Disponible', align: 'right' },
];
</script>

<template>
    <AdminLayout title="Panel de Control & Analíticas">
        <AdminPageHeader
            title="Panel de Control & Analíticas"
            subtitle="Métricas financieras, desempeño de cocina y bar, valoración de inventario y ranking de productos."
        />

        <!-- Period Filter Bar -->
        <section
            class="rounded-2xl border border-slate-800 bg-slate-900/90 p-4 shadow-xl"
        >
            <div class="mb-3">
                <h2
                    class="text-xs font-black tracking-wider text-amber-300 uppercase"
                >
                    Filtro Temporal de Analítica de Restaurante
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    Seleccione un periodo predefinido o defina un rango de
                    fechas personalizado para recalcular las ventas, ticket
                    promedio, rotación y costos.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label
                        class="mb-1 block text-xs font-semibold text-slate-300"
                        >Periodo</label
                    >
                    <select
                        v-model="state.preset"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                        @change="onPresetChange"
                    >
                        <option value="today">Hoy</option>
                        <option value="yesterday">Ayer</option>
                        <option value="this_week">Esta Semana</option>
                        <option value="this_month">Este Mes</option>
                        <option value="custom">Rango Personalizado</option>
                    </select>
                </div>

                <div v-if="isCustomRange">
                    <label
                        class="mb-1 block text-xs font-semibold text-slate-300"
                        >Fecha Desde</label
                    >
                    <input
                        v-model="state.startDate"
                        type="date"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                        @change="reloadDashboard"
                    />
                </div>

                <div v-if="isCustomRange">
                    <label
                        class="mb-1 block text-xs font-semibold text-slate-300"
                        >Fecha Hasta</label
                    >
                    <input
                        v-model="state.endDate"
                        type="date"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                        @change="reloadDashboard"
                    />
                </div>
            </div>
        </section>

        <!-- 6 KPI Cards -->
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div
                class="rounded-2xl border border-emerald-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Ventas Brutas</span
                    >
                    <span class="text-lg">💵</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-emerald-400">
                    {{ fmtBs(stats.gross_sales) }}
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    Total facturado cobrado en el periodo
                </p>
            </div>

            <div
                class="rounded-2xl border border-green-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Ventas Netas</span
                    >
                    <span class="text-lg">💹</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-green-400">
                    {{ fmtBs(stats.net_sales) }}
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    Subtotal facturado (IVA incluido)
                </p>
            </div>

            <div
                class="rounded-2xl border border-sky-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Impuestos &amp; Propinas</span
                    >
                    <span class="text-lg">🧾</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-sky-400">
                    {{ fmtBs(stats.taxes_and_tips) }}
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    IVA: {{ fmtBs(stats.taxes) }} | Propinas:
                    {{ fmtBs(stats.tips) }}
                </p>
            </div>

            <div
                class="rounded-2xl border border-purple-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Ticket Promedio</span
                    >
                    <span class="text-lg">📈</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-purple-400">
                    {{ fmtBs(stats.average_ticket) }}
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    Consumo medio por orden pagada
                </p>
            </div>

            <div
                class="rounded-2xl border border-amber-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Comensales &amp; Mesas</span
                    >
                    <span class="text-lg">🍽️</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-amber-400">
                    {{ stats.total_diners.toLocaleString('en-US') }} personas
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    {{ stats.total_orders }} órdenes cerradas en el periodo
                </p>
            </div>

            <div
                class="rounded-2xl border border-cyan-500/30 bg-slate-900/90 p-5 shadow-xl"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-400"
                        >Valoración Inventario (CPP)</span
                    >
                    <span class="text-lg">📦</span>
                </div>
                <p class="mt-2 font-mono text-2xl font-black text-cyan-400">
                    {{ fmtBs(stats.inventory_valuation) }}
                </p>
                <p class="mt-1 text-xs text-slate-400">
                    Costo Promedio Ponderado de Insumos y Stock
                </p>
            </div>
        </section>

        <!-- Charts Row -->
        <section class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <SalesTrendChart :series="salesTrend" />
            <StationDoughnutChart :series="stationSales" />
        </section>

        <!-- Top Products Ranking -->
        <section class="space-y-3">
            <div>
                <h2 class="text-base font-black text-white">
                    Top Productos Más Vendidos &amp; Rendimiento
                </h2>
                <p class="text-xs text-slate-400">
                    Ranking de platillos y bebidas por unidades vendidas e
                    ingresos en el periodo
                </p>
            </div>

            <AdminDataTable
                :columns="topColumns"
                :paginator="topProducts"
                :search="state.search"
                :sort="state.sort"
                :direction="state.direction"
                :per-page="state.per_page"
                :per-page-options="[5, 10, 25]"
                :show-actions-column="false"
                search-placeholder="Buscar platillo o categoría..."
                @update:search="
                    (v) => {
                        state.search = v;
                        reloadDashboard();
                    }
                "
                @update:sort="
                    (s) => {
                        state.sort = s.sort;
                        state.direction = s.direction;
                        reloadDashboard();
                    }
                "
                @update:per-page="
                    (n) => {
                        state.per_page = n;
                        reloadDashboard();
                    }
                "
                @update:page="onPageVisit"
            >
                <template #cell-name="{ row }">
                    <span class="font-bold text-white">{{ row.name }}</span>
                </template>
                <template #cell-category_name="{ row }">
                    <span
                        class="rounded-full border border-slate-700 bg-slate-800 px-2.5 py-0.5 text-[11px] font-semibold text-slate-300"
                    >
                        {{ row.category_name }}
                    </span>
                </template>
                <template #cell-station="{ row }">
                    <span
                        class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                        :class="
                            row.station === 'kitchen'
                                ? 'border-orange-500/40 bg-orange-500/15 text-orange-300'
                                : 'border-cyan-500/40 bg-cyan-500/15 text-cyan-300'
                        "
                    >
                        {{ row.station === 'kitchen' ? '🍳 Cocina' : '🍸 Bar' }}
                    </span>
                </template>
                <template #cell-price="{ row }">
                    <span class="font-mono">{{ fmtBs(row.price) }}</span>
                </template>
                <template #cell-sold_units="{ row }">
                    <span class="font-mono font-bold text-white">{{
                        row.sold_units
                    }}</span>
                </template>
                <template #cell-total_revenue="{ row }">
                    <span class="font-mono font-bold text-emerald-300">{{
                        fmtBs(row.total_revenue)
                    }}</span>
                </template>
                <template #cell-available_stock="{ row }">
                    <span
                        class="rounded-full border px-2.5 py-0.5 font-mono text-[11px] font-bold"
                        :class="
                            row.available_stock <= 5
                                ? 'border-rose-500/40 bg-rose-500/15 text-rose-300'
                                : 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                        "
                    >
                        {{ row.available_stock.toFixed(2) }}
                    </span>
                </template>
            </AdminDataTable>
        </section>
    </AdminLayout>
</template>
