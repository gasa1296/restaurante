<script setup lang="ts">
import type { PrintDocument } from '@/types/pos';

defineProps<{
    show: boolean;
    document: PrintDocument | null;
}>();

const emit = defineEmits<{
    close: [];
}>();
</script>

<template>
    <div
        v-if="show && document"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/80 p-0 backdrop-blur-xs sm:items-center sm:p-4"
    >
        <div
            class="flex max-h-[92dvh] w-full max-w-2xl flex-col rounded-t-3xl border border-slate-800 bg-slate-900 p-4 shadow-2xl sm:rounded-2xl sm:p-6"
        >
            <div
                class="flex items-center justify-between border-b border-slate-800 pb-3"
            >
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-base font-bold text-white sm:text-lg">
                            🖨️
                            {{
                                document.type === 'invoice'
                                    ? 'Factura Fiscal Emitida'
                                    : 'Precuenta Generada'
                            }}
                        </span>
                        <span
                            class="rounded border border-amber-500/50 bg-amber-500/20 px-2 py-0.5 text-[11px] font-bold text-amber-300 uppercase"
                        >
                            Método: {{ document.method.toUpperCase() }}
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-slate-400">
                        Documento Nro:
                        <span class="font-mono text-slate-200">{{
                            document.code
                        }}</span>
                    </p>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    class="cursor-pointer rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-bold text-slate-300 hover:bg-slate-700"
                >
                    ✕
                </button>
            </div>

            <div
                class="mt-4 flex-1 overflow-hidden rounded-xl border border-slate-800 bg-slate-950"
            >
                <iframe
                    v-if="document.method === 'pdf'"
                    :src="document.url"
                    class="h-[55dvh] w-full bg-white sm:h-[65vh]"
                    title="Vista previa de impresión PDF"
                />
            </div>

            <div
                class="mt-4 flex flex-col justify-between gap-2 border-t border-slate-800 pt-2 sm:flex-row sm:items-center"
            >
                <span class="text-[11px] text-slate-400">
                    Impresión generada automáticamente según el método
                    configurado ({{ document.method.toUpperCase() }}).
                </span>
                <div class="flex items-center justify-end gap-2">
                    <a
                        :href="document.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow transition hover:bg-blue-500"
                    >
                        📄 Abrir / Imprimir PDF
                    </a>
                    <button
                        type="button"
                        @click="emit('close')"
                        class="cursor-pointer rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                    >
                        Cerrar
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
