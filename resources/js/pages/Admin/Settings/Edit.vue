<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import type { AdminSettings } from '@/types/admin';

const props = defineProps<{
    settings: AdminSettings;
    availablePrintMethods: Record<string, string>;
    availableEmissionModes: Record<string, string>;
}>();

const form = useForm({
    issuer_business_name: props.settings.issuer_business_name,
    issuer_rif: props.settings.issuer_rif,
    issuer_address: props.settings.issuer_address,
    issuer_phone: props.settings.issuer_phone,
    fiscal_machine_serial: props.settings.fiscal_machine_serial,
    seniat_providence: props.settings.seniat_providence,
    fiscal_emission_mode: props.settings.fiscal_emission_mode,
    issuer_is_special_taxpayer: props.settings.issuer_is_special_taxpayer,
    control_number_range: props.settings.control_number_range,
    authorized_printer_name: props.settings.authorized_printer_name,
    authorized_printer_rif: props.settings.authorized_printer_rif,
    authorized_printer_providence: props.settings.authorized_printer_providence,
    authorized_printer_date: props.settings.authorized_printer_date,
    invoice_print_method: props.settings.invoice_print_method,
    report_print_method: props.settings.report_print_method,
    pago_movil_banks: [...(props.settings.pago_movil_banks ?? [])],
    card_banks: [...(props.settings.card_banks ?? [])],
    transfer_banks: [...(props.settings.transfer_banks ?? [])],
});

const newPagoMovilBank = ref('');
const newCardBank = ref('');
const newTransferBank = ref('');

type BankListKey = 'pago_movil_banks' | 'card_banks' | 'transfer_banks';

const addBank = (listKey: BankListKey, rawValue: string) => {
    const trimmed = rawValue.trim();
    if (!trimmed) return;

    const current = form[listKey];
    const exists = current.some(
        (bank) => bank.toLowerCase() === trimmed.toLowerCase(),
    );
    if (!exists) {
        form[listKey] = [...current, trimmed];
    }

    if (listKey === 'pago_movil_banks') {
        newPagoMovilBank.value = '';
    } else if (listKey === 'card_banks') {
        newCardBank.value = '';
    } else {
        newTransferBank.value = '';
    }
};

const removeBank = (listKey: BankListKey, index: number) => {
    form[listKey] = form[listKey].filter((_, idx) => idx !== index);
};

const submit = () => {
    if (newPagoMovilBank.value.trim()) {
        addBank('pago_movil_banks', newPagoMovilBank.value);
    }
    if (newCardBank.value.trim()) {
        addBank('card_banks', newCardBank.value);
    }
    if (newTransferBank.value.trim()) {
        addBank('transfer_banks', newTransferBank.value);
    }

    form.put('/admin/settings', {
        preserveScroll: true,
    });
};
</script>

