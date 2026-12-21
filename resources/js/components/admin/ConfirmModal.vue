<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        message?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        danger?: boolean;
        processing?: boolean;
    }>(),
    {
        title: 'Confirmar acción',
        message: '¿Estás seguro de que deseas continuar?',
        confirmLabel: 'Confirmar',
        cancelLabel: 'Cancelar',
        danger: true,
        processing: false,
    },
);

const emit = defineEmits<{
    close: [];
    confirm: [];
}>();

const onKeydown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && props.open && !props.processing) {
        emit('close');
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            @click.self="!processing && emit('close')"
        >
            <div
                class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
            >
                <div class="flex items-start gap-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border"
                        :class="
                            danger
                                ? 'border-rose-500/40 bg-rose-500/15 text-rose-400'
                                : 'border-amber-500/40 bg-amber-500/15 text-amber-400'
                        "
                    >
                        {{ danger ? '⚠️' : 'ℹ️' }}
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-white">
                            {{ title }}
                        </h3>
                        <p class="mt-1 text-xs leading-relaxed text-slate-300">
                            {{ message }}
                        </p>
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        :disabled="processing"
                        class="cursor-pointer rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-700 disabled:opacity-50"
                        @click="emit('close')"
                    >
                        {{ cancelLabel }}
                    </button>
                    <button
                        type="button"
                        :disabled="processing"
                        class="cursor-pointer rounded-xl px-4 py-2 text-xs font-bold shadow-lg transition disabled:opacity-50"
                        :class="
                            danger
                                ? 'bg-rose-600 text-white hover:bg-rose-500'
                                : 'bg-amber-500 text-slate-950 hover:bg-amber-400'
                        "
                        @click="emit('confirm')"
                    >
                        {{ processing ? 'Procesando...' : confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
