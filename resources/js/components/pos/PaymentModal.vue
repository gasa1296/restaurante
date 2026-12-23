<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from '@/composables/useToast';
import {
    extractIncludedTax,
    type ActiveOrder,
    type DiningTable,
    type FiscalIssuerConfig,
    type PaymentBanksConfig,
    type PaymentMethodMeta,
    type SplitPaymentLine,
} from '@/types/pos';

const props = defineProps<{
    show: boolean;
    table: DiningTable | null;
    order: ActiveOrder | null;
    usdRate: number;
    eurRate: number;
    paymentMethods?: PaymentMethodMeta[];
    paymentBanks?: PaymentBanksConfig;
    fiscalIssuer?: FiscalIssuerConfig;
}>();

const emit = defineEmits<{
    close: [];
}>();

const toast = useToast();

const METHOD_ICONS: Record<string, string> = {
    cash: '💵',
    cash_usd: '💵',
    cash_eur: '💶',
    card: '💳',
    pago_movil: '📲',
    cashea: '🛍️',
    binance_pay: '🪙',
    transfer: '🏦',
};

const DEFAULT_METHODS: PaymentMethodMeta[] = [
    {
        key: 'cash',
        label: 'Efectivo Bs.',
        requires_reference: false,
        is_foreign_currency: false,
        affects_local_cash_drawer: true,
        currency: 'VES',
    },
    {
        key: 'cash_usd',
        label: 'Efectivo USD',
        requires_reference: false,
        is_foreign_currency: true,
        affects_local_cash_drawer: false,
        currency: 'USD',
    },
    {
        key: 'cash_eur',
        label: 'Efectivo EUR',
        requires_reference: false,
        is_foreign_currency: true,
        affects_local_cash_drawer: false,
        currency: 'EUR',
    },
    {
        key: 'card',
        label: 'Tarjeta',
        requires_reference: true,
        is_foreign_currency: false,
        affects_local_cash_drawer: false,
        currency: 'VES',
    },
    {
        key: 'pago_movil',
        label: 'Pago Móvil',
        requires_reference: true,
        is_foreign_currency: false,
        affects_local_cash_drawer: false,
        currency: 'VES',
    },
    {
        key: 'cashea',
        label: 'Cashea',
        requires_reference: true,
        is_foreign_currency: false,
        affects_local_cash_drawer: false,
        currency: 'VES',
    },
    {
        key: 'binance_pay',
        label: 'Binance Pay',
        requires_reference: true,
        is_foreign_currency: true,
        affects_local_cash_drawer: false,
        currency: 'USD',
    },
    {
        key: 'transfer',
        label: 'Transferencia',
        requires_reference: true,
        is_foreign_currency: false,
        affects_local_cash_drawer: false,
        currency: 'VES',
    },
];

const selectableMethods = computed(() => {
    const source =
        props.paymentMethods && props.paymentMethods.length > 0
            ? props.paymentMethods
            : DEFAULT_METHODS;
    return source
        .filter((m) => m.key !== 'split')
        .map((m) => ({
            ...m,
            icon: METHOD_ICONS[m.key] || '💳',
        }));
});

const paymentMode = ref<'single' | 'split'>('single');
const paymentMethod = ref<string>('cash');
const receivedAmount = ref<number>(0);
const receivedUsd = ref<number>(0);
const receivedEur = ref<number>(0);
const operationReference = ref('');
const selectedBank = ref('');
const customerName = ref('');
const customerIdentification = ref('');
const customerAddress = ref('');
const customerPhone = ref('');
const splitPayments = ref<SplitPaymentLine[]>([]);
const isSubmitting = ref(false);

const orderTotalUsd = computed(() => {
    if (!props.order) return 0;
    return Math.round((props.order.total / props.usdRate) * 100) / 100;
});

const orderTotalEur = computed(() => {
    if (!props.order) return 0;
    return Math.round((props.order.total / props.eurRate) * 100) / 100;
});

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen || !props.order) return;
        paymentMode.value = 'single';
        paymentMethod.value = 'cash';
        receivedAmount.value = props.order.total;
        receivedUsd.value = orderTotalUsd.value;
        receivedEur.value = orderTotalEur.value;
        operationReference.value = '';
        selectedBank.value = '';
        customerName.value = props.order.customer_name || 'Consumidor Final';
        customerIdentification.value =
            props.order.customer_identification || 'V-00000000';
        customerAddress.value =
            props.order.customer_address || 'Caracas, Distrito Capital';
        customerPhone.value = props.order.customer_phone || '';
        splitPayments.value = [
            {
                id: String(Date.now()),
                method: 'cash',
                amount: props.order.total,
                received_amount: props.order.total,
                reference: '',
                bank: '',
            },
        ];
    },
);

function methodSupportsBank(methodKey: string): boolean {
    return (
        methodKey === 'pago_movil' ||
        methodKey === 'card' ||
        methodKey === 'transfer'
    );
}

