<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { getCsrfToken, type Customer, type DiningTable } from '@/types/pos';

const props = defineProps<{
    show: boolean;
    table: DiningTable | null;
    customers: Customer[];
}>();

const emit = defineEmits<{
    close: [];
    submit: [
        payload: {
            table_id: number;
            diners_count: number;
            customer_id: number | null;
            new_customer_name: string | null;
            new_customer_identification: string | null;
            new_customer_phone: string | null;
        },
    ];
}>();

const diners = ref(2);
const selectedCustomerId = ref<number | null>(null);
const customerSearchQuery = ref('');
const remoteCustomers = ref<Customer[]>([]);
const createdCustomers = ref<Customer[]>([]);
const isSearchingCustomers = ref(false);
const isCreatingNewCustomer = ref(false);
const newCustomerName = ref('');
const newCustomerIdentification = ref('');
const newCustomerPhone = ref('');
const isSavingCustomer = ref(false);
const customerSaveError = ref('');
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen && props.table) {
            diners.value = Math.min(props.table.capacity, 2);
            selectedCustomerId.value = null;
            customerSearchQuery.value = '';
            remoteCustomers.value = [];
            isCreatingNewCustomer.value = false;
            newCustomerName.value = '';
            newCustomerIdentification.value = '';
            newCustomerPhone.value = '';
            customerSaveError.value = '';
        }
    },
);

watch(customerSearchQuery, (query) => {
    if (searchTimeout) clearTimeout(searchTimeout);
    const trimmed = query.trim();
    if (trimmed.length < 2) {
        remoteCustomers.value = [];
        return;
    }

    searchTimeout = setTimeout(async () => {
        try {
            isSearchingCustomers.value = true;
            const res = await fetch(
                `/pos/customers/search?q=${encodeURIComponent(trimmed)}`,
                {
                    headers: { Accept: 'application/json' },
                },
            );
            if (res.ok) {
                const data = (await res.json()) as { customers?: Customer[] };
                remoteCustomers.value = data.customers || [];
            }
        } catch {
            // Keep local filtering fallback
        } finally {
            isSearchingCustomers.value = false;
        }
    }, 250);
});

onUnmounted(() => {
    if (searchTimeout) clearTimeout(searchTimeout);
});

const mergedCustomers = computed(() => {
    const byId = new Map<number, Customer>();
    for (const c of [
        ...createdCustomers.value,
        ...remoteCustomers.value,
        ...props.customers,
    ]) {
        if (!byId.has(c.id)) {
            byId.set(c.id, c);
        }
    }
    return Array.from(byId.values());
});

const filteredCustomers = computed(() => {
    const q = customerSearchQuery.value.trim().toLowerCase();
    if (!q) return mergedCustomers.value.slice(0, 20);
    return mergedCustomers.value.filter(
        (c) =>
            c.name.toLowerCase().includes(q) ||
            (c.identification_number &&
                c.identification_number.toLowerCase().includes(q)) ||
            (c.phone && c.phone.toLowerCase().includes(q)),
    );
});

const selectedCustomerObject = computed(() => {
    if (!selectedCustomerId.value) return null;
    return (
        mergedCustomers.value.find((c) => c.id === selectedCustomerId.value) ||
        null
    );
});

function selectCustomer(c: Customer) {
    selectedCustomerId.value = c.id;
    customerSearchQuery.value = '';
}

async function quickCreateCustomer() {
    if (
        !newCustomerName.value.trim() ||
        !newCustomerIdentification.value.trim()
    ) {
        customerSaveError.value = 'El nombre y la cédula/RIF son obligatorios.';
        return;
    }

    try {
        isSavingCustomer.value = true;
        customerSaveError.value = '';
        const res = await fetch('/pos/customers', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
            },
            body: JSON.stringify({
                name: newCustomerName.value.trim(),
                identification_number: newCustomerIdentification.value.trim(),
                phone: newCustomerPhone.value.trim() || null,
            }),
        });

        const data = (await res.json()) as {
            customer?: Customer;
            message?: string;
        };
        if (res.ok && data.customer) {
            createdCustomers.value = [
                data.customer,
                ...createdCustomers.value.filter(
                    (c) => c.id !== data.customer?.id,
                ),
            ];
            selectedCustomerId.value = data.customer.id;
            isCreatingNewCustomer.value = false;
            newCustomerName.value = '';
            newCustomerIdentification.value = '';
            newCustomerPhone.value = '';
        } else {
            customerSaveError.value =
                data.message || 'No se pudo registrar el cliente.';
        }
    } catch {
        customerSaveError.value = 'Error de conexión al guardar cliente.';
    } finally {
        isSavingCustomer.value = false;
    }
}

function submit() {
    if (!props.table) return;
    emit('submit', {
        table_id: props.table.id,
        diners_count: diners.value,
        customer_id: selectedCustomerId.value,
        new_customer_name: isCreatingNewCustomer.value
            ? newCustomerName.value.trim() || null
            : null,
        new_customer_identification: isCreatingNewCustomer.value
            ? newCustomerIdentification.value.trim() || null
            : null,
        new_customer_phone: isCreatingNewCustomer.value
            ? newCustomerPhone.value.trim() || null
            : null,
    });
}
</script>

