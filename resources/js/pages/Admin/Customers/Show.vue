<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import type { CustomerItem } from '@/types/admin';

defineProps<{
    customer: CustomerItem;
    can_edit: boolean;
}>();
</script>

<template>
    <AdminLayout :title="`Cliente: ${customer.name}`">
        <AdminPageHeader
            :title="customer.name"
            :subtitle="`Cédula / RIF: ${customer.identification_number ?? 'N/A'}`"
            back-href="/admin/customers"
            back-label="Volver a Clientes"
        >
            <template v-if="can_edit" #actions>
                <Link
                    :href="`/admin/customers/${customer.id}/edit`"
                    class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400"
                >
                    Editar Cliente
                </Link>
            </template>
        </AdminPageHeader>

        <section
            class="max-w-3xl rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Nombre / Razón Social</span
                    >
                    <span class="mt-1 block text-sm font-bold text-white">{{
                        customer.name
                    }}</span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Cédula / RIF</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-amber-300"
                    >
                        {{ customer.identification_number || '-' }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Teléfono</span
                    >
                    <span class="mt-1 block text-sm text-slate-200">{{
                        customer.phone || '-'
                    }}</span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Correo Electrónico</span
                    >
                    <span class="mt-1 block text-sm text-slate-200">{{
                        customer.email || '-'
                    }}</span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Comandas Registradas</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-sky-300"
                    >
                        {{ customer.orders_count }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Facturas Emitidas</span
                    >
                    <span
                        class="mt-1 block font-mono text-sm font-bold text-emerald-300"
                    >
                        {{ customer.invoices_count }}
                    </span>
                </div>
                <div
                    class="rounded-xl border border-slate-800 bg-slate-950/70 p-3.5 sm:col-span-2"
                >
                    <span class="block text-[11px] text-slate-400"
                        >Dirección Fiscal / Entrega</span
                    >
                    <span class="mt-1 block text-sm text-slate-200">{{
                        customer.address || 'No registrada'
                    }}</span>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
