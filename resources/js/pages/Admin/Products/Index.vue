<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import AdminDataTable from '@/components/admin/AdminDataTable.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import CatalogImportModal from '@/components/admin/CatalogImportModal.vue';
import UpdateStockModal from '@/components/admin/UpdateStockModal.vue';
import type { AdminColumnDef, PaginatedData, ProductItem } from '@/types/admin';

const props = defineProps<{
    products: PaginatedData<ProductItem>;
    filters: {
        search: string;
        inventory_type: string;
        station: string;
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
const stockTarget = ref<ProductItem | null>(null);
const deleteTarget = ref<ProductItem | null>(null);
const showBulkDelete = ref(false);
const deleteProcessing = ref(false);

const reload = () => {
    router.get(
        '/admin/products',
        {
            search: state.search || undefined,
            inventory_type: state.inventory_type || undefined,
            station: state.station || undefined,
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
    router.delete(`/admin/products/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteTarget.value = null;
        },
    });
};

const confirmBulkDelete = () => {
    deleteProcessing.value = true;
    router.delete('/admin/products/bulk-destroy', {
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

const inventoryLabel = (type: string) => {
    switch (type) {
        case 'compound_product':
            return 'Receta / Compuesto';
        case 'simple_product':
            return 'Producto Directo';
        case 'raw_material':
            return 'Insumo / Materia Prima';
        default:
            return type;
    }
};

const columns: AdminColumnDef[] = [
    { key: 'category_name', label: 'Categoría' },
    { key: 'name', label: 'Platillo / Producto', sortable: true },
    { key: 'sku', label: 'SKU', sortable: true },
    { key: 'price', label: 'Precio Venta', sortable: true, align: 'right' },
    { key: 'tax_rate', label: 'IVA', sortable: true, align: 'center' },
    { key: 'calculated_cost', label: 'Costo Unitario (CPP)', align: 'right' },
    { key: 'gross_profit', label: 'Ganancia Bruta', align: 'right' },
    { key: 'gross_margin', label: 'Margen %', align: 'center' },
    { key: 'inventory_type', label: 'Tipo de Inventario' },
    { key: 'recipes_count', label: 'Ingredientes', align: 'center' },
    { key: 'station', label: 'Estación' },
    {
        key: 'unit_of_measure',
        label: 'Unidad',
        sortable: true,
        align: 'center',
    },
    {
        key: 'current_stock',
        label: 'Stock Actual',
        sortable: true,
        align: 'right',
    },
    {
        key: 'minimum_stock',
        label: 'Stock Mínimo',
        align: 'right',
        defaultHidden: true,
    },
    { key: 'image_display_url', label: 'Imagen', align: 'center' },
    { key: 'is_active', label: 'Activo', align: 'center' },
    {
        key: 'allow_notes',
        label: 'Notas de Cocina',
        align: 'center',
        defaultHidden: true,
    },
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
    <AdminLayout title="Productos / Platillos">
        <AdminPageHeader
            title="Productos / Platillos"
            subtitle="Catálogo completo, precios multimoneda, costos CPP, márgenes y recetas BOM."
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
                    href="/admin/products/create"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>+</span>
                    <span>Nuevo Producto</span>
                </Link>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :paginator="products"
            :search="state.search"
            :sort="state.sort"
            :direction="state.direction"
            :per-page="state.per_page"
            :selectable="can_manage_catalog"
            :selected-ids="selectedIds"
            :show-actions-column="can_manage_catalog || can_adjust_stock"
            search-placeholder="Buscar platillo, SKU o categoría..."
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
                    v-model="state.inventory_type"
                    aria-label="Filtrar por tipo de ítem"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todos los tipos</option>
                    <option value="compound_product">Receta / Compuesto</option>
                    <option value="simple_product">Producto Directo</option>
                    <option value="raw_material">Insumo / Materia Prima</option>
                </select>
                <select
                    v-model="state.station"
                    aria-label="Filtrar por estación"
                    class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="reload"
                >
                    <option value="">Todas las estaciones</option>
                    <option value="kitchen">Cocina</option>
                    <option value="bar">Barra / Bebidas</option>
                </select>
            </template>

            <template #cell-name="{ row }">
                <span class="font-bold text-white">{{ row.name }}</span>
            </template>
            <template #cell-sku="{ row }">
                <span class="font-mono text-[11px] text-slate-400">{{
                    row.sku
                }}</span>
            </template>
            <template #cell-price="{ row }">
                <div class="text-right">
                    <span class="block font-mono font-bold text-white">
                        {{ row.price.toFixed(2) }} {{ row.currency }}
                    </span>
                    <span class="block font-mono text-[10px] text-slate-400">
                        Bs. {{ row.price_ves.toFixed(2) }} | ${{
                            row.price_usd.toFixed(2)
                        }}
                        | €{{ row.price_eur.toFixed(2) }}
                    </span>
                </div>
            </template>
            <template #cell-tax_rate="{ row }">
                <span
                    class="inline-flex rounded-full border px-2 py-0.5 font-mono text-[11px] font-bold"
                    :class="
                        row.tax_rate === 0
                            ? 'border-slate-700 bg-slate-800 text-slate-300'
                            : row.tax_rate <= 8
                              ? 'border-sky-500/40 bg-sky-500/15 text-sky-300'
                              : 'border-amber-500/40 bg-amber-500/15 text-amber-300'
                    "
                >
                    {{ row.tax_rate.toFixed(1) }}%
                </span>
            </template>
            <template #cell-calculated_cost="{ row }">
                <span class="font-mono"
                    >Bs. {{ row.calculated_cost.toFixed(2) }}</span
                >
            </template>
            <template #cell-gross_profit="{ row }">
                <span class="font-mono"
                    >Bs. {{ row.gross_profit.toFixed(2) }}</span
                >
            </template>
            <template #cell-gross_margin="{ row }">
                <span
                    class="inline-flex rounded-full border px-2 py-0.5 font-mono text-[11px] font-bold"
                    :class="
                        row.margin_color === 'success'
                            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                            : row.margin_color === 'warning'
                              ? 'border-amber-500/40 bg-amber-500/15 text-amber-300'
                              : 'border-rose-500/40 bg-rose-500/15 text-rose-300'
                    "
                >
                    {{ row.gross_margin }}%
                </span>
            </template>
            <template #cell-inventory_type="{ row }">
                <span
                    class="inline-flex rounded-full border border-slate-700 bg-slate-800 px-2 py-0.5 text-[11px] font-semibold text-slate-200"
                >
                    {{ inventoryLabel(row.inventory_type) }}
                </span>
            </template>
            <template #cell-recipes_count="{ row }">
                <span
                    v-if="row.inventory_type === 'compound_product'"
                    class="inline-flex rounded-full border border-sky-500/40 bg-sky-500/15 px-2 py-0.5 text-[11px] font-bold text-sky-300"
                >
                    {{ row.recipes_count }} insumos
                </span>
                <span v-else class="text-slate-500">-</span>
            </template>
            <template #cell-station="{ row }">
                <span
                    class="inline-flex rounded-full border px-2 py-0.5 text-[11px] font-bold"
                    :class="
                        row.station === 'kitchen'
                            ? 'border-orange-500/40 bg-orange-500/15 text-orange-300'
                            : 'border-cyan-500/40 bg-cyan-500/15 text-cyan-300'
                    "
                >
                    {{
                        row.station === 'kitchen' ? 'Cocina' : 'Barra / Bebidas'
                    }}
                </span>
            </template>
            <template #cell-unit_of_measure="{ row }">
                <span
                    class="rounded-md border border-slate-700 bg-slate-950 px-2 py-0.5 font-mono text-[11px]"
                >
                    {{ row.unit_of_measure }}
                </span>
            </template>
            <template #cell-current_stock="{ row }">
                <span class="font-mono font-bold text-white">{{
                    row.available_stock.toFixed(2)
                }}</span>
            </template>
            <template #cell-minimum_stock="{ row }">
                <span class="font-mono">{{
                    row.minimum_stock.toFixed(2)
                }}</span>
            </template>
            <template #cell-image_display_url="{ row }">
                <img
                    v-if="row.image_display_url"
                    :src="row.image_display_url"
                    :alt="row.name"
                    class="mx-auto h-9 w-9 rounded-lg object-cover ring-1 ring-slate-700"
                />
                <span v-else class="text-slate-600">-</span>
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
            <template #cell-allow_notes="{ row }">
                <span>{{ row.allow_notes ? 'Sí' : 'No' }}</span>
            </template>
            <template #actions="{ row }">
                <button
                    v-if="row.can_update_stock"
                    type="button"
                    class="cursor-pointer rounded-lg border border-sky-500/40 bg-sky-500/15 px-2.5 py-1 text-[11px] font-semibold text-sky-300 hover:bg-sky-500/25"
                    @click="stockTarget = row"
                >
                    Stock
                </button>
                <Link
                    v-if="can_manage_catalog"
                    :href="`/admin/products/${row.id}/edit`"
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

        <CatalogImportModal
            :open="showImportModal"
            @close="showImportModal = false"
        />

        <UpdateStockModal
            :open="stockTarget !== null"
            :product="stockTarget"
            @close="stockTarget = null"
        />

        <ConfirmModal
            :open="deleteTarget !== null"
            title="Eliminar producto"
            :message="`¿Deseas eliminar el producto '${deleteTarget?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmDelete"
        />

        <ConfirmModal
            :open="showBulkDelete"
            title="Eliminar productos seleccionados"
            :message="`¿Deseas eliminar los productos seleccionados? Los productos con ventas asociadas serán omitidos.`"
            confirm-label="Eliminar seleccionados"
            :processing="deleteProcessing"
            @close="showBulkDelete = false"
            @confirm="confirmBulkDelete"
        />
    </AdminLayout>
</template>
