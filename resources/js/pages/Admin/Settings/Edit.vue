<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import type { AdminSettings } from '@/types/admin';

const props = defineProps<{
    settings: AdminSettings;
    availablePrintMethods: Record<string, string>;
}>();

const form = useForm({
    issuer_business_name: props.settings.issuer_business_name,
    issuer_rif: props.settings.issuer_rif,
    issuer_address: props.settings.issuer_address,
    issuer_phone: props.settings.issuer_phone,
    fiscal_machine_serial: props.settings.fiscal_machine_serial,
    seniat_providence: props.settings.seniat_providence,
    invoice_print_method: props.settings.invoice_print_method,
    report_print_method: props.settings.report_print_method,
});

const submit = () => {
    form.put('/admin/settings', {
        preserveScroll: true,
    });
};
</script>

<template>
    <AdminLayout title="Configuraciones del Sistema">
        <AdminPageHeader
            title="Configuraciones del Sistema"
            subtitle="Datos fiscales del emisor (SENIAT - Venezuela) y métodos de impresión predeterminados."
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
