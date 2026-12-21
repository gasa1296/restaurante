<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import CatalogImportModal from '@/components/admin/CatalogImportModal.vue';
import type {
    AdminColumnDef,
    PaginatedData,
    RawMaterialItem,
} from '@/types/admin';

const props = defineProps<{
    rawMaterials: PaginatedData<RawMaterialItem>;
    filters: {
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
        per_page: number;
    };
    can_manage_catalog: boolean;
    can_adjust_stock: boolean;
}>();

const state = reactive({ ...props.filters });
const selectedIds = ref<number[]>([]);
const showImportModal = ref(false);
const deleteTarget = ref<RawMaterialItem | null>(null);
const showBulkDelete = ref(false);
const deleteProcessing = ref(false);

const reload = () => {
    router.get(
        '/admin/raw-materials',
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
    router.delete(`/admin/raw-materials/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteTarget.value = null;
        },
    });
};

const confirmBulkDelete = () => {
    deleteProcessing.value = true;
    router.delete('/admin/raw-materials/bulk-destroy', {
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
    { key: 'name', label: 'Nombre del Insumo', sortable: true },
    { key: 'code', label: 'Código', sortable: true },
    { key: 'unit_of_measure', label: 'Unidad de Medida', sortable: true },
    {
        key: 'current_stock',
        label: 'Stock Actual',
        sortable: true,
        align: 'right',
    },
    {
        key: 'minimum_stock',
        label: 'Stock Mínimo',
        sortable: true,
        align: 'right',
    },
    {
        key: 'average_cost',
        label: 'Costo Promedio (CPP)',
        sortable: true,
        align: 'right',
    },
    { key: 'is_active', label: 'Activo', align: 'center' },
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
    <AdminLayout title="Materias Primas">
        <AdminPageHeader
            title="Materias Primas"
            subtitle="Insumos base, costos promedio ponderados (CPP) y niveles de reposición."
        >
            <template #actions>
                <a
                    href="/admin/catalog/template"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800"
                >
                    <span>📄</span>
                    <span>Plantilla JSON</span>
                </a>
                <a
                    href="/admin/catalog/export"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800"
                >
                    <span>⬇️</span>
                    <span>Exportar JSON</span>
                </a>
                <button
                    v-if="can_manage_catalog"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-amber-500/40 bg-amber-500/15 px-3.5 py-2 text-xs font-bold text-amber-300 transition hover:bg-amber-500/25"
                    @click="showImportModal = true"
                >
                    <span>⬆️</span>
                    <span>Subir Catálogo JSON</span>
                </button>
                <Link
                    v-if="can_manage_catalog"
                    href="/admin/raw-materials/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nueva Materia Prima</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="rawMaterials"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :selectable="can_manage_catalog"
            :selected-ids="selectedIds"
            :show-actions-column="can_manage_catalog"
            search-placeholder="Buscar insumo, código o unidad..."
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
            <template #cell-code="{ row }">
                <span class="font-mono text-[11px] text-slate-400">{{
                    row.code
                }}</span>
            </template>
            <template #cell-current_stock="{ row }">
                <span class="font-mono font-bold text-white">{{
                    row.current_stock.toFixed(3)
                }}</span>
            </template>
            <template #cell-minimum_stock="{ row }">
                <span class="font-mono">{{
                    row.minimum_stock.toFixed(3)
                }}</span>
            </template>
            <template #cell-average_cost="{ row }">
                <span class="font-mono text-emerald-300"
                    >Bs. {{ row.average_cost.toFixed(2) }}</span
                >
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
                    :href="`/admin/raw-materials/${row.id}/edit`"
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

        <CatalogImportModal
            :open="showImportModal"
            @close="showImportModal = false"
        />

        <ConfirmModal
            :open="deleteTarget !== null"
            title="Eliminar materia prima"
            :message="`¿Deseas eliminar '${deleteTarget?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmDelete"
        />

        <ConfirmModal
            :open="showBulkDelete"
            title="Eliminar materias primas"
            :message="`¿Deseas eliminar ${selectedIds.length} materia(s) prima(s) seleccionada(s)?`"
            confirm-label="Eliminar seleccionadas"
            :processing="deleteProcessing"
            @close="showBulkDelete = false"
            @confirm="confirmBulkDelete"
        />
    </AdminLayout>
</template>
