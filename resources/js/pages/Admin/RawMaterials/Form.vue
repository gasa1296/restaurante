<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import type { RawMaterialItem } from '@/types/admin';

const props = defineProps<{
    rawMaterial: RawMaterialItem | null;
    can_adjust_stock: boolean;
}>();

const isEditing = props.rawMaterial !== null;
const showDeleteModal = ref(false);
const deleteProcessing = ref(false);

const form = useForm({
    name: props.rawMaterial?.name ?? '',
    code: props.rawMaterial?.code ?? '',
    unit_of_measure: props.rawMaterial?.unit_of_measure ?? 'unidad',
    current_stock: props.rawMaterial?.current_stock ?? 0,
    minimum_stock: props.rawMaterial?.minimum_stock ?? 0,
    average_cost: props.rawMaterial?.average_cost ?? 0,
    is_active: props.rawMaterial?.is_active ?? true,
});

const submit = () => {
    if (isEditing && props.rawMaterial) {
        form.put(`/admin/raw-materials/${props.rawMaterial.id}`);
    } else {
        form.post('/admin/raw-materials');
    }
};

const confirmDelete = () => {
    if (!props.rawMaterial) return;
    deleteProcessing.value = true;
    router.delete(`/admin/raw-materials/${props.rawMaterial.id}`, {
        onFinish: () => {
            deleteProcessing.value = false;
            showDeleteModal.value = false;
        },
    });
};
</script>

<template>
    <AdminLayout
        :title="
            isEditing
                ? `Editar Materia Prima: ${rawMaterial?.name}`
                : 'Nueva Materia Prima'
        "
    >
        <AdminPageHeader
            :title="
                isEditing
                    ? `Editar Materia Prima: ${rawMaterial?.name}`
                    : 'Nueva Materia Prima'
            "
            back-href="/admin/raw-materials"
            back-label="Volver a Materias Primas"
        >
            <template v-if="isEditing" #actions>
                <button
                    type="button"
                    class="cursor-pointer rounded-xl border border-rose-800/60 bg-rose-950/60 px-3.5 py-2 text-xs font-bold text-rose-300 hover:bg-rose-900/70"
                    @click="showDeleteModal = true"
                >
                    Eliminar Insumo
                </button>
            </template>
        </AdminPageHeader>

        <form
            class="max-w-3xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Nombre *</label
                    >
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.name"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.name }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Código *</label
                    >
                    <input
                        v-model="form.code"
                        type="text"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.code"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.code }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Unidad de Medida *</label
                    >
                    <select
                        v-model="form.unit_of_measure"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="unidad">Unidad (unidad)</option>
                        <option value="gr">Gramos (gr)</option>
                        <option value="ml">Mililitros (ml)</option>
                        <option value="kg">Kilogramos (kg)</option>
                        <option value="l">Litros (l)</option>
                        <option value="pza">Pieza (pza)</option>
                        <option value="porción">Porción</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Costo Promedio (Bs.) *</label
                    >
                    <input
                        v-model.number="form.average_cost"
                        type="number"
                        step="0.0001"
                        min="0"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Stock Actual</label
                    >
                    <input
                        v-model.number="form.current_stock"
                        type="number"
                        step="0.0001"
                        min="0"
                        :disabled="!can_adjust_stock"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    />
                    <p class="mt-1 text-[10px] text-slate-400">
                        Solo usuarios con permiso de ajuste de inventario pueden
                        actualizar la existencia.
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Stock Mínimo *</label
                    >
                    <input
                        v-model.number="form.minimum_stock"
                        type="number"
                        step="0.0001"
                        min="0"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
            </div>

            <label
                class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-950/60 p-3"
            >
                <input
                    v-model="form.is_active"
                    type="checkbox"
                    class="rounded border-slate-600 bg-slate-950 text-amber-500"
                />
                <span class="text-xs font-semibold text-slate-200"
                    >Insumo activo</span
                >
            </label>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/raw-materials"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Insumo' }}
                </button>
            </div>
        </form>

        <ConfirmModal
            :open="showDeleteModal"
            title="Eliminar materia prima"
            :message="`¿Estás seguro de eliminar '${rawMaterial?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="showDeleteModal = false"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
