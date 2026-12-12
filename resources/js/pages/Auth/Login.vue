<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';

defineProps<{
    errors?: Record<string, string>;
    show_demo_accounts?: boolean;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}

function fillCredentials(email: string) {
    form.email = email;
    form.password = 'password';
}
</script>

<template>
    <div
        class="flex min-h-screen w-full flex-col items-center justify-center bg-slate-950 p-4 font-sans text-slate-100 select-none"
    >
        <div
            class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-2xl"
        >
            <!-- Header -->
            <div class="mb-8 text-center">
                <div
                    class="mb-3 inline-flex h-16 w-16 items-center justify-center rounded-2xl bg-amber-500 text-3xl font-black text-slate-950 shadow-xl shadow-amber-500/20"
                >
                    🍽️
                </div>
                <h1 class="text-2xl font-black tracking-tight text-white">
                    RESTAURANT PRO
                </h1>
                <p class="mt-1 text-xs text-slate-400">
                    Acceso seguro por credenciales de usuario
                </p>
            </div>

            <!-- Errors -->
            <div
                v-if="form.errors.email || form.errors.password"
                class="mb-4 rounded-xl border border-rose-500/50 bg-rose-950/40 p-3 text-xs text-rose-300"
            >
                {{ form.errors.email || form.errors.password }}
            </div>

            <!-- Form -->
            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label
                        class="mb-1 block text-xs font-semibold text-slate-300"
                        >Correo Electrónico</label
                    >
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        placeholder="usuario@restaurant.com"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-sm text-white transition focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1 block text-xs font-semibold text-slate-300"
                        >Contraseña</label
                    >
                    <input
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-sm text-white transition focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div class="flex items-center justify-between pt-1 text-xs">
                    <label
                        class="flex cursor-pointer items-center space-x-2 text-slate-400"
                    >
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="rounded border-slate-700 bg-slate-950 text-amber-500"
                        />
                        <span>Recordar sesión</span>
                    </label>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-2 w-full cursor-pointer rounded-xl bg-amber-500 py-3 text-sm font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400 disabled:opacity-50"
                >
                    {{
                        form.processing
                            ? 'Iniciando sesión...'
                            : 'Iniciar Sesión'
                    }}
                </button>
            </form>

            <!-- Quick Roles Demo Buttons (Local Debug Only) -->
            <div
                v-if="show_demo_accounts"
                class="mt-8 border-t border-slate-800 pt-6"
            >
                <span
                    class="mb-3 block text-center text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                >
                    Cuentas Rápidas de Prueba
                </span>
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <button
                        type="button"
                        @click="fillCredentials('mesero@restaurant.com')"
                        class="cursor-pointer rounded-lg border border-slate-800 bg-slate-950 p-2 text-left transition hover:border-amber-500 hover:text-amber-400"
                    >
                        <span class="block font-bold">Mesonero</span>
                        <span class="text-[10px] text-slate-500"
                            >mesero@restaurant.com</span
                        >
                    </button>
                    <button
                        type="button"
                        @click="fillCredentials('cajero@restaurant.com')"
                        class="cursor-pointer rounded-lg border border-slate-800 bg-slate-950 p-2 text-left transition hover:border-amber-500 hover:text-amber-400"
                    >
                        <span class="block font-bold">Cajero</span>
                        <span class="text-[10px] text-slate-500"
                            >cajero@restaurant.com</span
                        >
                    </button>
                    <button
                        type="button"
                        @click="fillCredentials('cocinero@restaurant.com')"
                        class="cursor-pointer rounded-lg border border-slate-800 bg-slate-950 p-2 text-left transition hover:border-amber-500 hover:text-amber-400"
                    >
                        <span class="block font-bold">Cocinero</span>
                        <span class="text-[10px] text-slate-500"
                            >cocinero@restaurant.com</span
                        >
                    </button>
                    <button
                        type="button"
                        @click="fillCredentials('bartender@restaurant.com')"
                        class="cursor-pointer rounded-lg border border-slate-800 bg-slate-950 p-2 text-left transition hover:border-amber-500 hover:text-amber-400"
                    >
                        <span class="block font-bold">Bartender</span>
                        <span class="text-[10px] text-slate-500"
                            >bartender@restaurant.com</span
                        >
                    </button>
                    <button
                        type="button"
                        @click="fillCredentials('admin@restaurant.com')"
                        class="col-span-2 cursor-pointer rounded-lg border border-slate-800 bg-slate-950 p-2 text-center text-left transition hover:border-amber-500 hover:text-amber-400"
                    >
                        <span class="block font-bold"
                            >Administrador General</span
                        >
                        <span class="text-[10px] text-slate-500"
                            >admin@restaurant.com</span
                        >
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
