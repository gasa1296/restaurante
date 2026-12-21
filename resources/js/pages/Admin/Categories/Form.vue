<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import type { CategoryItem } from '@/types/admin';

const props = defineProps<{
    category: CategoryItem | null;
}>();

const isEditing = props.category !== null;

const form = useForm({
    name: props.category?.name ?? '',
    station: props.category?.station ?? 'kitchen',
    icon: props.category?.icon ?? '',
    color: props.category?.color ?? '',
    sort_order: props.category?.sort_order ?? 0,
    is_active: props.category?.is_active ?? true,
});

const submit = () => {
    if (isEditing && props.category) {
        form.put(`/admin/categories/${props.category.id}`);
    } else {
        form.post('/admin/categories');
    }
};
</script>

<template>
    <AdminLayout :title="isEditing ? 'Editar Categoría' : 'Nueva Categoría'">
        <AdminPageHeader
            :title="
                isEditing
                    ? `Editar Categoría: ${category?.name}`
                    : 'Nueva Categoría'
            "
            back-href="/admin/categories"
            back-label="Volver a Categorías"
        />

        <form
            class="max-w-2xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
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
                        >Estación *</label
                    >
                    <select
                        v-model="form.station"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="kitchen">Cocina (kitchen)</option>
                        <option value="bar">Barra / Bebidas (bar)</option>
                        <option value="none">Ninguna (none)</option>
                    </select>
                    <p
                        v-if="form.errors.station"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.station }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Icono</label
                    >
                    <input
                        v-model="form.icon"
                        type="text"
                        placeholder="Ej: 🍔"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Color</label
                    >
                    <input
                        v-model="form.color"
                        type="text"
                        placeholder="Ej: amber"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Orden *</label
                    >
                    <input
                        v-model.number="form.sort_order"
                        type="number"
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
                    >Categoría activa</span
                >
            </label>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/categories"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Categoría' }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
