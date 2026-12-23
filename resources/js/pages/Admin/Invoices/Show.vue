<script setup lang="ts">
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import FiscalDocumentView from '@/components/admin/FiscalDocumentView.vue';
import type { FiscalDocumentDetail } from '@/types/admin';

defineProps<{
    document: FiscalDocumentDetail;
}>();
</script>

<template>
    <AdminLayout :title="`Factura ${document.document_number}`">
        <AdminPageHeader
            :title="`Factura ${document.document_number}`"
            :subtitle="`Control SENIAT ${document.control_number} · Comanda ${document.order_code}`"
            back-href="/admin/invoices"
            back-label="Volver a Facturas"
        >
            <template #actions>
                <a
                    :href="document.print_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400"
                >
                    <span>🖨️</span>
                    <span>{{
                        document.is_original_printed
                            ? 'Imprimir Copia — Sin Crédito Fiscal (PDF)'
                            : 'Imprimir Original (PDF)'
                    }}</span>
                </a>
                <a
                    v-if="
                        !document.is_original_printed && document.print_copy_url
                    "
                    :href="document.print_copy_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:border-amber-500/50 hover:text-amber-300"
                >
                    <span>Imprimir Copia</span>
                </a>
            </template>
        </AdminPageHeader>

        <FiscalDocumentView :document="document" />
    </AdminLayout>
</template>
