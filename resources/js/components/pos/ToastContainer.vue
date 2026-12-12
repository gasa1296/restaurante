<script setup lang="ts">
import { useToast } from '@/composables/useToast';

const { toasts, dismiss } = useToast();
</script>

<template>
    <div
        class="pointer-events-none fixed top-16 right-3 z-[60] flex w-[calc(100%-1.5rem)] max-w-sm flex-col gap-2"
        aria-live="polite"
    >
        <div
            v-for="toast in toasts"
            :key="toast.id"
            class="pointer-events-auto flex items-start justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs font-semibold shadow-2xl backdrop-blur-md transition"
            :class="{
                'border-emerald-500/60 bg-emerald-950/95 text-emerald-200':
                    toast.type === 'success',
                'border-rose-500/60 bg-rose-950/95 text-rose-200':
                    toast.type === 'error',
                'border-amber-500/60 bg-amber-950/95 text-amber-200':
                    toast.type === 'warning',
                'border-sky-500/60 bg-sky-950/95 text-sky-200':
                    toast.type === 'info',
            }"
        >
            <div class="flex items-start gap-2">
                <span class="shrink-0">
                    {{
                        toast.type === 'success'
                            ? '✅'
                            : toast.type === 'error'
                              ? '⛔'
                              : toast.type === 'warning'
                                ? '⚠️'
                                : 'ℹ️'
                    }}
                </span>
                <span class="leading-snug">{{ toast.message }}</span>
            </div>
            <button
                type="button"
                @click="dismiss(toast.id)"
                class="shrink-0 cursor-pointer text-current opacity-70 hover:opacity-100"
                aria-label="Cerrar notificación"
            >
                ✕
            </button>
        </div>
    </div>
</template>
