<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import type { AdminColumnDef, PaginatedData, PrebillRow } from '@/types/admin';

const props = defineProps<{
    prebills: PaginatedData<PrebillRow>;
    users: Array<{ id: number; name: string }>;
    filters: {
        search: string;
        user_id: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
}>();

const state = reactive({ ...props.filters });

const reload = () => {
    router.get(
        '/admin/prebills',
        {
            search: state.search || undefined,
            user_id: state.user_id || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const columns: AdminColumnDef[] = [
    { key: 'code', label: 'N° Precuenta', sortable: true },
    { key: 'order_code', label: 'Comanda' },
    { key: 'table_identifier', label: 'Mesa' },
    { key: 'customer_name', label: 'Razón Social / Cliente' },
    { key: 'customer_identification', label: 'RIF / Cédula' },
    { key: 'emitted_by', label: 'Emitido Por' },
    { key: 'items_count', label: 'Ítems', sortable: true, align: 'center' },
    {
        key: 'exempt_amount',
        label: 'Exento (E)',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'taxable_base',
        label: 'Base Imponible',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'subtotal',
        label: 'Subtotal',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'tax',
        label: 'IVA',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'igtf_amount',
        label: 'IGTF Ref. (3%)',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'total',
        label: 'Total Precuenta',
        sortable: true,
        align: 'right',
    },
    { key: 'created_at', label: 'Fecha y Hora', sortable: true },
];
</script>

<template>
    <AdminLayout title="Precuentas">
        <AdminPageHeader
            title="Precuentas"
            subtitle="Registro inmutable de precuentas emitidas con estructura fiscal homologada SENIAT."
        />

        <AdminDataTable
            :columns="columns"
            :paginator="prebills"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            search-placeholder="Buscar por precuenta, comanda, cliente o RIF..."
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
            <template #filters>
                <select
                    v-model="state.user_id"
                    aria-label="Filtrar por usuario emisor"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todos los usuarios</option>
                    <option
                        v-for="u in users"
                        :key="u.id"
                        :value="String(u.id)"
                    >
                        {{ u.name }}
                    </option>
                </select>
            </template>

            <template #cell-code="{ row }">
                <span class="font-mono font-bold text-white">{{
                    row.code
                }}</span>
            </template>
            <template #cell-order_code="{ row }">
                <span class="font-mono text-slate-300">{{
                    row.order_code
                }}</span>
            </template>
            <template #cell-exempt_amount="{ row }">
                <span class="font-mono"
                    >Bs. {{ row.exempt_amount.toFixed(2) }}</span
                >
            </template>
            <template #cell-taxable_base="{ row }">
                <span class="font-mono"
                    >Bs. {{ row.taxable_base.toFixed(2) }}</span
                >
            </template>
            <template #cell-subtotal="{ row }">
                <span class="font-mono">Bs. {{ row.subtotal.toFixed(2) }}</span>
            </template>
            <template #cell-tax="{ row }">
                <span class="font-mono">Bs. {{ row.tax.toFixed(2) }}</span>
            </template>
            <template #cell-igtf_amount="{ row }">
                <span class="font-mono"
                    >Bs. {{ row.igtf_amount.toFixed(2) }}</span
                >
            </template>
            <template #cell-total="{ row }">
                <span class="font-mono font-bold text-amber-300">
                    Bs. {{ row.total.toFixed(2) }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    :href="`/admin/prebills/${row.id}`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-sky-500/50 hover:text-sky-300"
                >
                    Ver
                </Link>
                <a
                    :href="row.print_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                >
                    Imprimir PDF
                </a>
            </template>
        </AdminDataTable>
    </AdminLayout>
</template>
