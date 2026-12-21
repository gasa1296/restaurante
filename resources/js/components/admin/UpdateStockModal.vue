<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import type { ProductItem } from '@/types/admin';

const props = defineProps<{
    open: boolean;
    product: ProductItem | null;
}>();

const emit = defineEmits<{
    close: [];
}>();

const form = useForm({
    current_stock: 0,
});

watch(
    () => props.product,
    (p) => {
        if (p) {
            form.current_stock = p.current_stock;
            form.clearErrors();
        }
    },
    { immediate: true },
);

const submit = () => {
    if (!props.product) return;
    form.patch(`/admin/products/${props.product.id}/stock`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && product"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            aria-label="Actualizar Existencia"
            @click.self="!form.processing && emit('close')"
        >
            <div
                class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
            >
                <h3 class="text-base font-black text-white">
                    Actualizar Existencia
                </h3>
                <p class="mt-1 text-xs text-slate-400">
                    {{ product.name }} ({{ product.sku }})
                </p>

                <form class="mt-4 space-y-4" @submit.prevent="submit">
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Nueva Existencia Total ({{
                                product.unit_of_measure
                            }})
                        </label>
                        <input
                            v-model.number="form.current_stock"
                            type="number"
                            step="0.0001"
                            min="0"
                            required
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.current_stock"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.current_stock }}
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="cursor-pointer rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                            @click="emit('close')"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="cursor-pointer rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50"
                        >
                            {{
                                form.processing
                                    ? 'Guardando...'
                                    : 'Guardar Stock'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
