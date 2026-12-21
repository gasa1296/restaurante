<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import type { AdminColumnDef, InvoiceRow, PaginatedData } from '@/types/admin';

const props = defineProps<{
    invoices: PaginatedData<InvoiceRow>;
    paymentMethods: Record<string, string>;
    filters: {
        search: string;
        payment_method: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
}>();

const state = reactive({ ...props.filters });

const reload = () => {
    router.get(
        '/admin/invoices',
        {
            search: state.search || undefined,
            payment_method: state.payment_method || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const methodColor = (method: string) => {
    if (['cash', 'cash_usd', 'cash_eur'].includes(method)) {
        return 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300';
    }
    if (['pago_movil', 'card'].includes(method)) {
        return 'border-sky-500/40 bg-sky-500/15 text-sky-300';
    }
    if (method === 'split') {
        return 'border-amber-500/40 bg-amber-500/15 text-amber-300';
    }
    if (['cashea', 'binance_pay'].includes(method)) {
        return 'border-purple-500/40 bg-purple-500/15 text-purple-300';
    }
    return 'border-slate-700 bg-slate-800 text-slate-300';
};

const columns: AdminColumnDef[] = [
    { key: 'invoice_number', label: 'N° Factura', sortable: true },
    { key: 'control_number', label: 'N° Control SENIAT', sortable: true },
    { key: 'order_code', label: 'Comanda' },
    { key: 'table_identifier', label: 'Mesa' },
    { key: 'customer_name', label: 'Razón Social / Cliente' },
    { key: 'customer_identification', label: 'RIF / Cédula' },
    { key: 'payment_method', label: 'Método de Pago' },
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
        label: 'IGTF (3%)',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'tip',
        label: 'Propina / Servicio',
        sortable: true,
        align: 'right',
        defaultHidden: true,
    },
    {
        key: 'total',
        label: 'Total Facturado',
        sortable: true,
        align: 'right',
    },
    { key: 'created_at', label: 'Fecha y Hora', sortable: true },
];
</script>

<template>
    <AdminLayout title="Facturas / Tickets">
        <AdminPageHeader
            title="Facturas / Tickets Fiscales"
            subtitle="Registro fiscal inmutable de facturación SENIAT (LIVA / IGTF)."
        />

        <AdminDataTable
            :columns="columns"
            :paginator="invoices"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            search-placeholder="Buscar por factura, control, comanda, cliente o RIF..."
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
                    v-model="state.payment_method"
                    aria-label="Filtrar por método de pago"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todos los métodos</option>
                    <option
                        v-for="(label, key) in paymentMethods"
                        :key="key"
                        :value="key"
                    >
                        {{ label }}
                    </option>
                </select>
            </template>

            <template #cell-invoice_number="{ row }">
                <span class="font-mono font-bold text-white">{{
                    row.invoice_number
                }}</span>
            </template>
            <template #cell-control_number="{ row }">
                <span class="font-mono text-slate-300">{{
                    row.control_number
                }}</span>
            </template>
            <template #cell-order_code="{ row }">
                <span class="font-mono text-slate-300">{{
                    row.order_code
                }}</span>
            </template>
            <template #cell-payment_method="{ row }">
                <span
                    class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                    :class="methodColor(row.payment_method)"
                >
                    {{ row.payment_method_label }}
                </span>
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
            <template #cell-tip="{ row }">
                <span class="font-mono">Bs. {{ row.tip.toFixed(2) }}</span>
            </template>
            <template #cell-total="{ row }">
                <span class="font-mono font-bold text-emerald-300">
                    Bs. {{ row.total.toFixed(2) }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    :href="`/admin/invoices/${row.id}`"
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
