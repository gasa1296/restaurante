<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import type { AdminColumnDef, AreaItem, PaginatedData } from '@/types/admin';

const props = defineProps<{
    areas: PaginatedData<AreaItem>;
    filters: {
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_manage: boolean;
}>();

const state = reactive({ ...props.filters });
const selectedIds = ref<number[]>([]);
const deleteTarget = ref<AreaItem | null>(null);
const showBulkDelete = ref(false);
const deleteProcessing = ref(false);

const reload = () => {
    router.get(
        '/admin/areas',
        {
            search: state.search || undefined,
            sort: state.sort,
            direction: state.direction,
            per_page: state.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleteProcessing.value = true;
    router.delete(`/admin/areas/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteTarget.value = null;
        },
    });
};

const confirmBulkDelete = () => {
    deleteProcessing.value = true;
    router.delete('/admin/areas/bulk-destroy', {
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
    { key: 'name', label: 'Nombre', sortable: true },
    { key: 'sort_order', label: 'Orden', sortable: true, align: 'right' },
    { key: 'dining_tables_count', label: 'Mesas', align: 'center' },
    { key: 'is_active', label: 'Activa', sortable: true, align: 'center' },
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
    <AdminLayout title="Áreas del Restaurante">
        <AdminPageHeader
            title="Áreas"
            subtitle="Zonas y salones del restaurante (Terraza, Salón Principal, Barra, VIP)."
        >
            <template v-if="can_manage" #actions>
                <Link
                    href="/admin/areas/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nueva Área</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="areas"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :selectable="can_manage"
            :selected-ids="selectedIds"
            :show-actions-column="can_manage"
            search-placeholder="Buscar área por nombre..."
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
            <template #cell-dining_tables_count="{ row }">
                <span
                    class="rounded-full border border-sky-500/40 bg-sky-500/15 px-2.5 py-0.5 font-mono text-[11px] font-bold text-sky-300"
                >
                    {{ row.dining_tables_count ?? 0 }}
                </span>
            </template>
            <template #cell-is_active="{ row }">
                <span
                    class="inline-flex rounded-full border px-2 py-0.5 text-[11px] font-bold"
                    :class="
                        row.is_active
                            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                            : 'border-rose-500/40 bg-rose-500/15 text-rose-300'
                    "
                >
                    {{ row.is_active ? 'Sí' : 'No' }}
                </span>
            </template>
            <template #actions="{ row }">
                <Link
                    :href="`/admin/areas/${row.id}/edit`"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                >
                    Editar
                </Link>
                <button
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
            title="Eliminar área"
            :message="`¿Estás seguro de eliminar el área '${deleteTarget?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmDelete"
        />

        <ConfirmModal
            :open="showBulkDelete"
            title="Eliminar áreas seleccionadas"
            :message="`¿Estás seguro de eliminar ${selectedIds.length} área(s) seleccionada(s)?`"
            confirm-label="Eliminar seleccionadas"
            :processing="deleteProcessing"
            @close="showBulkDelete = false"
            @confirm="confirmBulkDelete"
        />
    </AdminLayout>
</template>
