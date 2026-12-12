<script setup lang="ts">
import { ref, watch } from 'vue';
import { getCsrfToken, type DiningTable } from '@/types/pos';

const props = defineProps<{
    show: boolean;
    table: DiningTable | null;
}>();

const emit = defineEmits<{
    close: [];
    verified: [table: DiningTable];
}>();

const enteredPin = ref('');
const pinError = ref('');
const isVerifying = ref(false);

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            enteredPin.value = '';
            pinError.value = '';
        }
    },
);

function appendPinDigit(digit: string) {
    if (isVerifying.value || enteredPin.value.length >= 6) return;
    enteredPin.value += digit;
    pinError.value = '';
    if (enteredPin.value.length === 4) {
        void verifyPin();
    }
}

function backspacePin() {
    if (isVerifying.value) return;
    enteredPin.value = enteredPin.value.slice(0, -1);
    pinError.value = '';
}

async function verifyPin() {
    if (!enteredPin.value || !props.table || isVerifying.value) return;

    try {
        isVerifying.value = true;
        const res = await fetch('/pos/verify-pin', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                Accept: 'application/json',
            },
            body: JSON.stringify({
                pin: enteredPin.value,
                table_id: props.table.id,
            }),
        });

        if (res.status === 429) {
            pinError.value =
                'Demasiados intentos. Espera un minuto antes de reintentar.';
            enteredPin.value = '';
            return;
        }

        const data = (await res.json()) as {
            valid?: boolean;
            message?: string;
        };

        if (res.ok && data.valid) {
            const unlockedTable = props.table;
            enteredPin.value = '';
            pinError.value = '';
            emit('verified', unlockedTable);
        } else {
            pinError.value = data.message || 'Código PIN incorrecto.';
            enteredPin.value = '';
        }
    } catch {
        pinError.value = 'Error al validar el código PIN.';
    } finally {
        isVerifying.value = false;
    }
}
</script>

<template>
    <div
        v-if="show && table"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-xs"
    >
        <div
            class="w-full max-w-sm rounded-2xl border border-slate-800 bg-slate-900 p-6 text-center shadow-2xl"
        >
            <div
                class="mb-3 inline-flex h-12 w-12 items-center justify-center rounded-full bg-amber-500/20 text-2xl text-amber-400"
            >
                🔒
            </div>
            <h2 class="text-base font-bold text-white">
                Autorización Requerida
            </h2>
            <p class="mt-1 text-xs text-slate-400">
                Ingrese su código PIN táctil para ver la cuenta de
                <strong class="text-amber-300">{{ table.identifier }}</strong
                >.
            </p>

            <div class="my-4 flex justify-center space-x-2">
                <div
                    v-for="i in 4"
                    :key="i"
                    class="flex h-10 w-10 items-center justify-center rounded-lg border text-lg font-black"
                    :class="
                        enteredPin.length >= i
                            ? 'border-amber-500 bg-amber-500/20 text-amber-300'
                            : 'border-slate-700 bg-slate-950 text-slate-600'
                    "
                >
                    {{ enteredPin.length >= i ? '●' : '' }}
                </div>
            </div>

            <div
                v-if="pinError"
                class="mb-3 text-xs font-semibold text-rose-400"
            >
                {{ pinError }}
            </div>

            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="num in ['1', '2', '3', '4', '5', '6', '7', '8', '9']"
                    :key="num"
                    type="button"
                    :disabled="isVerifying"
                    @click="appendPinDigit(num)"
                    class="cursor-pointer rounded-xl border border-slate-800 bg-slate-950 py-3 text-lg font-bold text-white transition hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ num }}
                </button>
                <button
                    type="button"
                    :disabled="isVerifying"
                    @click="enteredPin = ''"
                    class="cursor-pointer rounded-xl border border-slate-800 bg-slate-950 py-3 text-xs font-bold text-rose-400 transition hover:bg-slate-800"
                >
                    C
                </button>
                <button
                    type="button"
                    :disabled="isVerifying"
                    @click="appendPinDigit('0')"
                    class="cursor-pointer rounded-xl border border-slate-800 bg-slate-950 py-3 text-lg font-bold text-white transition hover:bg-slate-800"
                >
                    0
                </button>
                <button
                    type="button"
                    :disabled="isVerifying"
                    @click="backspacePin"
                    class="cursor-pointer rounded-xl border border-slate-800 bg-slate-950 py-3 text-xs font-bold text-slate-400 transition hover:bg-slate-800"
                >
                    ⌫
                </button>
            </div>

            <div class="mt-4 flex space-x-2">
                <button
                    type="button"
                    @click="emit('close')"
                    class="flex-1 cursor-pointer rounded-xl bg-slate-800 py-2.5 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    :disabled="isVerifying || !enteredPin"
                    @click="verifyPin"
                    class="flex-1 cursor-pointer rounded-xl bg-amber-500 py-2.5 text-xs font-bold text-slate-950 transition hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ isVerifying ? 'Validando...' : 'Validar PIN' }}
                </button>
            </div>
        </div>
    </div>
</template>
