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
                    <span>Imprimir Factura (PDF)</span>
                </a>
            </template>
        </AdminPageHeader>

        <FiscalDocumentView :document="document" />
    </AdminLayout>
</template>
