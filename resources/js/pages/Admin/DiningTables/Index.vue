<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import type {
    AdminColumnDef,
    DiningTableItem,
    PaginatedData,
} from '@/types/admin';

const props = defineProps<{
    tables: PaginatedData<DiningTableItem>;
    areas: Array<{ id: number; name: string }>;
    filters: {
        search: string;
        area_id: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_manage: boolean;
}>();

const state = reactive({ ...props.filters });
const selectedIds = ref<number[]>([]);
const deleteTarget = ref<DiningTableItem | null>(null);
const showBulkDelete = ref(false);
const deleteProcessing = ref(false);

const reload = () => {
    router.get(
        '/admin/dining-tables',
        {
            search: state.search || undefined,
            area_id: state.area_id || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const statusBadge = (status: string) => {
    switch (status) {
        case 'available':
            return {
                label: 'Disponible',
                cls: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
            };
        case 'occupied':
            return {
                label: 'Ocupada',
                cls: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
            };
        case 'billed':
            return {
                label: 'Precuenta',
                cls: 'border-sky-500/40 bg-sky-500/15 text-sky-300',
            };
        case 'dirty':
            return {
                label: 'Sucia',
                cls: 'border-rose-500/40 bg-rose-500/15 text-rose-300',
            };
        case 'reserved':
            return {
                label: 'Reservada',
                cls: 'border-slate-600 bg-slate-800 text-slate-300',
            };
        default:
            return {
                label: status,
                cls: 'border-slate-700 bg-slate-800 text-slate-300',
            };
    }
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleteProcessing.value = true;
    router.delete(`/admin/dining-tables/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteTarget.value = null;
        },
    });
};

const confirmBulkDelete = () => {
    deleteProcessing.value = true;
    router.delete('/admin/dining-tables/bulk-destroy', {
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
    { key: 'area_name', label: 'Área' },
    { key: 'identifier', label: 'Identificador', sortable: true },
    { key: 'capacity', label: 'Capacidad', sortable: true, align: 'right' },
    { key: 'status', label: 'Estado', sortable: true },
    { key: 'position_x', label: 'Pos. X', sortable: true, align: 'right' },
    { key: 'position_y', label: 'Pos. Y', sortable: true, align: 'right' },
    {
        key: 'created_at',
        label: 'Creado el',
        sortable: true,
        defaultHidden: true,
    },
    {
        key: 'updated_at',
        label: 'Actualizado el',
        sortable: true,
        defaultHidden: true,
    },
];
</script>

<template>
    <AdminLayout title="Mesas">
        <AdminPageHeader
            title="Mesas"
            subtitle="Configuración de mesas, capacidad y ubicación por área."
        >
            <template v-if="can_manage" #actions>
                <Link
                    href="/admin/dining-tables/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nueva Mesa</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="tables"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :selectable="can_manage"
            :selected-ids="selectedIds"
            :show-actions-column="can_manage"
            search-placeholder="Buscar mesa, área o estado..."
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
            <template #filters>
                <select
                    v-model="state.area_id"
                    aria-label="Filtrar por área"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todas las áreas</option>
                    <option
                        v-for="area in areas"
                        :key="area.id"
                        :value="String(area.id)"
                    >
                        {{ area.name }}
                    </option>
                </select>
            </template>

            <template #cell-identifier="{ row }">
                <span class="font-bold text-white">{{ row.identifier }}</span>
            </template>
            <template #cell-status="{ row }">
                <span
                    class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                    :class="statusBadge(row.status).cls"
                >
                    {{ statusBadge(row.status).label }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    :href="`/admin/dining-tables/${row.id}/edit`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                >
                    Editar
                </Link>
                <button
                    v-if="!row.has_active_orders"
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
            title="Eliminar mesa"
            :message="`¿Deseas eliminar la mesa '${deleteTarget?.identifier ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmDelete"
        />

        <ConfirmModal
            :open="showBulkDelete"
            title="Eliminar mesas seleccionadas"
            :message="`¿Deseas eliminar ${selectedIds.length} mesa(s) seleccionada(s)?`"
            confirm-label="Eliminar seleccionadas"
            :processing="deleteProcessing"
            @close="showBulkDelete = false"
            @confirm="confirmBulkDelete"
        />
    </AdminLayout>
</template>
