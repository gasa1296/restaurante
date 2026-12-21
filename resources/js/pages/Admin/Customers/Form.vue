<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';

interface CustomerFormModel {
    id: number;
    name: string;
    identification_number: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
}

const props = defineProps<{
    customer: CustomerFormModel | null;
}>();

const isEditing = props.customer !== null;

const form = useForm({
    name: props.customer?.name ?? '',
    identification_number: props.customer?.identification_number ?? '',
    phone: props.customer?.phone ?? '',
    email: props.customer?.email ?? '',
    address: props.customer?.address ?? '',
});

const submit = () => {
    if (isEditing && props.customer) {
        form.put(`/admin/customers/${props.customer.id}`);
    } else {
        form.post('/admin/customers');
    }
};
</script>

<template>
    <AdminLayout :title="isEditing ? 'Editar Cliente' : 'Nuevo Cliente'">
        <AdminPageHeader
            :title="
                isEditing
                    ? `Editar Cliente: ${customer?.name}`
                    : 'Nuevo Cliente'
            "
            back-href="/admin/customers"
            back-label="Volver a Clientes"
        />

        <form
            class="max-w-3xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Nombre o Razón Social *</label
                    >
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        maxlength="255"
                        placeholder="Ej: Inversiones Los Andes, C.A. / Carlos Mendoza"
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
                        >Cédula / RIF / Pasaporte *</label
                    >
                    <input
                        v-model="form.identification_number"
                        type="text"
                        required
                        maxlength="50"
                        placeholder="Ej: V-12345678 / J-12345678-0"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p class="mt-1 text-[11px] text-slate-400">
                        Identificador fiscal obligatorio para emitir facturas y
                        precuentas.
                    </p>
                    <p
                        v-if="form.errors.identification_number"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.identification_number }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Teléfono / Móvil</label
                    >
                    <input
                        v-model="form.phone"
                        type="tel"
                        maxlength="30"
                        placeholder="Ej: +58 412 1234567"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.phone"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.phone }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Correo Electrónico</label
                    >
                    <input
                        v-model="form.email"
                        type="email"
                        maxlength="255"
                        placeholder="Ej: cliente@correo.com"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.email"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.email }}
                    </p>
                </div>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-slate-300"
                    >Dirección Fiscal o de Entrega</label
                >
                <textarea
                    v-model="form.address"
                    rows="3"
                    placeholder="Ej: Av. Bolívar, Centro Comercial Las Américas, Local 12"
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                />
                <p
                    v-if="form.errors.address"
                    class="mt-1 text-xs text-rose-400"
                >
                    {{ form.errors.address }}
                </p>
            </div>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/customers"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Cliente' }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
