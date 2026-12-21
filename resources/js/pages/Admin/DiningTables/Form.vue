<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';

interface DiningTableFormModel {
    id: number;
    area_id: number;
    identifier: string;
    capacity: number;
    status: string;
    position_x: number;
    position_y: number;
}

const props = defineProps<{
    table: DiningTableFormModel | null;
    areas: Array<{ id: number; name: string }>;
}>();

const isEditing = props.table !== null;

const form = useForm({
    area_id: props.table?.area_id ?? props.areas[0]?.id ?? '',
    identifier: props.table?.identifier ?? '',
    capacity: props.table?.capacity ?? 4,
    status: props.table?.status ?? 'available',
    position_x: props.table?.position_x ?? 0,
    position_y: props.table?.position_y ?? 0,
});

const submit = () => {
    if (isEditing && props.table) {
        form.put(`/admin/dining-tables/${props.table.id}`);
    } else {
        form.post('/admin/dining-tables');
    }
};
</script>

<template>
    <AdminLayout :title="isEditing ? 'Editar Mesa' : 'Nueva Mesa'">
        <AdminPageHeader
            :title="
                isEditing ? `Editar Mesa: ${table?.identifier}` : 'Nueva Mesa'
            "
            back-href="/admin/dining-tables"
            back-label="Volver a Mesas"
        />

        <form
            class="max-w-2xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Área *</label
                    >
                    <select
                        v-model="form.area_id"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option
                            v-for="area in areas"
                            :key="area.id"
                            :value="area.id"
                        >
                            {{ area.name }}
                        </option>
                    </select>
                    <p
                        v-if="form.errors.area_id"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.area_id }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Identificador *</label
                    >
                    <input
                        v-model="form.identifier"
                        type="text"
                        required
                        placeholder="Ej: M-01"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.identifier"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.identifier }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Capacidad (Comensales) *</label
                    >
                    <input
                        v-model.number="form.capacity"
                        type="number"
                        min="1"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.capacity"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.capacity }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Estado *</label
                    >
                    <select
                        v-model="form.status"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="available">Disponible</option>
                        <option value="occupied">Ocupada</option>
                        <option value="billed">Precuenta emitida</option>
                        <option value="dirty">Sucia / En limpieza</option>
                        <option value="reserved">Reservada</option>
                    </select>
                    <p
                        v-if="form.errors.status"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.status }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Posición X *</label
                    >
                    <input
                        v-model.number="form.position_x"
                        type="number"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Posición Y *</label
                    >
                    <input
                        v-model.number="form.position_y"
                        type="number"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
            </div>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/dining-tables"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Mesa' }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
