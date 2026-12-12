<script setup lang="ts">
import { ref, watch } from 'vue';
import type { Product } from '@/types/pos';

const props = defineProps<{
    show: boolean;
    product: Product | null;
}>();

const emit = defineEmits<{
    close: [];
    confirm: [payload: { productId: number; quantity: number; notes: string }];
}>();

const itemQuantity = ref(1);
const itemNotes = ref('');

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            itemQuantity.value = 1;
            itemNotes.value = '';
        }
    },
);

function submit() {
    if (!props.product) return;
    emit('confirm', {
        productId: props.product.id,
        quantity: itemQuantity.value,
        notes: itemNotes.value.trim(),
    });
}
</script>

<template>
    <div
        v-if="show && product"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-xs"
    >
        <div
            class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
        >
            <h2 class="text-base font-bold text-white">
                Agregar: {{ product.name }}
            </h2>
            <p class="mt-0.5 text-xs font-semibold text-amber-400">
                Bs. {{ product.effective_price.toFixed(2) }} c/u
            </p>

            <div class="mt-4 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300"
                        >Cantidad</label
                    >
                    <div class="mt-1 flex items-center space-x-3">
                        <button
                            type="button"
                            @click="
                                itemQuantity = Math.max(1, itemQuantity - 1)
                            "
                            class="h-9 w-9 cursor-pointer rounded-lg bg-slate-800 text-lg font-bold text-white hover:bg-slate-700"
                        >
                            -
                        </button>
                        <span
                            class="w-8 text-center text-lg font-bold text-white"
                            >{{ itemQuantity }}</span
                        >
                        <button
                            type="button"
                            @click="itemQuantity++"
                            class="h-9 w-9 cursor-pointer rounded-lg bg-slate-800 text-lg font-bold text-white hover:bg-slate-700"
                        >
                            +
                        </button>
                    </div>
                </div>

                <div v-if="product.allow_notes">
                    <label class="block text-xs font-semibold text-slate-300"
                        >Instrucciones de Cocina / Notas</label
                    >
                    <textarea
                        v-model="itemNotes"
                        rows="2"
                        placeholder="Ej: Término medio, sin cebolla, salsa aparte..."
                        class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
                    ></textarea>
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
                    Agregar a Comanda
                </button>
            </div>
        </div>
    </div>
</template>