function bankMethodLabel(methodKey: string): string {
    if (methodKey === 'pago_movil') return 'Pago Móvil';
    if (methodKey === 'card') return 'Punto de Venta / Tarjeta';
    if (methodKey === 'transfer') return 'Transferencia Bancaria';
    return methodKey;
}

function banksForMethod(methodKey: string): string[] {
    if (methodKey === 'pago_movil') {
        return props.paymentBanks?.pago_movil ?? [];
    }
    if (methodKey === 'card') {
        return props.paymentBanks?.card ?? [];
    }
    if (methodKey === 'transfer') {
        return props.paymentBanks?.transfer ?? [];
    }
    return [];
}

const currentMethodBanks = computed(() => banksForMethod(paymentMethod.value));

watch(paymentMethod, (nextMethod) => {
    if (!methodSupportsBank(nextMethod)) {
        selectedBank.value = '';
        return;
    }
    const banks = banksForMethod(nextMethod);
    selectedBank.value = banks.length === 1 ? banks[0] : '';
});

const selectedMethodMeta = computed(() => {
    return selectableMethods.value.find((m) => m.key === paymentMethod.value);
});

const requiresReference = computed(() =>
    Boolean(selectedMethodMeta.value?.requires_reference),
);

const activeOrderExemptAmount = computed(() => {
    if (!props.order) return 0;
    return (
        Math.round(
            props.order.items
                .filter((item) => (item.tax_rate ?? 16) <= 0)
                .reduce((sum, item) => sum + item.subtotal, 0) * 100,
        ) / 100
    );
});

const activeOrderTaxableBase = computed(() => {
    if (!props.order) return 0;
    return (
        Math.round(
            props.order.items
                .filter((item) => (item.tax_rate ?? 16) > 0)
                .reduce((sum, item) => {
                    const rate = item.tax_rate ?? 16;
                    const extracted = extractIncludedTax(item.subtotal, rate);
                    const itemTax = item.tax ?? extracted.tax;
                    return sum + Math.max(0, item.subtotal - itemTax);
                }, 0) * 100,
        ) / 100
    );
});

const activeOrderIgtfAmount = computed(() => {
    if (!props.order) return 0;
    if (props.fiscalIssuer?.is_special_taxpayer === false) return 0;
    const foreignKeys = new Set(
        selectableMethods.value
            .filter((m) => m.is_foreign_currency)
            .map((m) => m.key),
    );
    if (paymentMode.value === 'single') {
        return foreignKeys.has(paymentMethod.value)
            ? Math.round(props.order.total * 0.03 * 100) / 100
            : 0;
    }
    const foreignSum = splitPayments.value
        .filter((p) => foreignKeys.has(p.method))
        .reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
    return Math.round(foreignSum * 0.03 * 100) / 100;
});

const totalSplitAllocated = computed(() => {
    return splitPayments.value.reduce(
        (sum, p) => sum + (Number(p.amount) || 0),
        0,
    );
});

const splitRemaining = computed(() => {
    if (!props.order) return 0;
    return (
        Math.round((props.order.total - totalSplitAllocated.value) * 100) / 100
    );
});

const totalSplitReceived = computed(() => {
    return splitPayments.value.reduce(
        (sum, p) => sum + (Number(p.received_amount) || Number(p.amount) || 0),
        0,
    );
});

const splitTotalChange = computed(() => {
    let change = 0;
    for (const p of splitPayments.value) {
        if (p.method === 'cash') {
            change += Math.max(
                0,
                (Number(p.received_amount) || Number(p.amount) || 0) -
                    (Number(p.amount) || 0),
            );
        } else if (p.method === 'cash_usd') {
            const foreign =
                Number(p.foreign_amount) || Number(p.amount) / props.usdRate;
            const neededUsd = Number(p.amount) / props.usdRate;
            change +=
                Math.round(
                    Math.max(0, foreign - neededUsd) * props.usdRate * 100,
                ) / 100;
        } else if (p.method === 'cash_eur') {
            const foreign =
                Number(p.foreign_amount) || Number(p.amount) / props.eurRate;
            const neededEur = Number(p.amount) / props.eurRate;
            change +=
                Math.round(
                    Math.max(0, foreign - neededEur) * props.eurRate * 100,
                ) / 100;
        }
    }
    return Math.round(change * 100) / 100;
});

const cashChange = computed(() => {
    if (!props.order) return 0;
    if (paymentMethod.value === 'cash') {
        return Math.max(
            0,
            Math.round(
                ((receivedAmount.value || 0) - props.order.total) * 100,
            ) / 100,
        );
    }
    if (paymentMethod.value === 'cash_usd') {
        return Math.max(
            0,
            Math.round(
                ((receivedUsd.value || 0) - orderTotalUsd.value) *
                    props.usdRate *
                    100,
            ) / 100,
        );
    }
    if (paymentMethod.value === 'cash_eur') {
        return Math.max(
            0,
            Math.round(
                ((receivedEur.value || 0) - orderTotalEur.value) *
                    props.eurRate *
                    100,
            ) / 100,
        );
    }
    return 0;
});

