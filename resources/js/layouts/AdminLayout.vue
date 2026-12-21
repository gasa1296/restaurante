<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import ToastContainer from '@/components/pos/ToastContainer.vue';
import { useToast } from '@/composables/useToast';

defineProps<{
    title?: string;
}>();

interface SharedAuthUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
    permissions: string[];
}

interface SharedPageProps {
    auth?: {
        user?: SharedAuthUser | null;
    };
    flash?: {
        success?: string | null;
        error?: string | null;
        warning?: string | null;
    };
    [key: string]: unknown;
}

const page = usePage<SharedPageProps>();
const toast = useToast();
const mobileSidebarOpen = ref(false);

const currentUrl = computed(() => page.url.split('?')[0] ?? '/admin');
const authUser = computed(() => page.props.auth?.user ?? null);
const permissions = computed(() => authUser.value?.permissions ?? []);

const hasPermission = (perm: string): boolean => {
    if (authUser.value?.roles?.includes('admin')) {
        return true;
    }
    return permissions.value.includes(perm);
};

interface NavItem {
    label: string;
    href: string;
    icon: string;
    matchPrefix?: string;
    exact?: boolean;
    visible?: boolean;
}

interface NavGroup {
    group: string;
    items: NavItem[];
}

const navGroups = computed<NavGroup[]>(() => [
    {
        group: 'Principal',
        items: [
            {
                label: 'Dashboard & Analíticas',
                href: '/admin',
                icon: '📊',
                exact: true,
                visible: true,
            },
        ],
    },
    {
        group: 'Restaurante & Salón',
        items: [
            {
                label: 'Áreas',
                href: '/admin/areas',
                icon: '🛋️',
                matchPrefix: '/admin/areas',
                visible: true,
            },
            {
                label: 'Mesas',
                href: '/admin/dining-tables',
                icon: '🪑',
                matchPrefix: '/admin/dining-tables',
                visible: true,
            },
            {
                label: 'Clientes',
                href: '/admin/customers',
                icon: '👥',
                matchPrefix: '/admin/customers',
                visible: true,
            },
        ],
    },
    {
        group: 'Catálogo & Menú',
        items: [
            {
                label: 'Categorías',
                href: '/admin/categories',
                icon: '🏷️',
                matchPrefix: '/admin/categories',
                visible: true,
            },
            {
                label: 'Productos / Platillos',
                href: '/admin/products',
                icon: '🍽️',
                matchPrefix: '/admin/products',
                visible: true,
            },
            {
                label: 'Materias Primas',
                href: '/admin/raw-materials',
                icon: '📦',
                matchPrefix: '/admin/raw-materials',
                visible: hasPermission('catalog.manage'),
            },
        ],
    },
    {
        group: 'Ventas & Operaciones',
        items: [
            {
                label: 'Órdenes',
                href: '/admin/orders',
                icon: '📋',
                matchPrefix: '/admin/orders',
                visible: true,
            },
            {
                label: 'Precuentas',
                href: '/admin/prebills',
                icon: '🧾',
                matchPrefix: '/admin/prebills',
                visible: true,
            },
            {
                label: 'Facturas / Tickets',
                href: '/admin/invoices',
                icon: '💵',
                matchPrefix: '/admin/invoices',
                visible: true,
            },
        ],
    },
    {
        group: 'Ajustes & Configuración',
        items: [
            {
                label: 'Tasas de Cambio',
                href: '/admin/exchange-rates',
                icon: '💱',
                matchPrefix: '/admin/exchange-rates',
                visible: true,
            },
            {
                label: 'Configuraciones',
                href: '/admin/settings',
                icon: '⚙️',
                matchPrefix: '/admin/settings',
                visible: hasPermission('settings.manage'),
            },
        ],
    },
]);