<template>
    <div
        v-if="show && table"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-xs"
    >
        <div
            class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
        >
            <h2 class="text-lg font-bold text-white">
                Abrir {{ table.identifier }}
            </h2>
            <p class="mt-1 text-xs text-slate-400">
                Capacidad máxima: {{ table.capacity }} personas.
            </p>

            <div class="mt-4 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Número de Comensales</label
                    >
                    <input
                        v-model.number="diners"
                        type="number"
                        min="1"
                        :max="table.capacity || 10"
                        class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div class="border-t border-slate-800 pt-3">
                    <div class="mb-1.5 flex items-center justify-between">
                        <label
                            class="block text-xs font-semibold text-slate-300"
                            >Cliente (Asignación)</label
                        >
                        <button
                            type="button"
                            @click="
                                isCreatingNewCustomer = !isCreatingNewCustomer
                            "
                            class="cursor-pointer text-[11px] font-semibold text-amber-400 hover:text-amber-300"
                        >
                            {{
                                isCreatingNewCustomer
                                    ? '← Buscar existente'
                                    : '＋ Crear nuevo cliente'
                            }}
                        </button>
                    </div>

                    <div v-if="!isCreatingNewCustomer" class="space-y-2">
                        <div
                            v-if="selectedCustomerObject"
                            class="flex items-center justify-between rounded-lg border border-amber-500/50 bg-amber-950/20 px-3 py-2 text-xs"
                        >
                            <div>
                                <span class="font-bold text-white">{{
                                    selectedCustomerObject.name
                                }}</span>
                                <span class="ml-2 text-amber-400"
                                    >({{
                                        selectedCustomerObject.identification_number ||
                                        'S/N'
                                    }})</span
                                >
                            </div>
                            <button
                                type="button"
                                @click="selectedCustomerId = null"
                                class="cursor-pointer text-xs font-bold text-rose-400 hover:text-rose-300"
                            >
                                ✕ Quitar
                            </button>
                        </div>

                        <div v-else>
                            <input
                                v-model="customerSearchQuery"
                                type="text"
                                placeholder="Buscar por nombre, cédula/RIF o teléfono..."
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
                            />

                            <div
                                v-if="customerSearchQuery"
                                class="mt-1 max-h-36 divide-y divide-slate-800/80 overflow-y-auto rounded-lg border border-slate-800 bg-slate-950"
                            >
                                <div
                                    v-if="isSearchingCustomers"
                                    class="p-2 text-center text-[11px] text-slate-400"
                                >
                                    Buscando clientes...
                                </div>
                                <div
                                    v-for="c in filteredCustomers"
                                    :key="c.id"
                                    @click="selectCustomer(c)"
                                    class="flex cursor-pointer items-center justify-between p-2 text-xs transition hover:bg-slate-800/60"
                                >
                                    <span
                                        class="font-semibold text-slate-200"
                                        >{{ c.name }}</span
                                    >
                                    <span
                                        class="font-mono text-[11px] text-amber-400"
                                        >{{
                                            c.identification_number || 'S/N'
                                        }}</span
                                    >
                                </div>
                                <div
                                    v-if="
                                        !isSearchingCustomers &&
                                        filteredCustomers.length === 0
                                    "
                                    class="p-2.5 text-center text-xs text-slate-500"
                                >
                                    No se encontró ningún cliente.
                                    <button
                                        type="button"
                                        @click="
                                            isCreatingNewCustomer = true;
                                            newCustomerName =
                                                customerSearchQuery;
                                        "
                                        class="mx-auto mt-1 block cursor-pointer font-bold text-amber-400 underline"
                                    >
                                        Crear "{{ customerSearchQuery }}"
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="space-y-2 rounded-lg border border-amber-500/30 bg-slate-950/80 p-3 text-xs"
                    >
                        <span class="mb-1 block font-bold text-amber-400"
                            >Registrar Nuevo Cliente</span
                        >
                        <div>
                            <label class="block text-[11px] text-slate-400"
                                >Nombre o Razón Social *</label
                            >
                            <input
                                v-model="newCustomerName"
                                type="text"
                                placeholder="Ej: Juan Pérez o Inversiones XYZ"
                                class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-400"
                                >Cédula o RIF *</label
                            >
                            <input
                                v-model="newCustomerIdentification"
                                type="text"
                                placeholder="Ej: V-12345678 o J-12345678-9"
                                class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-400"
                                >Teléfono (Opcional)</label
                            >
                            <input
                                v-model="newCustomerPhone"
                                type="text"
                                placeholder="Ej: 0414-1234567"
                                class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div
                            v-if="customerSaveError"
                            class="text-[11px] font-semibold text-rose-400"
                        >
                            {{ customerSaveError }}
                        </div>
                        <button
                            type="button"
                            @click="quickCreateCustomer"
                            :disabled="isSavingCustomer"
                            class="w-full cursor-pointer rounded bg-amber-500 py-1.5 text-xs font-bold text-slate-950 transition hover:bg-amber-400 disabled:opacity-50"
                        >
                            {{
                                isSavingCustomer
                                    ? 'Guardando...'
                                    : '✓ Guardar y Seleccionar Cliente'
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-6 flex justify-end space-x-3">
                <button
                    type="button"
                    @click="emit('close')"
                    class="cursor-pointer rounded-lg bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    @click="submit"
                    class="cursor-pointer rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 transition hover:bg-amber-400"
                >
                    Abrir Comanda
                </button>
            </div>
        </div>
    </div>
</template>
