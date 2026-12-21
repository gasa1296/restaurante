<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import type { AreaItem } from '@/types/admin';

const props = defineProps<{
    area: AreaItem | null;
}>();

const isEditing = props.area !== null;

const form = useForm({
    name: props.area?.name ?? '',
    sort_order: props.area?.sort_order ?? 0,
    is_active: props.area?.is_active ?? true,
});

const submit = () => {
    if (isEditing && props.area) {
        form.put(`/admin/areas/${props.area.id}`);
    } else {
        form.post('/admin/areas');
    }
};
</script>

<template>
    <AdminLayout :title="isEditing ? 'Editar Área' : 'Nueva Área'">
        <AdminPageHeader
            :title="isEditing ? `Editar Área: ${area?.name}` : 'Nueva Área'"
            back-href="/admin/areas"
            back-label="Volver a Áreas"
        />

        <form
            class="max-w-2xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div>
                <label class="mb-1.5 block text-xs font-semibold text-slate-300"
                    >Nombre *</label
                >
                <input
                    v-model="form.name"
                    type="text"
                    required
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                />
                <p v-if="form.errors.name" class="mt-1 text-xs text-rose-400">
                    {{ form.errors.name }}
                </p>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-slate-300"
                    >Orden de Visualización *</label
                >
                <input
                    v-model.number="form.sort_order"
                    type="number"
                    min="0"
                    required
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                />
                <p
                    v-if="form.errors.sort_order"
                    class="mt-1 text-xs text-rose-400"
                >
                    {{ form.errors.sort_order }}
                </p>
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
                    >Área activa en el plano de mesas</span
                >
            </label>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/areas"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Área' }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