const isActiveRoute = (item: NavItem): boolean => {
    const path = currentUrl.value;
    if (item.exact) {
        return path === item.href || path === `${item.href}/`;
    }
    if (item.matchPrefix) {
        return (
            path === item.matchPrefix || path.startsWith(`${item.matchPrefix}/`)
        );
    }
    return path === item.href;
};

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;
        if (flash.success) toast.success(flash.success);
        if (flash.error) toast.error(flash.error);
        if (flash.warning) toast.warning(flash.warning);
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <Head :title="title ? `${title} · Admin` : 'Panel de Administración'" />
    <div class="flex min-h-screen bg-slate-950 font-sans text-slate-100">
        <ToastContainer />

        <!-- Mobile Backdrop -->
        <div
            v-if="mobileSidebarOpen"
            class="fixed inset-0 z-40 bg-black/70 backdrop-blur-xs lg:hidden"
            @click="mobileSidebarOpen = false"
        />

        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-68 shrink-0 flex-col border-r border-slate-800/90 bg-slate-950 transition-transform duration-200 lg:static lg:translate-x-0"
            :class="mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- Brand Header -->
            <div
                class="flex h-16 items-center justify-between border-b border-slate-800/90 px-4"
            >
                <Link href="/admin" class="flex items-center gap-3">
                    <div
                        class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-amber-600 text-lg font-black text-slate-950 shadow-lg shadow-amber-500/20"
                    >
                        🍽️
                    </div>
                    <div>
                        <span
                            class="block text-sm font-black tracking-tight text-white"
                            >RESTAURANT PRO</span
                        >
                        <span
                            class="block text-[10px] font-bold tracking-wider text-amber-400 uppercase"
                            >Panel Administrativo</span
                        >
                    </div>
                </Link>
                <button
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
                    aria-label="Cerrar menú lateral"
                    @click="mobileSidebarOpen = false"
                >
                    ✕
                </button>
            </div>

            <!-- Navigation -->
            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                <div v-for="group in navGroups" :key="group.group">
                    <p
                        class="mb-1.5 px-3 text-[10px] font-black tracking-widest text-slate-500 uppercase"
                    >
                        {{ group.group }}
                    </p>
                    <ul class="space-y-1">
                        <template v-for="item in group.items" :key="item.href">
                            <li v-if="item.visible !== false">
                                <Link
                                    :href="item.href"
                                    class="flex items-center gap-3 rounded-xl px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        isActiveRoute(item)
                                            ? 'border border-amber-500/40 bg-amber-500/15 text-amber-300 shadow-xs'
                                            : 'border border-transparent text-slate-300 hover:bg-slate-900 hover:text-white'
                                    "
                                    @click="mobileSidebarOpen = false"
                                >
                                    <span class="text-base leading-none">{{
                                        item.icon
                                    }}</span>
                                    <span>{{ item.label }}</span>
                                </Link>
                            </li>
                        </template>
                    </ul>
                </div>
            </nav>

            <!-- Quick Links & User Footer -->
            <div class="space-y-2.5 border-t border-slate-800/90 p-3">
                <div class="grid grid-cols-3 gap-1.5">
                    <Link
                        href="/pos"
                        class="flex items-center justify-center gap-1 rounded-lg border border-amber-500/30 bg-amber-500/10 py-1.5 text-[11px] font-bold text-amber-300 transition hover:bg-amber-500/20"
                    >
                        <span>🖥️</span>
                        <span>POS</span>
                    </Link>
                    <Link
                        href="/kds/kitchen"
                        class="flex items-center justify-center gap-1 rounded-lg border border-orange-800/60 bg-orange-950/60 py-1.5 text-[11px] font-bold text-orange-300 transition hover:bg-orange-900/60"
                    >
                        <span>🍳</span>
                        <span>Cocina</span>
                    </Link>
                    <Link
                        href="/kds/bar"
                        class="flex items-center justify-center gap-1 rounded-lg border border-cyan-800/60 bg-cyan-950/60 py-1.5 text-[11px] font-bold text-cyan-300 transition hover:bg-cyan-900/60"
                    >
                        <span>🍸</span>
                        <span>Bar</span>
                    </Link>
                </div>

                <div
                    v-if="authUser"
                    class="flex items-center justify-between gap-2 rounded-xl border border-slate-800 bg-slate-900/80 px-3 py-2"
                >
                    <div class="min-w-0">
                        <p class="truncate text-xs font-bold text-white">
                            {{ authUser.name }}
                        </p>
                        <p
                            class="truncate text-[10px] font-bold tracking-wider text-amber-400 uppercase"
                        >
                            {{ authUser.roles[0] ?? 'Admin' }}
                        </p>
                    </div>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="shrink-0 cursor-pointer rounded-lg border border-rose-800/60 bg-rose-950/60 px-2.5 py-1 text-[11px] font-bold text-rose-300 transition hover:bg-rose-900/70"
                        title="Cerrar sesión"
                    >
                        Salir
                    </Link>
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-800/90 bg-slate-950/90 px-4 backdrop-blur-md sm:px-6"
            >
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl border border-slate-800 bg-slate-900 text-slate-300 hover:text-white lg:hidden"
                        aria-label="Abrir menú lateral"
                        @click="mobileSidebarOpen = true"
                    >
                        ☰
                    </button>
                    <span class="text-sm font-bold text-slate-200 sm:text-base">
                        {{ title || 'Panel de Administración' }}
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <Link
                        href="/pos"
                        class="hidden items-center gap-1.5 rounded-xl border border-slate-800 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-slate-300 transition hover:border-amber-500/40 hover:text-amber-300 sm:inline-flex"
                    >
                        <span>🖥️</span>
                        <span>Ir al POS</span>
                    </Link>
                </div>
            </header>

            <main class="flex-1 p-4 sm:p-6">
                <div class="mx-auto max-w-7xl space-y-6">
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
