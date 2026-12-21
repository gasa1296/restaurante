<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';

interface OrderFormModel {
    id: number;
    code: string;
    dining_table_id: number | null;
    user_id: number;
    customer_id: number | null;
    type: string;
    status: string;
    diners_count: number;
    total: number;
    opened_at: string | null;
    closed_at: string | null;
    notes: string | null;
}

const props = defineProps<{
    order: OrderFormModel | null;
    tables: Array<{ id: number; identifier: string }>;
    users: Array<{ id: number; name: string }>;
    customers: Array<{
        id: number;
        name: string;
        identification_number: string | null;
    }>;
    can_delete: boolean;
}>();

const isEditing = props.order !== null;
const showDeleteModal = ref(false);
const deleteProcessing = ref(false);

const form = useForm({
    dining_table_id: props.order?.dining_table_id ?? ('' as string | number),
    user_id: props.order?.user_id ?? props.users[0]?.id ?? '',
    customer_id: props.order?.customer_id ?? ('' as string | number),
    type: props.order?.type ?? 'dine_in',
    status: props.order?.status ?? 'active',
    diners_count: props.order?.diners_count ?? 1,
    closed_at: props.order?.closed_at ?? '',
    notes: props.order?.notes ?? '',
});

const submit = () => {
    if (isEditing && props.order) {
        form.transform((data) => ({
            dining_table_id:
                data.dining_table_id === '' ? null : data.dining_table_id,
            user_id: data.user_id,
            customer_id: data.customer_id === '' ? null : data.customer_id,
            type: data.type,
            status: data.status,
            diners_count: data.diners_count,
            closed_at: data.closed_at || null,
            notes: data.notes || null,
        })).put(`/admin/orders/${props.order.id}`);
    } else {
        form.transform((data) => ({
            dining_table_id:
                data.dining_table_id === '' ? null : data.dining_table_id,
            user_id: data.user_id,
            customer_id: data.customer_id === '' ? null : data.customer_id,
            type: data.type,
            status: data.status,
            diners_count: data.diners_count,
            closed_at: data.closed_at || null,
            notes: data.notes || null,
        })).post('/admin/orders');
    }
};

const confirmDelete = () => {
    if (!props.order) return;
    deleteProcessing.value = true;
    router.delete(`/admin/orders/${props.order.id}`, {
        onFinish: () => {
            deleteProcessing.value = false;
            showDeleteModal.value = false;
        },
    });
};
</script>

<template>
    <AdminLayout
        :title="isEditing ? `Editar Comanda: ${order?.code}` : 'Nueva Comanda'"
    >
        <AdminPageHeader
            :title="
                isEditing ? `Editar Comanda: ${order?.code}` : 'Nueva Comanda'
            "
            back-href="/admin/orders"
            back-label="Volver a Órdenes"
        >
            <template v-if="isEditing && can_delete" #actions>
                <button
                    type="button"
                    class="cursor-pointer rounded-xl border border-rose-800/60 bg-rose-950/60 px-3.5 py-2 text-xs font-bold text-rose-300 hover:bg-rose-900/70"
                    @click="showDeleteModal = true"
                >
                    Eliminar Comanda
                </button>
            </template>
        </AdminPageHeader>

        <form
            class="max-w-4xl space-y-5 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div
                v-if="isEditing && order"
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-800 bg-slate-950/60 p-4 sm:grid-cols-3"
            >
                <div>
                    <span class="block text-[11px] text-slate-400"
                        >Código de Comanda</span
                    >
                    <span class="font-mono text-sm font-bold text-amber-300">{{
                        order.code
                    }}</span>
                </div>
                <div>
                    <span class="block text-[11px] text-slate-400"
                        >Monto Total</span
                    >
                    <span class="font-mono text-sm font-bold text-white"
                        >Bs. {{ order.total.toFixed(2) }}</span
                    >
                </div>
                <div>
                    <span class="block text-[11px] text-slate-400"
                        >Fecha y Hora de Apertura</span
                    >
                    <span class="text-sm font-semibold text-slate-200">{{
                        order.opened_at || '-'
                    }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Mesa</label
                    >
                    <select
                        v-model="form.dining_table_id"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="">Sin mesa (Barra / Para llevar)</option>
                        <option v-for="t in tables" :key="t.id" :value="t.id">
                            {{ t.identifier }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Mesonero / Responsable *</label
                    >
                    <select
                        v-model="form.user_id"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option v-for="u in users" :key="u.id" :value="u.id">
                            {{ u.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Cliente</label
                    >
                    <select
                        v-model="form.customer_id"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="">Consumidor Final</option>
                        <option
                            v-for="c in customers"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.name }}
                            {{
                                c.identification_number
                                    ? `(${c.identification_number})`
                                    : ''
                            }}
                        </option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Tipo de Servicio *</label
                    >
                    <select
                        v-model="form.type"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="dine_in">🍽️ Consumo en Mesa</option>
                        <option value="takeaway">🥡 Para Llevar</option>
                        <option value="delivery">🛵 Entrega a Domicilio</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Estado de Comanda *</label
                    >
                    <select
                        v-model="form.status"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="active">Abierta / En Curso</option>
                        <option value="billed">Precuenta Emitida</option>
                        <option value="paid">Cobrada / Pagada</option>
                        <option value="cancelled">Cancelada</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Número de Comensales *</label
                    >
                    <input
                        v-model.number="form.diners_count"
                        type="number"
                        min="1"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Fecha y Hora de Cierre</label
                    >
                    <input
                        v-model="form.closed_at"
                        type="datetime-local"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>
            </div>

            <div>
                <label class="mb-1.5 block text-xs font-semibold text-slate-300"
                    >Observaciones / Notas de Comanda</label
                >
                <textarea
                    v-model="form.notes"
                    rows="3"
                    class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                />
            </div>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/orders"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Comanda' }}
                </button>
            </div>
        </form>

        <ConfirmModal
            :open="showDeleteModal"
            title="Eliminar comanda"
            :message="`¿Estás seguro de eliminar la comanda '${order?.code ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="showDeleteModal = false"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
