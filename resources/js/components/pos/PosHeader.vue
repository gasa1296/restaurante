<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import type { PosAuthUser } from '@/types/pos';

defineProps<{
    usdRate: number;
    eurRate: number;
    totalReadyItems: number;
    hasOpenShift: boolean;
    authUser: PosAuthUser;
}>();

const emit = defineEmits<{
    openOrderTab: [];
    openCashModal: [];
}>();

const showMobileMenu = ref(false);
</script>

<template>
    <header
        class="z-30 border-b border-slate-800/90 bg-slate-950/95 px-3 py-2 shadow-lg backdrop-blur-md sm:px-5 sm:py-2.5"
    >
        <div class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2.5 sm:gap-3.5">
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-amber-600 text-lg font-black text-slate-950 shadow-lg shadow-amber-500/20 sm:h-10 sm:w-10 sm:text-xl"
                >
                    🍽️
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1
                            class="truncate text-sm font-black tracking-tight text-white sm:text-base md:text-lg"
                        >
                            RESTAURANT PRO POS
                        </h1>
                        <span
                            class="hidden items-center rounded-full border border-amber-500/30 bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-300 sm:inline-flex"
                        >
                            Omnicanal
                        </span>
                    </div>
                    <div
                        class="mt-0.5 flex items-center gap-2 text-[10px] text-slate-400 sm:text-xs"
                    >
                        <span class="inline-flex items-center gap-1">
                            💵
                            <strong class="text-emerald-400"
                                >{{ usdRate.toFixed(2) }} Bs.</strong
                            >
                        </span>
                        <span class="text-slate-700">•</span>
                        <span class="inline-flex items-center gap-1">
                            💶
                            <strong class="text-blue-400"
                                >{{ eurRate.toFixed(2) }} Bs.</strong
                            >
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-1.5 sm:gap-2.5">
                <button
                    v-if="totalReadyItems > 0"
                    type="button"
                    @click="emit('openOrderTab')"
                    class="flex animate-pulse cursor-pointer items-center gap-1.5 rounded-xl border border-emerald-500/80 bg-emerald-950 px-2.5 py-1.5 text-[11px] font-black text-emerald-300 shadow-md shadow-emerald-950/60 sm:px-3 sm:text-xs"
                >
                    <span>🔔</span>
                    <span
                        >{{ totalReadyItems }}
                        <span class="hidden sm:inline">platillo(s)</span>
                        listo(s)</span
                    >
                </button>

                <div class="hidden items-center gap-1.5 md:flex">
                    <Link
                        v-if="authUser.can_view_kitchen"
                        href="/kds/kitchen"
                        class="flex items-center gap-1.5 rounded-xl border border-orange-800/60 bg-orange-950/60 px-2.5 py-1.5 text-xs font-bold text-orange-300 transition hover:bg-orange-900/70"
                    >
                        <span>👨‍🍳</span>
                        <span class="hidden xl:inline">KDS</span>
                        <span>Cocina</span>
                    </Link>
                    <Link
                        v-if="authUser.can_view_bar"
                        href="/kds/bar"
                        class="flex items-center gap-1.5 rounded-xl border border-cyan-800/60 bg-cyan-950/60 px-2.5 py-1.5 text-xs font-bold text-cyan-300 transition hover:bg-cyan-900/70"
                    >
                        <span>🍸</span>
                        <span class="hidden xl:inline">KDS</span>
                        <span>Barra</span>
                    </Link>
                    <a
                        v-if="authUser.can_access_admin"
                        href="/admin"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex items-center gap-1.5 rounded-xl border border-slate-700/70 bg-slate-800/90 px-2.5 py-1.5 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                    >
                        <span>⚙️</span>
                        <span class="hidden xl:inline">Panel</span>
                        <span>Admin</span>
                    </a>
                </div>

                <button
                    v-if="authUser.can_manage_cash"
                    type="button"
                    @click="emit('openCashModal')"
                    class="flex cursor-pointer items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-xs font-bold transition active:scale-95 sm:px-3"
                    :class="
                        hasOpenShift
                            ? 'border-emerald-600/80 bg-emerald-950/60 text-emerald-300 hover:bg-emerald-900/60'
                            : 'border-rose-600/80 bg-rose-950/60 text-rose-300 hover:bg-rose-900/60'
                    "
                >
                    <span>💼</span>
                    <span class="hidden sm:inline">{{
                        hasOpenShift ? 'Caja / Turno' : 'Abrir Caja'
                    }}</span>
                </button>

                <div
                    class="hidden items-center gap-2 border-l border-slate-800 pl-2.5 text-right sm:flex"
                >
                    <div>
                        <span
                            class="block text-xs leading-tight font-bold text-slate-200"
                            >{{ authUser.name }}</span
                        >
                        <span
                            class="block text-[10px] font-black tracking-wider text-amber-400 uppercase"
                            >{{ authUser.role || 'Personal' }}</span
                        >
                    </div>
                </div>

                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="hidden cursor-pointer items-center gap-1 rounded-xl border border-slate-800 bg-slate-900 px-2.5 py-1.5 text-xs font-bold text-rose-400 transition hover:border-rose-800 hover:bg-rose-950/60 sm:inline-flex"
                    title="Cerrar sesión"
                >
                    <span>🚪</span>
                    <span class="hidden xl:inline">Salir</span>
                </Link>

                <button
                    type="button"
                    @click="showMobileMenu = !showMobileMenu"
                    class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl border border-slate-800 bg-slate-900 text-slate-300 hover:text-white md:hidden"
                    title="Menú de estaciones y usuario"
                >
                    <span v-if="!showMobileMenu" class="text-base">☰</span>
                    <span v-else class="text-sm">✕</span>
                </button>
            </div>
        </div>

        <div
            v-if="showMobileMenu"
            class="mt-2.5 flex flex-col gap-2 border-t border-slate-800/80 pt-2.5 md:hidden"
        >
            <div class="flex items-center justify-between px-1">
                <div class="text-xs">
                    <span class="font-bold text-white">{{
                        authUser.name
                    }}</span>
                    <span
                        class="ml-2 rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-black text-amber-300 uppercase"
                    >
                        {{ authUser.role || 'Personal' }}
                    </span>
                </div>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="cursor-pointer rounded-lg border border-rose-700/60 bg-rose-950/60 px-3 py-1 text-xs font-bold text-rose-300"
                >
                    🚪 Cerrar Sesión
                </Link>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <Link
                    v-if="authUser.can_view_kitchen"
                    href="/kds/kitchen"
                    class="flex items-center justify-center gap-1.5 rounded-xl border border-orange-800/60 bg-orange-950/60 py-2 text-xs font-bold text-orange-300"
                >
                    👨‍🍳 Cocina
                </Link>
                <Link
                    v-if="authUser.can_view_bar"
                    href="/kds/bar"
                    class="flex items-center justify-center gap-1.5 rounded-xl border border-cyan-800/60 bg-cyan-950/60 py-2 text-xs font-bold text-cyan-300"
                >
                    🍸 Barra
                </Link>
                <a
                    v-if="authUser.can_access_admin"
                    href="/admin"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center justify-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800 py-2 text-xs font-bold text-slate-200"
                >
                    ⚙️ Admin
                </a>
            </div>
        </div>
    </header>
</template>
