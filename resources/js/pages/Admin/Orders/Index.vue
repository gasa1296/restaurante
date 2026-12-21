<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import type {
    AdminColumnDef,
    OrderItemRow,
    PaginatedData,
} from '@/types/admin';

const props = defineProps<{
    orders: PaginatedData<OrderItemRow>;
    tables: Array<{ id: number; identifier: string }>;
    filters: {
        search: string;
        status: string;
        type: string;
        dining_table_id: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_create: boolean;
}>();

const state = reactive({ ...props.filters });

const reload = () => {
    router.get(
        '/admin/orders',
        {
            search: state.search || undefined,
            status: state.status || undefined,
            type: state.type || undefined,
            dining_table_id: state.dining_table_id || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const typeLabel = (type: string) => {
    switch (type) {
        case 'dine_in':
            return '🍽️ Mesa';
        case 'takeaway':
            return '🥡 Para Llevar';
        case 'delivery':
            return '🛵 Delivery';
        default:
            return type;
    }
};

const statusBadge = (status: string) => {
    switch (status) {
        case 'active':
            return {
                label: 'Abierta / En Curso',
                cls: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
            };
        case 'billed':
            return {
                label: 'Precuenta Emitida',
                cls: 'border-sky-500/40 bg-sky-500/15 text-sky-300',
            };
        case 'paid':
            return {
                label: 'Cobrada / Cerrada',
                cls: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
            };
        case 'cancelled':
            return {
                label: 'Cancelada',
                cls: 'border-rose-500/40 bg-rose-500/15 text-rose-300',
            };
        default:
            return {
                label: status,
                cls: 'border-slate-700 bg-slate-800 text-slate-300',
            };
    }
};

const columns: AdminColumnDef[] = [
    { key: 'code', label: 'N° Comanda', sortable: true },
    { key: 'table_identifier', label: 'Mesa' },
    { key: 'waiter_name', label: 'Mesonero / Responsable' },
    { key: 'customer_name', label: 'Cliente' },
    { key: 'type', label: 'Tipo de Servicio' },
    { key: 'status', label: 'Estado' },
    { key: 'items_count', label: 'Ítems', sortable: true, align: 'center' },
    { key: 'prebills_count', label: 'Precuentas', align: 'center' },
    { key: 'total', label: 'Total', sortable: true, align: 'right' },
    { key: 'opened_at', label: 'Apertura', sortable: true },
    {
        key: 'closed_at',
        label: 'Cierre',
        sortable: true,
        defaultHidden: true,
    },
];
</script>

<template>
    <AdminLayout title="Órdenes">
        <AdminPageHeader
            title="Órdenes / Comandas"
            subtitle="Control histórico y activo de comandas de mesa, para llevar y delivery."
        >
            <template v-if="can_create" #actions>
                <Link
                    href="/admin/orders/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nueva Comanda</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="orders"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            search-placeholder="Buscar por comanda, mesa, mesonero o cliente..."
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
                    v-model="state.status"
                    aria-label="Filtrar por estado"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todos los estados</option>
                    <option value="active">Abiertas / En Curso</option>
                    <option value="billed">Precuenta Emitida</option>
                    <option value="paid">Cobradas / Cerradas</option>
                    <option value="cancelled">Canceladas</option>
                </select>
                <select
                    v-model="state.type"
                    aria-label="Filtrar por tipo de servicio"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todos los servicios</option>
                    <option value="dine_in">Mesa</option>
                    <option value="takeaway">Para Llevar</option>
                    <option value="delivery">Delivery</option>
                </select>
                <select
                    v-model="state.dining_table_id"
                    aria-label="Filtrar por mesa"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todas las mesas</option>
                    <option
                        v-for="t in tables"
                        :key="t.id"
                        :value="String(t.id)"
                    >
                        {{ t.identifier }}
                    </option>
                </select>
            </template>

            <template #cell-code="{ row }">
                <span class="font-mono font-bold text-white">{{
                    row.code
                }}</span>
            </template>
            <template #cell-type="{ row }">
                <span
                    class="inline-flex rounded-full border border-slate-700 bg-slate-800 px-2.5 py-0.5 text-[11px] font-semibold text-slate-200"
                >
                    {{ typeLabel(row.type) }}
                </span>
            </template>
            <template #cell-status="{ row }">
                <span
                    class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                    :class="statusBadge(row.status).cls"
                >
                    {{ statusBadge(row.status).label }}
                </span>
            </template>
            <template #cell-prebills_count="{ row }">
                <span
                    class="inline-flex rounded-full border px-2 py-0.5 font-mono text-[11px] font-bold"
                    :class="
                        row.prebills_count > 0
                            ? 'border-sky-500/40 bg-sky-500/15 text-sky-300'
                            : 'border-slate-700 bg-slate-800 text-slate-400'
                    "
                >
                    {{ row.prebills_count }}
                </span>
            </template>
            <template #cell-total="{ row }">
                <span class="font-mono font-bold text-emerald-300">
                    Bs. {{ row.total.toFixed(2) }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    v-if="row.can_edit"
                    :href="`/admin/orders/${row.id}/edit`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                >
                    Editar
                </Link>
                <span
                    v-else
                    class="text-[11px] font-semibold text-slate-500 italic"
                >
                    Cerrada
                </span>
            </template>
        </AdminDataTable>
    </AdminLayout>
</template>
