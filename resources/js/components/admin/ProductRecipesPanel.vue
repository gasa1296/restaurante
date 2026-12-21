<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import type { RecipeCandidate, RecipeItem } from '@/types/admin';

const props = defineProps<{
    productId: number;
    recipes: RecipeItem[];
    candidates: RecipeCandidate[];
}>();

const selectedIds = ref<number[]>([]);
const showFormModal = ref(false);
const editingRecipe = ref<RecipeItem | null>(null);
const deleteTarget = ref<RecipeItem | null>(null);
const showBulkDeleteModal = ref(false);
const deleteProcessing = ref(false);

const form = useForm({
    ingredient_id: '' as string | number,
    quantity: 1.0,
    yield_factor: 1.0,
});

const openCreate = () => {
    editingRecipe.value = null;
    form.reset();
    form.ingredient_id = props.candidates[0]?.id ?? '';
    form.quantity = 1.0;
    form.yield_factor = 1.0;
    form.clearErrors();
    showFormModal.value = true;
};

const openEdit = (recipe: RecipeItem) => {
    editingRecipe.value = recipe;
    form.ingredient_id = recipe.ingredient_id;
    form.quantity = recipe.quantity;
    form.yield_factor = recipe.yield_factor;
    form.clearErrors();
    showFormModal.value = true;
};