<template>
    <AdminLayout title="Configuraciones del Sistema">
        <AdminPageHeader
            title="Configuraciones del Sistema"
            subtitle="Datos fiscales del emisor (SENIAT - Venezuela), bancos receptores de Pago Móvil / Punto de Venta / Transferencia Bancaria y métodos de impresión predeterminados."
        />

        <form class="space-y-6" @submit.prevent="submit">
            <!-- Fiscal Issuer Section -->
            <section
                class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            >
                <h2 class="text-base font-black text-white">
                    Datos Fiscales del Emisor (SENIAT - Venezuela)
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    Identificación tributaria oficial del restaurante impresa en
                    todas las facturas fiscales conforme a la Providencia
                    Administrativa SENIAT SNAT/2011/00071 (hasta la entrada en
                    vigencia plena de la Providencia SNAT/2026/00093).
                </p>

                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Nombre o Razón Social del Emisor *
                        </label>
                        <input
                            v-model="form.issuer_business_name"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.issuer_business_name"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.issuer_business_name }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            RIF del Emisor (SENIAT) *
                        </label>
                        <input
                            v-model="form.issuer_rif"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.issuer_rif"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.issuer_rif }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Domicilio Fiscal del Emisor *
                        </label>
                        <input
                            v-model="form.issuer_address"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.issuer_address"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.issuer_address }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Teléfono de Contacto *
                        </label>
                        <input
                            v-model="form.issuer_phone"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.issuer_phone"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.issuer_phone }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Serial de Máquina Fiscal / Registro Fiscal *
                        </label>
                        <input
                            v-model="form.fiscal_machine_serial"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.fiscal_machine_serial"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.fiscal_machine_serial }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Providencia Administrativa SENIAT *
                        </label>
                        <input
                            v-model="form.seniat_providence"
                            type="text"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.seniat_providence"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.seniat_providence }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Medio de Emisión Fiscal (SENIAT) *
                        </label>
                        <select
                            v-model="form.fiscal_emission_mode"
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        >
                            <option
                                v-for="(label, key) in availableEmissionModes"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors.fiscal_emission_mode"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.fiscal_emission_mode }}
                        </p>
                    </div>

                    <div class="flex items-end">
                        <label
                            class="flex w-full cursor-pointer items-start gap-3 rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5"
                        >
                            <input
                                v-model="form.issuer_is_special_taxpayer"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-900 text-amber-500 focus:ring-amber-500"
                            />
                            <span class="text-xs">
                                <span class="block font-bold text-white"
                                    >Sujeto Pasivo Especial (IGTF 3%)</span
                                >
                                <span class="text-[11px] text-slate-400">
                                    Agente de percepción del 3% para pagos en
                                    divisas (Prov. SNAT/2022/000013).
                                </span>
                            </span>
                        </label>
                    </div>

                    <div
                        v-if="form.fiscal_emission_mode !== 'fiscal_machine'"
                        class="rounded-xl border border-amber-500/30 bg-slate-950/80 p-4 sm:col-span-2"
                    >
                        <h3 class="text-xs font-bold text-amber-300">
                            Datos de Imprenta Autorizada / Digital (Art. 13 Num.
                            4, 15 y 16 Prov. 0071)
                        </h3>
                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Rango de Números de Control
                                </label>
                                <input
                                    v-model="form.control_number_range"
                                    type="text"
                                    placeholder="Desde el N° 00-00000001 hasta el N° 00-00050000"
                                    class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                                <p
                                    v-if="form.errors.control_number_range"
                                    class="mt-1 text-xs text-rose-400"
                                >
                                    {{ form.errors.control_number_range }}
                                </p>
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Razón Social de la Imprenta
                                </label>
                                <input
                                    v-model="form.authorized_printer_name"
                                    type="text"
                                    class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    RIF de la Imprenta
                                </label>
                                <input
                                    v-model="form.authorized_printer_rif"
                                    type="text"
                                    placeholder="J-30123456-0"
                                    class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 font-mono text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                                <p
                                    v-if="form.errors.authorized_printer_rif"
                                    class="mt-1 text-xs text-rose-400"
                                >
                                    {{ form.errors.authorized_printer_rif }}
                                </p>
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Providencia de Autorización
                                </label>
                                <input
                                    v-model="form.authorized_printer_providence"
                                    type="text"
                                    class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold text-slate-300"
                                >
                                    Fecha de Elaboración (DD/MM/AAAA)
                                </label>
                                <input
                                    v-model="form.authorized_printer_date"
                                    type="text"
                                    placeholder="01/01/2026"
                                    class="w-full rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 font-mono text-xs text-white focus:border-amber-500 focus:outline-none"
                                />
                                <p
                                    v-if="form.errors.authorized_printer_date"
                                    class="mt-1 text-xs text-rose-400"
                                >
                                    {{ form.errors.authorized_printer_date }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Printing Methods Section -->
            <section
                class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            >
                <h2 class="text-base font-black text-white">
                    Impresión de Facturas y Reportes
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    Configure los métodos de impresión predeterminados para la
                    emisión de facturas fiscales y reportes del sistema.
                </p>

                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Método de Impresión de Facturas *
                        </label>
                        <select
                            v-model="form.invoice_print_method"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        >
                            <option
                                v-for="(label, key) in availablePrintMethods"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-400">
                            Formato utilizado para imprimir facturas y
                            comprobantes fiscales. Por ahora solo está
                            habilitado PDF.
                        </p>
                        <p
                            v-if="form.errors.invoice_print_method"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.invoice_print_method }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Método de Impresión de Reportes *
                        </label>
                        <select
                            v-model="form.report_print_method"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        >
                            <option
                                v-for="(label, key) in availablePrintMethods"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-400">
                            Formato utilizado para imprimir reportes operativos,
                            analíticos y Corte Z. Por ahora solo está habilitado
                            PDF.
                        </p>
                        <p
                            v-if="form.errors.report_print_method"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.report_print_method }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Receiving Banks Section -->
            <section
                class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            >
                <h2 class="text-base font-black text-white">
                    Bancos Receptores (Pago Móvil, Punto de Venta y
                    Transferencia Bancaria)
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    Configure por separado los bancos donde el restaurante
                    recibe pagos por Pago Móvil, Punto de Venta / Tarjeta y
                    Transferencia Bancaria. Estas listas aparecerán como
                    opciones seleccionables al cobrar en el POS.
                </p>

                <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-3">
                    <!-- Pago Móvil Banks -->
                    <div
                        class="flex flex-col rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-white">
                                    📲 Bancos para Pago Móvil
                                </h3>
                                <p class="text-[11px] text-slate-400">
                                    Opciones mostradas al seleccionar el método
                                    Pago Móvil.
                                </p>
                            </div>
                            <span
                                class="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] font-bold text-amber-300"
                            >
                                {{ form.pago_movil_banks.length }}
                            </span>
                        </div>

                        <div class="flex gap-2">
                            <input
                                v-model="newPagoMovilBank"
                                type="text"
                                maxlength="120"
                                placeholder="Ej: Banesco, Mercantil, Banco de Venezuela..."
                                class="flex-1 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
                                @keydown.enter.prevent="
                                    addBank(
                                        'pago_movil_banks',
                                        newPagoMovilBank,
                                    )
                                "
                            />
                            <button
                                type="button"
                                class="cursor-pointer rounded-xl bg-amber-500/20 px-3.5 py-2 text-xs font-bold text-amber-300 transition hover:bg-amber-500/30"
                                @click="
                                    addBank(
                                        'pago_movil_banks',
                                        newPagoMovilBank,
                                    )
                                "
                            >
                                + Agregar
                            </button>
                        </div>

                        <p
                            v-if="form.errors.pago_movil_banks"
                            class="mt-1.5 text-xs text-rose-400"
                        >
                            {{ form.errors.pago_movil_banks }}
                        </p>

                        <div
                            v-if="form.pago_movil_banks.length === 0"
                            class="mt-4 rounded-lg border border-dashed border-slate-800 bg-slate-900/50 px-3 py-4 text-center text-xs text-slate-500"
                        >
                            Sin bancos configurados para Pago Móvil.
                        </div>
                        <ul v-else class="mt-3 flex flex-wrap gap-2">
                            <li
                                v-for="(bank, idx) in form.pago_movil_banks"
                                :key="`${bank}-${idx}`"
                                class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-100"
                            >
                                <span>{{ bank }}</span>
                                <button
                                    type="button"
                                    class="cursor-pointer text-slate-400 transition hover:text-rose-400"
                                    :title="`Eliminar ${bank}`"
                                    @click="removeBank('pago_movil_banks', idx)"
                                >
                                    ✕
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- Card / POS Terminal Banks -->
                    <div
                        class="flex flex-col rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-white">
                                    💳 Bancos para Punto de Venta / Tarjeta
                                </h3>
                                <p class="text-[11px] text-slate-400">
                                    Opciones mostradas al seleccionar el método
                                    Tarjeta / Punto de Venta.
                                </p>
                            </div>
                            <span
                                class="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] font-bold text-sky-300"
                            >
                                {{ form.card_banks.length }}
                            </span>
                        </div>

                        <div class="flex gap-2">
                            <input
                                v-model="newCardBank"
                                type="text"
                                maxlength="120"
                                placeholder="Ej: Bancamiga, BBVA Provincial, BNC..."
                                class="flex-1 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-sky-500 focus:outline-none"
                                @keydown.enter.prevent="
                                    addBank('card_banks', newCardBank)
                                "
                            />
                            <button
                                type="button"
                                class="cursor-pointer rounded-xl bg-sky-500/20 px-3.5 py-2 text-xs font-bold text-sky-300 transition hover:bg-sky-500/30"
                                @click="addBank('card_banks', newCardBank)"
                            >
                                + Agregar
                            </button>
                        </div>

                        <p
                            v-if="form.errors.card_banks"
                            class="mt-1.5 text-xs text-rose-400"
                        >
                            {{ form.errors.card_banks }}
                        </p>

                        <div
                            v-if="form.card_banks.length === 0"
                            class="mt-4 rounded-lg border border-dashed border-slate-800 bg-slate-900/50 px-3 py-4 text-center text-xs text-slate-500"
                        >
                            Sin bancos configurados para Punto de Venta /
                            Tarjeta.
                        </div>
                        <ul v-else class="mt-3 flex flex-wrap gap-2">
                            <li
                                v-for="(bank, idx) in form.card_banks"
                                :key="`${bank}-${idx}`"
                                class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-100"
                            >
                                <span>{{ bank }}</span>
                                <button
                                    type="button"
                                    class="cursor-pointer text-slate-400 transition hover:text-rose-400"
                                    :title="`Eliminar ${bank}`"
                                    @click="removeBank('card_banks', idx)"
                                >
                                    ✕
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- Bank Transfer Banks -->
                    <div
                        class="flex flex-col rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                    >
                        <div class="mb-3 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-white">
                                    🏦 Bancos para Transferencia Bancaria
                                </h3>
                                <p class="text-[11px] text-slate-400">
                                    Opciones mostradas al seleccionar el método
                                    Transferencia Bancaria.
                                </p>
                            </div>
                            <span
                                class="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] font-bold text-emerald-300"
                            >
                                {{ form.transfer_banks.length }}
                            </span>
                        </div>

                        <div class="flex gap-2">
                            <input
                                v-model="newTransferBank"
                                type="text"
                                maxlength="120"
                                placeholder="Ej: Banesco, Provincial, Mercantil..."
                                class="flex-1 rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-emerald-500 focus:outline-none"
                                @keydown.enter.prevent="
                                    addBank('transfer_banks', newTransferBank)
                                "
                            />
                            <button
                                type="button"
                                class="cursor-pointer rounded-xl bg-emerald-500/20 px-3.5 py-2 text-xs font-bold text-emerald-300 transition hover:bg-emerald-500/30"
                                @click="
                                    addBank('transfer_banks', newTransferBank)
                                "
                            >
                                + Agregar
                            </button>
                        </div>

                        <p
                            v-if="form.errors.transfer_banks"
                            class="mt-1.5 text-xs text-rose-400"
                        >
                            {{ form.errors.transfer_banks }}
                        </p>

                        <div
                            v-if="form.transfer_banks.length === 0"
                            class="mt-4 rounded-lg border border-dashed border-slate-800 bg-slate-900/50 px-3 py-4 text-center text-xs text-slate-500"
                        >
                            Sin bancos configurados para Transferencia Bancaria.
                        </div>
                        <ul v-else class="mt-3 flex flex-wrap gap-2">
                            <li
                                v-for="(bank, idx) in form.transfer_banks"
                                :key="`${bank}-${idx}`"
                                class="flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-100"
                            >
                                <span>{{ bank }}</span>
                                <button
                                    type="button"
                                    class="cursor-pointer text-slate-400 transition hover:text-rose-400"
                                    :title="`Eliminar ${bank}`"
                                    @click="removeBank('transfer_banks', idx)"
                                >
                                    ✕
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-6 py-2.5 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400 disabled:opacity-50"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : 'Guardar Configuraciones'
                    }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