function methodNeedsReference(methodKey: string): boolean {
    return Boolean(
        selectableMethods.value.find((m) => m.key === methodKey)
            ?.requires_reference,
    );
}

function addSplitPaymentLine() {
    const remaining = Math.max(0, splitRemaining.value);
    const defaultMethod: string =
        remaining > 0 &&
        splitPayments.value.length === 1 &&
        splitPayments.value[0].method === 'cash'
            ? 'card'
            : 'pago_movil';

    const defaultBanks = banksForMethod(defaultMethod);
    const newItem: SplitPaymentLine = {
        id: String(Date.now()) + Math.random().toString(36).substring(2, 6),
        method: defaultMethod,
        amount: remaining,
        received_amount: remaining,
        reference: '',
        bank: defaultBanks.length === 1 ? defaultBanks[0] : '',
    };

    if (defaultMethod === 'cash_usd') {
        newItem.foreign_amount =
            Math.round((remaining / props.usdRate) * 100) / 100;
    } else if (defaultMethod === 'cash_eur') {
        newItem.foreign_amount =
            Math.round((remaining / props.eurRate) * 100) / 100;
    }

    splitPayments.value.push(newItem);
}

function removeSplitPaymentLine(index: number) {
    if (splitPayments.value.length <= 1) return;
    splitPayments.value.splice(index, 1);
}

function onSplitMethodChange(item: SplitPaymentLine) {
    if (item.method === 'cash_usd') {
        item.foreign_amount =
            Math.round(((item.amount || 0) / props.usdRate) * 100) / 100;
    } else if (item.method === 'cash_eur') {
        item.foreign_amount =
            Math.round(((item.amount || 0) / props.eurRate) * 100) / 100;
    }

    if (!methodSupportsBank(item.method)) {
        item.bank = '';
        return;
    }

    const banks = banksForMethod(item.method);
    if (!item.bank || !banks.includes(item.bank)) {
        item.bank = banks.length === 1 ? banks[0] : '';
    }
}

function onSplitForeignChange(item: SplitPaymentLine) {
    if (item.method === 'cash_usd') {
        item.amount =
            Math.round(Number(item.foreign_amount || 0) * props.usdRate * 100) /
            100;
        item.received_amount = item.amount;
    } else if (item.method === 'cash_eur') {
        item.amount =
            Math.round(Number(item.foreign_amount || 0) * props.eurRate * 100) /
            100;
        item.received_amount = item.amount;
    }
}

function autoFillRemaining(item: SplitPaymentLine) {
    const currentWithoutItem =
        totalSplitAllocated.value - (Number(item.amount) || 0);
    const needed = Math.max(
        0,
        Math.round(((props.order?.total || 0) - currentWithoutItem) * 100) /
            100,
    );
    item.amount = needed;
    item.received_amount = needed;
    onSplitMethodChange(item);
}