const submitRecipe = () => {
    if (editingRecipe.value) {
        form.put(
            `/admin/products/${props.productId}/recipes/${editingRecipe.value.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    showFormModal.value = false;
                },
            },
        );
    } else {
        form.post(`/admin/products/${props.productId}/recipes`, {
            preserveScroll: true,
            onSuccess: () => {
                showFormModal.value = false;
            },
        });
    }
};

const confirmSingleDelete = () => {
    if (!deleteTarget.value) return;
    deleteProcessing.value = true;
    router.delete(
        `/admin/products/${props.productId}/recipes/${deleteTarget.value.id}`,
        {
            preserveScroll: true,
            onFinish: () => {
                deleteProcessing.value = false;
                deleteTarget.value = null;
            },
        },
    );
};

const confirmBulkDelete = () => {
    if (selectedIds.value.length === 0) return;
    deleteProcessing.value = true;
    router.delete(`/admin/products/${props.productId}/recipes/bulk-destroy`, {
        data: { ids: selectedIds.value },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        },
        onFinish: () => {
            deleteProcessing.value = false;
            showBulkDeleteModal.value = false;
        },
    });
};

const allSelected = computed(() => {
    if (props.recipes.length === 0) return false;
    return props.recipes.every((r) => selectedIds.value.includes(r.id));
});

const toggleAll = () => {
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = props.recipes.map((r) => r.id);
    }
};

const toggleOne = (id: number) => {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter((i) => i !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
};

const typeBadge = (type: string) => {
    switch (type) {
        case 'compound_product':
            return {
                label: 'Sub-receta / Compuesto',
                cls: 'border-purple-500/40 bg-purple-500/15 text-purple-300',
            };
        case 'simple_product':
            return {
                label: 'Producto Directo',
                cls: 'border-sky-500/40 bg-sky-500/15 text-sky-300',
            };
        case 'raw_material':
            return {
                label: 'Materia Prima / Insumo',
                cls: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
            };
        default:
            return {
                label: type,
                cls: 'border-slate-700 bg-slate-800 text-slate-300',
            };
    }
};

const totalBomCost = computed(() =>
    props.recipes.reduce((sum, r) => sum + r.total_cost, 0),
);
</script>

<template>
    <section
        class="rounded-2xl border border-slate-800 bg-slate-900/90 p-5 shadow-xl"
    >
        <div
            class="flex flex-col gap-3 border-b border-slate-800 pb-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h2 class="text-base font-black text-white">
                    Receta / Lista de Materiales (BOM)
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    Define los insumos, materias primas, productos directos o
                    sub-recetas compuestas que conforman este producto.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="selectedIds.length > 0"
                    type="button"
                    class="cursor-pointer rounded-xl border border-rose-500/40 bg-rose-500/15 px-3 py-2 text-xs font-bold text-rose-300 transition hover:bg-rose-500/25"
                    @click="showBulkDeleteModal = true"
                >
                    🗑️ Eliminar ({{ selectedIds.length }})
                </button>
                <button
                    type="button"
                    class="cursor-pointer rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                    @click="openCreate"
                >
                    + Agregar Ingrediente
                </button>
            </div>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-800">
            <table
                class="min-w-full divide-y divide-slate-800 text-left text-xs"
            >
                <thead
                    class="bg-slate-950 text-[11px] font-bold text-slate-400 uppercase"
                >
                    <tr>
                        <th class="w-10 px-3 py-2.5">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                aria-label="Seleccionar todos los ingredientes"
                                class="rounded border-slate-600 bg-slate-950 text-amber-500"
                                @change="toggleAll"
                            />
                        </th>
                        <th class="px-3 py-2.5">Ingrediente / Sub-Producto</th>
                        <th class="px-3 py-2.5">Tipo de Ítem</th>
                        <th class="px-3 py-2.5 text-right">Cantidad</th>
                        <th class="px-3 py-2.5 text-center">Unidad</th>
                        <th class="px-3 py-2.5 text-right">
                            Rendimiento (Yield)
                        </th>
                        <th class="px-3 py-2.5 text-right">Costo Unitario</th>
                        <th class="px-3 py-2.5 text-right">Costo Aportado</th>
                        <th class="px-3 py-2.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80 bg-slate-950/40">
                    <tr v-if="recipes.length === 0">
                        <td
                            colspan="9"
                            class="px-4 py-8 text-center text-xs text-slate-400"
                        >
                            Este producto compuesto aún no tiene ingredientes
                            registrados.
                        </td>
                    </tr>
                    <tr
                        v-for="r in recipes"
                        :key="r.id"
                        class="hover:bg-slate-800/40"
                    >
                        <td class="px-3 py-2.5">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(r.id)"
                                aria-label="Seleccionar ingrediente"
                                class="rounded border-slate-600 bg-slate-950 text-amber-500"
                                @change="toggleOne(r.id)"
                            />
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="block font-bold text-white">{{
                                r.ingredient_name
                            }}</span>
                            <span
                                class="block font-mono text-[10px] text-slate-400"
                                >SKU: {{ r.ingredient_sku }}</span
                            >
                        </td>
                        <td class="px-3 py-2.5">
                            <span
                                class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                :class="
                                    typeBadge(r.ingredient_inventory_type).cls
                                "
                            >
                                {{
                                    typeBadge(r.ingredient_inventory_type).label
                                }}
                            </span>
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-mono text-slate-200"
                        >
                            {{ r.quantity.toFixed(4) }}
                        </td>
                        <td class="px-3 py-2.5 text-center">
                            <span
                                class="rounded-md border border-slate-700 bg-slate-900 px-2 py-0.5 font-mono text-[10px] text-slate-300"
                            >
                                {{ r.unit_of_measure }}
                            </span>
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-mono text-slate-300"
                        >
                            {{ Math.round(r.yield_factor * 100) }}%
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-mono text-slate-300"
                        >
                            Bs. {{ r.unit_cost.toFixed(2) }}
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-mono font-bold text-emerald-300"
                        >
                            Bs. {{ r.total_cost.toFixed(2) }}
                        </td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="mr-1.5 cursor-pointer rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-200 hover:border-amber-500/50 hover:text-amber-300"
                                @click="openEdit(r)"
                            >
                                Editar
                            </button>
                            <button
                                type="button"
                                class="cursor-pointer rounded-lg border border-rose-800/60 bg-rose-950/60 px-2.5 py-1 text-[11px] font-semibold text-rose-300 hover:bg-rose-900/70"
                                @click="deleteTarget = r"
                            >
                                Eliminar
                            </button>
                        </td>
                    </tr>
                </tbody>
                <tfoot
                    v-if="recipes.length > 0"
                    class="bg-slate-950 text-xs font-bold text-slate-200"
                >
                    <tr>
                        <td colspan="7" class="px-3 py-2.5 text-right">
                            Costo Total de Receta (BOM):
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-mono text-emerald-300"
                        >
                            Bs. {{ totalBomCost.toFixed(2) }}
                        </td>
                        <td />
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Add / Edit Ingredient Modal -->
        <Teleport to="body">
            <div
                v-if="showFormModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-xs"
                role="dialog"
                aria-modal="true"
                aria-label="Ingrediente de Receta"
                @click.self="!form.processing && (showFormModal = false)"
            >
                <div
                    class="w-full max-w-lg rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
                >
                    <h3 class="text-base font-black text-white">
                        {{
                            editingRecipe
                                ? 'Editar Ingrediente de Receta'
                                : 'Agregar Ingrediente a la Receta'
                        }}
                    </h3>

                    <form class="mt-4 space-y-4" @submit.prevent="submitRecipe">
                        <div>
                            <label
                                class="mb-1 block text-xs font-semibold text-slate-300"
                            >
                                Ingrediente / Producto Base *
                            </label>
                            <select
                                v-model="form.ingredient_id"
                                required
                                class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                            >
                                <option
                                    v-for="cand in candidates"
                                    :key="cand.id"
                                    :value="cand.id"
                                >
                                    {{ cand.label }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors.ingredient_id"
                                class="mt-1 text-xs text-rose-400"
                            >
                                {{ form.errors.ingredient_id }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Cantidad Requerida *
                                </label>
                                <input
                                    v-model.number="form.quantity"
                                    type="number"
                                    step="0.0001"
                                    min="0.0001"
                                    required
                                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-amber-500 focus:outline-none"
                                />
                                <p
                                    v-if="form.errors.quantity"
                                    class="mt-1 text-xs text-rose-400"
                                >
                                    {{ form.errors.quantity }}
                                </p>
                            </div>

                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Factor de Rendimiento (Yield) *
                                </label>
                                <input
                                    v-model.number="form.yield_factor"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max="1"
                                    required
                                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-amber-500 focus:outline-none"
                                />
                                <p class="mt-1 text-[10px] text-slate-400">
                                    1.0 = 100% aprovechamiento. 0.90 = 10%
                                    merma.
                                </p>
                                <p
                                    v-if="form.errors.yield_factor"
                                    class="mt-1 text-xs text-rose-400"
                                >
                                    {{ form.errors.yield_factor }}
                                </p>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button
                                type="button"
                                :disabled="form.processing"
                                class="cursor-pointer rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                                @click="showFormModal = false"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="cursor-pointer rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50"
                            >
                                {{
                                    form.processing
                                        ? 'Guardando...'
                                        : 'Guardar Ingrediente'
                                }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <ConfirmModal
            :open="deleteTarget !== null"
            title="Eliminar ingrediente de receta"
            :message="`¿Deseas quitar '${deleteTarget?.ingredient_name ?? ''}' de esta receta? Se recalculará el costo del producto.`"
            confirm-label="Sí, eliminar"
            :processing="deleteProcessing"
            @close="deleteTarget = null"
            @confirm="confirmSingleDelete"
        />

        <ConfirmModal
            :open="showBulkDeleteModal"
            title="Eliminar ingredientes seleccionados"
            :message="`¿Deseas eliminar ${selectedIds.length} ingrediente(s) de esta receta? Se recalculará el costo del producto.`"
            confirm-label="Eliminar seleccionados"
            :processing="deleteProcessing"
            @close="showBulkDeleteModal = false"
            @confirm="confirmBulkDelete"
        />
    </section>
</template>
