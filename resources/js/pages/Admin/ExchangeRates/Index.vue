<script setup lang="ts">
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import type {
    AdminColumnDef,
    ExchangeRateRow,
    PaginatedData,
} from '@/types/admin';

const props = defineProps<{
    rates: PaginatedData<ExchangeRateRow>;
    filters: {
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_sync: boolean;
}>();

const state = reactive({ ...props.filters });
const syncing = ref(false);

const reload = () => {
    router.get(
        '/admin/exchange-rates',
        {
            search: state.search || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const syncRates = () => {
    syncing.value = true;
    router.post(
        '/admin/exchange-rates/sync',
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                syncing.value = false;
            },
        },
    );
};

const columns: AdminColumnDef[] = [
    { key: 'currency', label: 'Moneda Extranjera', sortable: true },
    {
        key: 'rate',
        label: 'Tasa en Bolívares (VES)',
        sortable: true,
        align: 'right',
    },
    { key: 'source', label: 'Fuente / Origen', sortable: true },
    { key: 'fetched_at', label: 'Fecha de Consulta', sortable: true },
    {
        key: 'created_at',
        label: 'Registrado el',
        sortable: true,
        defaultHidden: true,
    },
];
</script>

<template>
    <AdminLayout title="Tasas de Cambio">
        <AdminPageHeader
            title="Tasas de Cambio (BCV)"
            subtitle="Historial y sincronización oficial de tasas USD y EUR respecto al Bolívar (VES)."
        >
            <template v-if="can_sync" #actions>
                <button
                    type="button"
                    :disabled="syncing"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400 disabled:opacity-50"
                    @click="syncRates"
                >
                    <span>🔄</span>
                    <span>{{
                        syncing
                            ? 'Sincronizando...'
                            : 'Sincronizar Tasas Oficiales'
                    }}</span>
                </button>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="rates"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :show-actions-column="false"
            search-placeholder="Buscar moneda o fuente..."
            @update:search="
                (v) => {
                    state.search = v;
                    reload();
                }
            "
            @update:sort="
                (s) => {
                    state.sort = s.sort;
                    state.direction = s.direction;
                    reload();
                }
            "
            @update:per-page="
                (n) => {
                    state.per_page = n;
                    reload();
                }
            "
            @update:page="
                (url) =>
                    router.visit(url, {
                        preserveState: true,
                        preserveScroll: true,
                    })
            "
        >
            <template #cell-currency="{ row }">
                <span
                    class="inline-flex rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 font-mono text-[11px] font-bold text-emerald-300"
                >
                    {{ row.currency }}
                </span>
            </template>
            <template #cell-rate="{ row }">
                <span class="font-mono font-bold text-white">
                    {{ row.rate.toFixed(4) }} Bs.
                </span>
            </template>
            <template #cell-source="{ row }">
                <span
                    class="inline-flex rounded-full border border-sky-500/40 bg-sky-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-sky-300"
                >
                    {{ row.source }}
                </span>
            </template>
        </AdminDataTable>
    </AdminLayout>
</template>
