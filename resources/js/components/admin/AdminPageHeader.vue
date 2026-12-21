<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    title: string;
    subtitle?: string;
    backHref?: string;
    backLabel?: string;
}>();
</script>

<template>
    <div
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <div>
            <div v-if="backHref" class="mb-1.5">
                <Link
                    :href="backHref"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 transition hover:text-amber-300"
                >
                    <span>←</span>
                    <span>{{ backLabel || 'Volver' }}</span>
                </Link>
            </div>
            <h1
                class="text-xl font-black tracking-tight text-white sm:text-2xl"
            >
                {{ title }}
            </h1>
            <p v-if="subtitle" class="mt-0.5 text-xs text-slate-400 sm:text-sm">
                {{ subtitle }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