function submitPayment() {
    if (!props.order || isSubmitting.value) return;

    if (!customerName.value.trim() || !customerIdentification.value.trim()) {
        toast.error(
            'Los datos fiscales (Nombre y Cédula/RIF) son obligatorios para emitir la factura.',
        );
        return;
    }

    const normalizedId = customerIdentification.value.trim().toUpperCase();
    const seniatIdPattern = /^([VEJGPC]-\d{6,9}(-\d)?|P-[A-Z0-9]{5,15})$/i;
    if (!seniatIdPattern.test(normalizedId)) {
        toast.error(
            'La Cédula, RIF o Pasaporte no tiene un formato SENIAT válido (Ej: V-12345678, J-12345678-9, P-123456).',
        );
        return;
    }
    customerIdentification.value = normalizedId;

    if (paymentMode.value === 'single') {
        if (currentMethodBanks.value.length > 0 && !selectedBank.value.trim()) {
            toast.error(
                'Debe seleccionar el banco receptor para este método de pago.',
            );
            return;
        }

        if (requiresReference.value && !operationReference.value.trim()) {
            toast.error(
                'El ID de Operación / Folio de Referencia es estrictamente obligatorio para este método de pago.',
            );
            return;
        }

        const payload: Record<string, string | number | null> = {
            payment_method: paymentMethod.value,
            customer_id: props.order.customer_id ?? null,
            customer_name: customerName.value.trim(),
            customer_identification: customerIdentification.value.trim(),
            customer_address: customerAddress.value.trim(),
            customer_phone: customerPhone.value.trim(),
        };

        if (paymentMethod.value === 'cash') {
            payload.received_amount = Number(receivedAmount.value);
        } else if (paymentMethod.value === 'cash_usd') {
            payload.received_usd = Number(receivedUsd.value);
        } else if (paymentMethod.value === 'cash_eur') {
            payload.received_eur = Number(receivedEur.value);
        } else if (requiresReference.value) {
            payload.reference = operationReference.value.trim();
            payload.operation_id = operationReference.value.trim();
        }

        if (
            methodSupportsBank(paymentMethod.value) &&
            selectedBank.value.trim()
        ) {
            payload.bank = selectedBank.value.trim();
        }

        isSubmitting.value = true;
        router.post(`/pos/orders/${props.order.id}/charge`, payload, {
            preserveScroll: true,
            onSuccess: () => {
                emit('close');
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        });
        return;
    }

    if (splitPayments.value.length === 0) {
        toast.error('Debe agregar al menos un método de pago.');
        return;
    }

    if (Math.abs(splitRemaining.value) > 0.02) {
        toast.error(
            splitRemaining.value > 0
                ? `Falta por asignar Bs. ${splitRemaining.value.toFixed(2)} para cubrir el total de la orden.`
                : `El monto asignado supera el total de la orden por Bs. ${Math.abs(splitRemaining.value).toFixed(2)}.`,
        );
        return;
    }

    for (let i = 0; i < splitPayments.value.length; i++) {
        const line = splitPayments.value[i];
        if (!line.amount || line.amount <= 0) {
            toast.error(`El monto en la línea #${i + 1} debe ser mayor a 0.`);
            return;
        }
        const lineBanks = banksForMethod(line.method);
        if (lineBanks.length > 0 && !(line.bank ?? '').trim()) {
            const methodObj = selectableMethods.value.find(
                (m) => m.key === line.method,
            );
            toast.error(
                `Debe seleccionar el banco receptor para la línea #${i + 1} (${methodObj?.label || line.method}).`,
            );
            return;
        }
        if (methodNeedsReference(line.method) && !line.reference.trim()) {
            const methodObj = selectableMethods.value.find(
                (m) => m.key === line.method,
            );
            toast.error(
                `Debe ingresar el ID de Operación / Referencia para la línea #${i + 1} (${methodObj?.label || line.method}).`,
            );
            return;
        }
    }

    isSubmitting.value = true;
    router.post(
        `/pos/orders/${props.order.id}/charge`,
        {
            payment_method: 'split',
            customer_name: customerName.value.trim(),
            customer_identification: customerIdentification.value.trim(),
            customer_address: customerAddress.value.trim(),
            customer_phone: customerPhone.value.trim(),
            customer_id: props.order.customer_id ?? null,
            received_amount: totalSplitReceived.value,
            payments: splitPayments.value.map((p) => ({
                method: p.method,
                amount: Number(p.amount),
                received_amount:
                    p.method === 'cash'
                        ? Number(p.received_amount || p.amount)
                        : null,
                received_usd:
                    p.method === 'cash_usd'
                        ? Number(p.foreign_amount || p.amount / props.usdRate)
                        : null,
                received_eur:
                    p.method === 'cash_eur'
                        ? Number(p.foreign_amount || p.amount / props.eurRate)
                        : null,
                reference: methodNeedsReference(p.method)
                    ? p.reference.trim()
                    : null,
                operation_id: methodNeedsReference(p.method)
                    ? p.reference.trim()
                    : null,
                bank:
                    methodSupportsBank(p.method) && (p.bank ?? '').trim()
                        ? (p.bank ?? '').trim()
                        : null,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                emit('close');
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        },
    );
}
</script>

<template>
    <div
        v-if="show && order"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/80 p-0 backdrop-blur-xs sm:items-center sm:p-4"
    >
        <div
            class="max-h-[92dvh] w-full max-w-xl overflow-y-auto rounded-t-3xl border border-slate-800 bg-slate-900 p-4 shadow-2xl sm:rounded-2xl sm:p-6"
        >
            <div
                class="flex items-center justify-between border-b border-slate-800 pb-3"
            >
                <div>
                    <h2 class="text-base font-bold text-white sm:text-lg">
                        Facturación y Cobro Fiscal
                    </h2>
                    <p class="text-xs text-slate-400">
                        {{ table?.identifier }} - {{ order.code }}
                    </p>
                </div>
                <div class="text-right">
                    <span class="text-xs text-slate-400">Total a Pagar</span>
                    <span
                        class="block text-xl font-black text-amber-400 sm:text-2xl"
                        >Bs. {{ order.total.toFixed(2) }}</span
                    >
                    <span
                        class="block text-[11px] font-semibold text-emerald-400"
                    >
                        ≈ ${{ orderTotalUsd.toFixed(2) }} USD | €{{
                            orderTotalEur.toFixed(2)
                        }}
                        EUR
                    </span>
                </div>
            </div>

            <div class="mt-4 space-y-4">
                <div
                    class="space-y-3 rounded-xl border border-slate-800 bg-slate-950 p-3.5 sm:p-4"
                >
                    <div class="flex items-center justify-between">
                        <span
                            class="block text-xs font-bold tracking-wide text-amber-400 uppercase"
                        >
                            📋 Datos Fiscales del Adquiriente (SENIAT Venezuela)
                        </span>
                        <span class="font-mono text-[10px] text-slate-400"
                            >Providencia 0071</span
                        >
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label
                                class="block text-[11px] font-semibold text-slate-300"
                                >Nombre / Razón Social *</label
                            >
                            <input
                                v-model="customerName"
                                type="text"
                                required
                                placeholder="Juan Pérez / Empresa C.A."
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-[11px] font-semibold text-slate-300"
                                >Cédula / RIF / Pasaporte *</label
                            >
                            <input
                                v-model="customerIdentification"
                                type="text"
                                required
                                placeholder="V-12345678 / J-12345678-0"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-[11px] font-semibold text-slate-300"
                                >Domicilio Fiscal / Dirección</label
                            >
                            <input
                                v-model="customerAddress"
                                type="text"
                                placeholder="Caracas, Distrito Capital"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-[11px] font-semibold text-slate-300"
                                >Teléfono de Contacto</label
                            >
                            <input
                                v-model="customerPhone"
                                type="text"
                                placeholder="0414-0000000"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-2 gap-2 border-t border-slate-800/80 pt-2 text-[11px] sm:grid-cols-4"
                    >
                        <div
                            class="rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5"
                        >
                            <span class="block text-[10px] text-slate-400"
                                >Exento (E 0%)</span
                            >
                            <span class="font-mono font-bold text-slate-200"
                                >Bs.
                                {{ activeOrderExemptAmount.toFixed(2) }}</span
                            >
                        </div>
                        <div
                            class="rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5"
                        >
                            <span class="block text-[10px] text-slate-400"
                                >Base sin IVA (G/R)</span
                            >
                            <span class="font-mono font-bold text-slate-200"
                                >Bs.
                                {{ activeOrderTaxableBase.toFixed(2) }}</span
                            >
                        </div>
                        <div
                            class="rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5"
                        >
                            <span class="block text-[10px] text-slate-400"
                                >Del Total es IVA</span
                            >
                            <span class="font-mono font-bold text-amber-300"
                                >Bs. {{ (order.tax || 0).toFixed(2) }}</span
                            >
                        </div>
                        <div
                            class="rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5"
                        >
                            <span class="block text-[10px] text-slate-400"
                                >IGTF Divisas (3%)</span
                            >
                            <span
                                class="font-mono font-bold"
                                :class="
                                    activeOrderIgtfAmount > 0
                                        ? 'text-emerald-400'
                                        : 'text-slate-400'
                                "
                            >
                                Bs. {{ activeOrderIgtfAmount.toFixed(2) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div
                    class="flex rounded-xl border border-slate-800 bg-slate-950 p-1"
                >
                    <button
                        type="button"
                        @click="paymentMode = 'single'"
                        class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                        :class="
                            paymentMode === 'single'
                                ? 'bg-amber-500 text-slate-950 shadow-md'
                                : 'text-slate-400 hover:text-white'
                        "
                    >
                        <span>💳 Pago Único</span>
                    </button>
                    <button
                        type="button"
                        @click="paymentMode = 'split'"
                        class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-bold transition"
                        :class="
                            paymentMode === 'split'
                                ? 'bg-emerald-500 text-slate-950 shadow-md'
                                : 'text-slate-400 hover:text-white'
                        "
                    >
                        <span>🔀 Múltiples Métodos</span>
                        <span
                            class="rounded bg-black/25 px-1.5 py-0.5 text-[9px] font-black tracking-wider uppercase"
                            >Pago Mixto</span
                        >
                    </button>
                </div>

                <div v-if="paymentMode === 'single'" class="space-y-4">
                    <div>
                        <label
                            class="mb-2 block text-xs font-semibold text-slate-300"
                            >Método de Pago Seleccionado</label
                        >
                        <div
                            class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4"
                        >
                            <button
                                v-for="method in selectableMethods"
                                :key="method.key"
                                type="button"
                                @click="paymentMethod = method.key"
                                class="cursor-pointer rounded-xl border p-2.5 text-center font-bold transition"
                                :class="
                                    paymentMethod === method.key
                                        ? method.key === 'cash_usd'
                                            ? 'border-emerald-500 bg-emerald-500/20 text-emerald-300'
                                            : method.key === 'cash_eur'
                                              ? 'border-blue-500 bg-blue-500/20 text-blue-300'
                                              : 'border-amber-500 bg-amber-500/20 text-amber-300'
                                        : 'border-slate-800 bg-slate-950 text-slate-400'
                                "
                            >
                                {{ method.icon }} {{ method.label }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="paymentMethod === 'cash'"
                        class="space-y-3 rounded-xl border border-slate-800 bg-slate-950 p-4"
                    >
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-300"
                                >Monto Recibido en Bolívares (Bs.)</label
                            >
                            <input
                                v-model.number="receivedAmount"
                                type="number"
                                step="0.5"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-amber-500 focus:outline-none"
                            />
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-800 pt-2"
                        >
                            <span class="text-xs font-semibold text-slate-400"
                                >Vuelto / Cambio en Bolívares:</span
                            >
                            <span class="text-xl font-black text-emerald-400"
                                >Bs. {{ cashChange.toFixed(2) }}</span
                            >
                        </div>
                    </div>

                    <div
                        v-if="paymentMethod === 'cash_usd'"
                        class="space-y-3 rounded-xl border border-emerald-800/60 bg-slate-950 p-4"
                    >
                        <div
                            class="flex justify-between text-xs text-emerald-300"
                        >
                            <span
                                >Total en USD (Tasa
                                {{ usdRate.toFixed(2) }} Bs.):</span
                            >
                            <span class="font-bold"
                                >${{ orderTotalUsd.toFixed(2) }} USD</span
                            >
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-300"
                                >Monto Recibido en Billetes USD ($)</label
                            >
                            <input
                                v-model.number="receivedUsd"
                                type="number"
                                step="1"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-emerald-500 focus:outline-none"
                            />
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-800 pt-2"
                        >
                            <span class="text-xs font-semibold text-slate-400"
                                >Vuelto / Cambio Estimado:</span
                            >
                            <div class="text-right">
                                <span
                                    class="block text-lg font-black text-emerald-400"
                                    >${{
                                        Math.max(
                                            0,
                                            receivedUsd - orderTotalUsd,
                                        ).toFixed(2)
                                    }}
                                    USD</span
                                >
                                <span class="text-xs text-slate-400"
                                    >(o Bs. {{ cashChange.toFixed(2) }})</span
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="paymentMethod === 'cash_eur'"
                        class="space-y-3 rounded-xl border border-blue-800/60 bg-slate-950 p-4"
                    >
                        <div class="flex justify-between text-xs text-blue-300">
                            <span
                                >Total en EUR (Tasa
                                {{ eurRate.toFixed(2) }} Bs.):</span
                            >
                            <span class="font-bold"
                                >€{{ orderTotalEur.toFixed(2) }} EUR</span
                            >
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-300"
                                >Monto Recibido en Billetes EUR (€)</label
                            >
                            <input
                                v-model.number="receivedEur"
                                type="number"
                                step="1"
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-blue-500 focus:outline-none"
                            />
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-800 pt-2"
                        >
                            <span class="text-xs font-semibold text-slate-400"
                                >Vuelto / Cambio Estimado:</span
                            >
                            <div class="text-right">
                                <span
                                    class="block text-lg font-black text-blue-400"
                                    >€{{
                                        Math.max(
                                            0,
                                            receivedEur - orderTotalEur,
                                        ).toFixed(2)
                                    }}
                                    EUR</span
                                >
                                <span class="text-xs text-slate-400"
                                    >(o Bs. {{ cashChange.toFixed(2) }})</span
                                >
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="methodSupportsBank(paymentMethod)"
                        class="space-y-2 rounded-xl border border-sky-600/50 bg-slate-950 p-4"
                    >
                        <template v-if="currentMethodBanks.length > 0">
                            <label
                                class="block text-xs font-semibold text-sky-300"
                            >
                                Banco Receptor ({{
                                    bankMethodLabel(paymentMethod)
                                }}) *
                            </label>
                            <select
                                v-model="selectedBank"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-white focus:border-sky-500 focus:outline-none"
                            >
                                <option disabled value="">
                                    Seleccione el banco receptor...
                                </option>
                                <option
                                    v-for="bank in currentMethodBanks"
                                    :key="bank"
                                    :value="bank"
                                >
                                    {{ bank }}
                                </option>
                            </select>
                        </template>
                        <p v-else class="text-[11px] text-slate-400">
                            No hay bancos configurados para este método. Puede
                            agregarlos en Administración → Configuraciones.
                        </p>
                    </div>

                    <div
                        v-if="requiresReference"
                        class="space-y-2 rounded-xl border border-amber-600/50 bg-slate-950 p-4"
                    >
                        <label
                            class="block text-xs font-semibold text-amber-300"
                        >
                            ID de Operación / Folio de Referencia Bancaria /
                            TXID *
                        </label>
                        <input
                            v-model="operationReference"
                            type="text"
                            required
                            placeholder="Ej: Ref 884920, Auth 5932, Binance TXID..."
                            class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 font-mono text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p class="text-[10px] text-slate-400">
                            Este comprobante es estrictamente obligatorio para
                            conciliar la transacción contable.
                        </p>
                    </div>
                </div>

                <div v-else class="space-y-3.5">
                    <div
                        class="space-y-2 rounded-xl border bg-slate-950 p-3.5 transition"
                        :class="
                            Math.abs(splitRemaining) <= 0.02
                                ? 'border-emerald-500/50 bg-emerald-950/20'
                                : splitRemaining > 0.02
                                  ? 'border-amber-500/50 bg-amber-950/15'
                                  : 'border-rose-500/50 bg-rose-950/15'
                        "
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-400"
                                >Total a Cubrir:</span
                            >
                            <span class="font-bold text-white"
                                >Bs. {{ order.total.toFixed(2) }}</span
                            >
                        </div>
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-400"
                                >Total Asignado en Métodos:</span
                            >
                            <span class="font-bold text-slate-200"
                                >Bs. {{ totalSplitAllocated.toFixed(2) }}</span
                            >
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-800/80 pt-2 text-xs"
                        >
                            <span
                                class="font-bold"
                                :class="
                                    Math.abs(splitRemaining) <= 0.02
                                        ? 'text-emerald-400'
                                        : splitRemaining > 0.02
                                          ? 'text-amber-400'
                                          : 'text-rose-400'
                                "
                            >
                                {{
                                    Math.abs(splitRemaining) <= 0.02
                                        ? '✓ Monto Cubierto al 100%'
                                        : splitRemaining > 0.02
                                          ? 'Falta por Asignar:'
                                          : 'Monto Excedido:'
                                }}
                            </span>
                            <span
                                class="text-sm font-black"
                                :class="
                                    Math.abs(splitRemaining) <= 0.02
                                        ? 'text-emerald-400'
                                        : splitRemaining > 0.02
                                          ? 'text-amber-400'
                                          : 'text-rose-400'
                                "
                            >
                                Bs. {{ Math.abs(splitRemaining).toFixed(2) }}
                            </span>
                        </div>
                        <div
                            v-if="splitTotalChange > 0"
                            class="flex items-center justify-between border-t border-slate-800/80 pt-2 text-xs text-emerald-400"
                        >
                            <span class="font-semibold"
                                >Vuelto / Cambio Total Estimado:</span
                            >
                            <span class="font-bold"
                                >Bs. {{ splitTotalChange.toFixed(2) }}</span
                            >
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div
                            v-for="(line, idx) in splitPayments"
                            :key="line.id"
                            class="relative space-y-3 rounded-xl border border-slate-800 bg-slate-950 p-3 shadow-inner sm:p-4"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-800/80 pb-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="flex h-5 w-5 items-center justify-center rounded-full bg-slate-800 text-[10px] font-bold text-slate-300"
                                    >
                                        {{ idx + 1 }}
                                    </span>
                                    <span
                                        class="text-xs font-bold text-slate-200"
                                        >Método #{{ idx + 1 }}</span
                                    >
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        v-if="splitRemaining > 0.02"
                                        type="button"
                                        @click="autoFillRemaining(line)"
                                        class="cursor-pointer rounded border border-amber-500/40 bg-amber-500/20 px-2 py-0.5 text-[10px] font-bold text-amber-300 transition hover:bg-amber-500/30"
                                    >
                                        Asignar Restante
                                    </button>
                                    <button
                                        v-if="splitPayments.length > 1"
                                        type="button"
                                        @click="removeSplitPaymentLine(idx)"
                                        title="Eliminar método"
                                        class="cursor-pointer rounded border border-rose-500/40 bg-rose-500/20 px-2 py-0.5 text-[10px] font-bold text-rose-300 transition hover:bg-rose-500/30"
                                    >
                                        ✕ Quitar
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        class="mb-1 block text-[11px] font-semibold text-slate-300"
                                        >Método de Pago *</label
                                    >
                                    <select
                                        v-model="line.method"
                                        @change="onSplitMethodChange(line)"
                                        class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white focus:border-emerald-500 focus:outline-none"
                                    >
                                        <option
                                            v-for="m in selectableMethods"
                                            :key="m.key"
                                            :value="m.key"
                                        >
                                            {{ m.icon }} {{ m.label }}
                                        </option>
                                    </select>
                                </div>

                                <div>
                                    <label
                                        class="mb-1 block text-[11px] font-semibold text-slate-300"
                                        >Monto en Bolívares (Bs.) *</label
                                    >
                                    <input
                                        v-model.number="line.amount"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        placeholder="0.00"
                                        @input="
                                            line.received_amount = line.amount;
                                            onSplitMethodChange(line);
                                        "
                                        class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs font-bold text-white focus:border-emerald-500 focus:outline-none"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="line.method === 'cash_usd'"
                                class="space-y-2 rounded-lg border border-emerald-800/40 bg-emerald-950/20 p-2.5"
                            >
                                <div
                                    class="flex items-center justify-between text-[11px] text-emerald-300"
                                >
                                    <span
                                        >Equivalente en USD (Tasa
                                        {{ usdRate.toFixed(2) }} Bs.):</span
                                    >
                                    <span class="font-mono font-bold"
                                        >${{
                                            (
                                                (line.amount || 0) / usdRate
                                            ).toFixed(2)
                                        }}
                                        USD</span
                                    >
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block text-[10px] font-semibold text-emerald-300"
                                        >Monto Entregado en Billetes USD
                                        ($)</label
                                    >
                                    <input
                                        v-model.number="line.foreign_amount"
                                        type="number"
                                        step="1"
                                        min="0"
                                        placeholder="Ej: 5, 10, 20..."
                                        @input="onSplitForeignChange(line)"
                                        class="w-full rounded border border-emerald-700/60 bg-slate-900 px-2.5 py-1 text-xs font-bold text-white focus:border-emerald-500 focus:outline-none"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="line.method === 'cash_eur'"
                                class="space-y-2 rounded-lg border border-blue-800/40 bg-blue-950/20 p-2.5"
                            >
                                <div
                                    class="flex items-center justify-between text-[11px] text-blue-300"
                                >
                                    <span
                                        >Equivalente en EUR (Tasa
                                        {{ eurRate.toFixed(2) }} Bs.):</span
                                    >
                                    <span class="font-mono font-bold"
                                        >€{{
                                            (
                                                (line.amount || 0) / eurRate
                                            ).toFixed(2)
                                        }}
                                        EUR</span
                                    >
                                </div>
                                <div>
                                    <label
                                        class="mb-1 block text-[10px] font-semibold text-blue-300"
                                        >Monto Entregado en Billetes EUR
                                        (€)</label
                                    >
                                    <input
                                        v-model.number="line.foreign_amount"
                                        type="number"
                                        step="1"
                                        min="0"
                                        placeholder="Ej: 5, 10, 20..."
                                        @input="onSplitForeignChange(line)"
                                        class="w-full rounded border border-blue-700/60 bg-slate-900 px-2.5 py-1 text-xs font-bold text-white focus:border-blue-500 focus:outline-none"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="line.method === 'cash'"
                                class="grid grid-cols-1 gap-3 border-t border-slate-800/60 pt-1 sm:grid-cols-2"
                            >
                                <div>
                                    <label
                                        class="mb-1 block text-[10px] font-semibold text-slate-300"
                                        >Billetes Recibidos Bs.
                                        (Opcional)</label
                                    >
                                    <input
                                        v-model.number="line.received_amount"
                                        type="number"
                                        step="0.5"
                                        min="0"
                                        placeholder="Monto recibido"
                                        class="w-full rounded border border-slate-700 bg-slate-900 px-2.5 py-1 text-xs text-white focus:border-emerald-500 focus:outline-none"
                                    />
                                </div>
                                <div
                                    class="flex flex-col justify-end text-right"
                                >
                                    <span class="text-[10px] text-slate-400"
                                        >Vuelto en esta línea:</span
                                    >
                                    <span
                                        class="text-xs font-bold text-emerald-400"
                                    >
                                        Bs.
                                        {{
                                            Math.max(
                                                0,
                                                (Number(line.received_amount) ||
                                                    0) -
                                                    (Number(line.amount) || 0),
                                            ).toFixed(2)
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="methodSupportsBank(line.method)"
                                class="border-t border-slate-800/60 pt-2"
                            >
                                <template
                                    v-if="
                                        banksForMethod(line.method).length > 0
                                    "
                                >
                                    <label
                                        class="mb-1 block text-[11px] font-semibold text-sky-300"
                                    >
                                        Banco Receptor *
                                    </label>
                                    <select
                                        v-model="line.bank"
                                        required
                                        class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white focus:border-sky-500 focus:outline-none"
                                    >
                                        <option disabled value="">
                                            Seleccione un banco...
                                        </option>
                                        <option
                                            v-for="bank in banksForMethod(
                                                line.method,
                                            )"
                                            :key="bank"
                                            :value="bank"
                                        >
                                            {{ bank }}
                                        </option>
                                    </select>
                                </template>
                                <p v-else class="text-[10px] text-slate-500">
                                    Sin bancos configurados en Ajustes.
                                </p>
                            </div>

                            <div
                                v-if="methodNeedsReference(line.method)"
                                class="border-t border-slate-800/60 pt-1"
                            >
                                <label
                                    class="mb-1 block text-[11px] font-semibold text-amber-300"
                                >
                                    ID de Operación / Referencia Bancaria / TXID
                                    *
                                </label>
                                <input
                                    v-model="line.reference"
                                    type="text"
                                    required
                                    placeholder="Ej: Ref 482910, Auth 9921, TXID..."
                                    class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 font-mono text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="addSplitPaymentLine"
                        class="flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-700 bg-slate-950/60 py-2.5 text-xs font-bold text-slate-300 transition hover:border-emerald-500 hover:bg-emerald-500/10 hover:text-emerald-300"
                    >
                        <span>➕ Agregar Otro Método de Pago</span>
                    </button>
                </div>
            </div>

            <div class="mt-6 flex justify-end space-x-3">
                <button
                    type="button"
                    @click="emit('close')"
                    class="cursor-pointer rounded-xl bg-slate-800 px-4 py-2.5 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    :disabled="isSubmitting"
                    @click="submitPayment"
                    class="cursor-pointer rounded-xl bg-emerald-500 px-5 py-2.5 text-xs font-bold text-slate-950 transition hover:bg-emerald-400 disabled:opacity-50"
                >
                    {{
                        isSubmitting ? 'Procesando...' : 'Confirmar y Facturar'
                    }}
                </button>
            </div>
        </div>
    </div>
</template>
