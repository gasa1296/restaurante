<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    close: [];
}>();

const form = useForm({
    file: null as File | null,
    json_text: '',
    update_existing: true,
});

const onFileChange = (e: Event) => {
    const input = e.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
};

const submit = () => {
    form.post('/admin/catalog/import', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('file', 'json_text');
            emit('close');
        },
    });
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="props.open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            aria-label="Importar Catálogo JSON"
            @click.self="!form.processing && emit('close')"
        >
            <div
                class="w-full max-w-2xl rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-black text-white">
                            Subir Catálogo de Productos y Recetas (JSON)
                        </h3>
                        <p class="mt-1 text-xs text-slate-400">
                            Carga o actualiza materias primas, productos
                            simples, productos compuestos y sus ingredientes a
                            partir de un archivo JSON o pegando el texto
                            directamente.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="cursor-pointer rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white"
                        aria-label="Cerrar modal"
                        @click="emit('close')"
                    >
                        ✕
                    </button>
                </div>

                <form class="mt-5 space-y-4" @submit.prevent="submit">
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            Archivo JSON del Catálogo (máx. 10 MB)
                        </label>
                        <input
                            type="file"
                            accept=".json,application/json,text/plain"
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 file:mr-3 file:rounded-lg file:border-0 file:bg-amber-500/20 file:px-3 file:py-1 file:text-xs file:font-bold file:text-amber-300 hover:file:bg-amber-500/30"
                            @change="onFileChange"
                        />
                        <p
                            v-if="form.errors.file"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.file }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >
                            O pegar contenido JSON directamente
                        </label>
                        <textarea
                            v-model="form.json_text"
                            rows="8"
                            placeholder='{
  "materias_primas": [...],
  "productos_simples": [...],
  "productos_compuestos": [
    {
      "nombre": "Hamburguesa",
      "sku": "PROD-HAMB",
      "precio": 165.0,
      "ingredientes": [
        { "sku": "RM-BEEF", "cantidad": 0.18 }
      ]
    }
  ]
}'
                            class="w-full rounded-xl border border-slate-700 bg-slate-950 p-3 font-mono text-xs text-slate-100 placeholder-slate-600 focus:border-amber-500 focus:outline-none"
                        />
                        <p
                            v-if="form.errors.json_text"
                            class="mt-1 text-xs text-rose-400"
                        >
                            {{ form.errors.json_text }}
                        </p>
                    </div>

                    <label
                        class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-950/60 p-3"
                    >
                        <input
                            v-model="form.update_existing"
                            type="checkbox"
                            class="rounded border-slate-600 bg-slate-950 text-amber-500"
                        />
                        <div>
                            <span
                                class="block text-xs font-semibold text-slate-200"
                            >
                                Actualizar registros existentes si el SKU ya
                                existe
                            </span>
                            <span class="block text-[11px] text-slate-400">
                                Actualiza precios, costos, recetas y atributos
                                si el SKU/Código ya existe.
                            </span>
                        </div>
                    </label>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 pt-4"
                    >
                        <a
                            href="/admin/catalog/template"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800 px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-700"
                        >
                            <span>📥</span>
                            <span>Descargar Plantilla Ejemplo</span>
                        </a>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="form.processing"
                                class="cursor-pointer rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 transition hover:bg-slate-700"
                                @click="emit('close')"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="cursor-pointer rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:bg-amber-400 disabled:opacity-50"
                            >
                                {{
                                    form.processing
                                        ? 'Importando...'
                                        : 'Iniciar Importación'
                                }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
