<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import { useToast } from '@/composables/useToast';
import type {
    AdminColumnDef,
    CustomerItem,
    PaginatedData,
} from '@/types/admin';

const props = defineProps<{
    customers: PaginatedData<CustomerItem>;
    filters: {
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_create: boolean;
    can_manage: boolean;
}>();

const toast = useToast();
const state = reactive({ ...props.filters });
const selectedIds = ref<number[]>([]);
const deleteTarget = ref<CustomerItem | null>(null);
const showBulkDelete = ref(false);
const deleteProcessing = ref(false);

const reload = () => {
    router.get(
        '/admin/customers',
        {
            search: state.search || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const copyValue = async (val: string | null, label: string) => {
    if (!val || !navigator.clipboard) return;
    await navigator.clipboard.writeText(val);
    toast.info(`${label} copiado: ${val}`);
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleteProcessing.value = true;
    router.delete(`/admin/customers/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteTarget.value = null;
        },
    });
};

const confirmBulkDelete = () => {
    deleteProcessing.value = true;
    router.delete('/admin/customers/bulk-destroy', {
        data: { ids: selectedIds.value },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        },
        onFinish: () => {
            deleteProcessing.value = false;
            showBulkDelete.value = false;
        },
    });
};

const columns: AdminColumnDef[] = [
    { key: 'name', label: 'Nombre / Razón Social', sortable: true },
    { key: 'identification_number', label: 'Cédula / RIF', sortable: true },
    { key: 'phone', label: 'Teléfono' },
    { key: 'email', label: 'Correo' },
    {
        key: 'orders_count',
        label: 'Comandas',
        sortable: true,
        align: 'center',
    },
    {
        key: 'invoices_count',
        label: 'Facturas',
        sortable: true,
        align: 'center',
    },
    { key: 'address', label: 'Dirección', defaultHidden: true },
    {
        key: 'created_at',
        label: 'Fecha de Registro',
        sortable: true,
        defaultHidden: true,
    },
];
</script>

<template>
    <AdminLayout title="Clientes">
        <AdminPageHeader
            title="Clientes"
            subtitle="Directorio de clientes y contribuyentes fiscales."
        >
            <template v-if="can_create" #actions>
                <Link
                    href="/admin/customers/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nuevo Cliente</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="customers"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :selectable="can_manage"
            :selected-ids="selectedIds"
            search-placeholder="Buscar por nombre, RIF/cédula, teléfono o correo..."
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
            @update:selected-ids="(ids) => (selectedIds = ids)"
            @bulk-delete="showBulkDelete = true"
        >
            <template #cell-name="{ row }">
                <span class="font-bold text-white">{{ row.name }}</span>
            </template>
            <template #cell-identification_number="{ row }">
                <button
                    type="button"
                    class="cursor-pointer rounded-md border border-slate-700 bg-slate-950 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                    title="Copiar Cédula/RIF"
                    @click="copyValue(row.identification_number, 'Cédula/RIF')"
                >
                    {{ row.identification_number || '-' }}
                </button>
            </template>
            <template #cell-phone="{ row }">
                <span>{{ row.phone || '-' }}</span>
            </template>
            <template #cell-email="{ row }">
                <button
                    v-if="row.email"
                    type="button"
                    class="cursor-pointer text-left text-slate-300 hover:text-amber-300"
                    title="Copiar correo"
                    @click="copyValue(row.email, 'Correo')"
                >
                    {{ row.email }}
                </button>
                <span v-else>-</span>
            </template>
            <template #cell-orders_count="{ row }">
                <span
                    class="rounded-full border border-sky-500/40 bg-sky-500/15 px-2 py-0.5 font-mono text-[11px] font-bold text-sky-300"
                >
                    {{ row.orders_count }}
                </span>
            </template>
            <template #cell-invoices_count="{ row }">
                <span
                    class="rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2 py-0.5 font-mono text-[11px] font-bold text-emerald-300"
                >
                    {{ row.invoices_count }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    :href="`/admin/customers/${row.id}`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-sky-500/50 hover:text-sky-300"
                >
                    Ver
                </Link>
                <Link
                    v-if="can_manage"
                    :href="`/admin/customers/${row.id}/edit`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                >
                    Editar
                </Link>
                <button
                    v-if="row.can_delete"
                    type="button"
                    class="cursor-pointer rounded-lg border border-rose-800/60 bg-rose-950/60 px-2.5 py-1 text-[11px] font-semibold text-rose-300 hover:bg-rose-900/70"
                    @click="deleteTarget = row"
                >
                    Eliminar
                </button>
            </template>
        </AdminDataTable>

        <ConfirmModal
            :open="deleteTarget !== null"
            title="Eliminar cliente"
            :message="`¿Deseas eliminar al cliente '${deleteTarget?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmDelete"
        />

        <ConfirmModal
            :open="showBulkDelete"
            title="Eliminar clientes seleccionados"
            :message="`¿Deseas eliminar los clientes seleccionados? Los clientes con facturas emitidas serán omitidos.`"
            confirm-label="Eliminar seleccionados"
            :processing="deleteProcessing"
            @close="showBulkDelete = false"
            @confirm="confirmBulkDelete"
        />
    </AdminLayout>
</template>
