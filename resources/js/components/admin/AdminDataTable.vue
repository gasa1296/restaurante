<script setup lang="ts" generic="T extends { id: number }">
import { computed, ref, watch } from 'vue';
import type { AdminColumnDef, PaginatedData } from '@/types/admin';

const props = withDefaults(
    defineProps<{
        columns: AdminColumnDef[];
        paginator: PaginatedData<T>;
        search?: string;
        sort?: string;
        direction?: 'asc' | 'desc';
        perPage?: number;
        perPageOptions?: number[];
        selectable?: boolean;
        selectedIds?: number[];
        searchPlaceholder?: string;
        emptyMessage?: string;
        showActionsColumn?: boolean;
    }>(),
    {
        search: '',
        sort: '',
        direction: 'asc',
        perPage: 15,
        perPageOptions: () => [10, 15, 25, 50],
        selectable: false,
        selectedIds: () => [],
        searchPlaceholder: 'Buscar...',
        emptyMessage: 'No se encontraron registros.',
        showActionsColumn: true,
    },
);

const emit = defineEmits<{
    'update:search': [value: string];
    'update:sort': [payload: { sort: string; direction: 'asc' | 'desc' }];
    'update:perPage': [value: number];
    'update:page': [url: string];
    'update:selectedIds': [ids: number[]];
    bulkDelete: [ids: number[]];
}>();

const localSearch = ref(props.search);
let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.search,
    (val) => {
        if (val !== localSearch.value) {
            localSearch.value = val;
        }
    },
);

const onSearchInput = (e: Event) => {
    const val = (e.target as HTMLInputElement).value;
    localSearch.value = val;
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        emit('update:search', val);
    }, 300);
};

const showColumnMenu = ref(false);
const hiddenColumns = ref<Record<string, boolean>>(
    props.columns.reduce(
        (acc, col) => {
            if (col.defaultHidden) acc[col.key] = true;
            return acc;
        },
        {} as Record<string, boolean>,
    ),
);

const visibleColumns = computed(() =>
    props.columns.filter((col) => !hiddenColumns.value[col.key]),
);

const toggleColumn = (key: string) => {
    hiddenColumns.value[key] = !hiddenColumns.value[key];
};

const toggleSort = (col: AdminColumnDef) => {
    if (!col.sortable) return;
    const nextDirection: 'asc' | 'desc' =
        props.sort === col.key && props.direction === 'asc' ? 'desc' : 'asc';
    emit('update:sort', { sort: col.key, direction: nextDirection });
};

const allSelectedOnPage = computed(() => {
    if (props.paginator.data.length === 0) return false;
    return props.paginator.data.every((row) =>
        props.selectedIds.includes(row.id),
    );
});

const toggleSelectAll = () => {
    if (allSelectedOnPage.value) {
        const pageIds = new Set(props.paginator.data.map((r) => r.id));
        emit(
            'update:selectedIds',
            props.selectedIds.filter((id) => !pageIds.has(id)),
        );
    } else {
        const merged = new Set([
            ...props.selectedIds,
            ...props.paginator.data.map((r) => r.id),
        ]);
        emit('update:selectedIds', Array.from(merged));
    }
};

const toggleRowSelection = (id: number) => {
    if (props.selectedIds.includes(id)) {
        emit(
            'update:selectedIds',
            props.selectedIds.filter((item) => item !== id),
        );
    } else {
        emit('update:selectedIds', [...props.selectedIds, id]);
    }
};

const getCellValue = (row: T, key: string): unknown => {
    return (row as Record<string, unknown>)[key];
};
</script>

<template>
    <div class="rounded-2xl border border-slate-800 bg-slate-900/90 shadow-xl">
        <!-- Toolbar -->
        <div
            class="flex flex-col gap-3 border-b border-slate-800 p-4 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex flex-1 flex-wrap items-center gap-2.5">
                <div class="relative min-w-[220px] flex-1 sm:max-w-xs">
                    <span
                        class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-xs text-slate-500"
                        >🔍</span
                    >
                    <input
                        :value="localSearch"
                        type="search"
                        :placeholder="searchPlaceholder"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 py-2 pr-3 pl-8 text-xs text-slate-100 placeholder-slate-500 transition focus:border-amber-500 focus:outline-none"
                        @input="onSearchInput"
                    />
                </div>

                <slot name="filters" />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="selectable && selectedIds.length > 0"
                    type="button"
                    class="cursor-pointer rounded-xl border border-rose-500/40 bg-rose-500/15 px-3 py-2 text-xs font-bold text-rose-300 transition hover:bg-rose-500/25"
                    @click="emit('bulkDelete', selectedIds)"
                >
                    🗑️ Eliminar seleccionados ({{ selectedIds.length }})
                </button>

                <!-- Column Visibility Toggle -->
                <div class="relative">
                    <button
                        type="button"
                        class="cursor-pointer rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs font-semibold text-slate-300 transition hover:border-slate-600 hover:text-white"
                        @click="showColumnMenu = !showColumnMenu"
                    >
                        ⚙️ Columnas
                    </button>
                    <div
                        v-if="showColumnMenu"
                        class="absolute right-0 z-20 mt-2 w-56 rounded-xl border border-slate-700 bg-slate-900 p-2 shadow-2xl"
                    >
                        <p
                            class="mb-1.5 px-2 text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                        >
                            Columnas visibles
                        </p>
                        <label
                            v-for="col in columns"
                            :key="col.key"
                            class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-xs text-slate-200 hover:bg-slate-800"
                        >
                            <input
                                type="checkbox"
                                :checked="!hiddenColumns[col.key]"
                                class="rounded border-slate-600 bg-slate-950 text-amber-500"
                                @change="toggleColumn(col.key)"
                            />
                            <span>{{ col.label }}</span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-800 text-left">
                <thead
                    class="bg-slate-950/70 text-[11px] font-bold tracking-wider text-slate-400 uppercase"
                >
                    <tr>
                        <th v-if="selectable" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelectedOnPage"
                                aria-label="Seleccionar todos"
                                class="rounded border-slate-600 bg-slate-950 text-amber-500"
                                @change="toggleSelectAll"
                            />
                        </th>
                        <th
                            v-for="col in visibleColumns"
                            :key="col.key"
                            class="px-4 py-3 whitespace-nowrap"
                            :class="{
                                'text-right': col.align === 'right',
                                'text-center': col.align === 'center',
                                'cursor-pointer select-none hover:text-amber-300':
                                    col.sortable,
                            }"
                            @click="toggleSort(col)"
                        >
                            <span class="inline-flex items-center gap-1">
                                <span>{{ col.label }}</span>
                                <span
                                    v-if="col.sortable && sort === col.key"
                                    class="text-amber-400"
                                >
                                    {{ direction === 'asc' ? '↑' : '↓' }}
                                </span>
                            </span>
                        </th>
                        <th
                            v-if="showActionsColumn"
                            class="px-4 py-3 text-right whitespace-nowrap"
                        >
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70 text-xs">
                    <tr v-if="paginator.data.length === 0">
                        <td
                            :colspan="
                                visibleColumns.length +
                                (selectable ? 1 : 0) +
                                (showActionsColumn ? 1 : 0)
                            "
                            class="px-4 py-10 text-center text-sm text-slate-400"
                        >
                            {{ emptyMessage }}
                        </td>
                    </tr>
                    <tr
                        v-for="row in paginator.data"
                        :key="row.id"
                        class="transition hover:bg-slate-800/40"
                    >
                        <td v-if="selectable" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(row.id)"
                                aria-label="Seleccionar fila"
                                class="rounded border-slate-600 bg-slate-950 text-amber-500"
                                @change="toggleRowSelection(row.id)"
                            />
                        </td>
                        <td
                            v-for="col in visibleColumns"
                            :key="col.key"
                            class="px-4 py-3 text-slate-200"
                            :class="{
                                'text-right': col.align === 'right',
                                'text-center': col.align === 'center',
                            }"
                        >
                            <slot :name="`cell-${col.key}`" :row="row">
                                {{ getCellValue(row, col.key) ?? '-' }}
                            </slot>
                        </td>
                        <td
                            v-if="showActionsColumn"
                            class="px-4 py-3 text-right whitespace-nowrap"
                        >
                            <div class="inline-flex items-center gap-1.5">
                                <slot name="actions" :row="row" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        <div
            class="flex flex-col gap-3 border-t border-slate-800 px-4 py-3 text-xs text-slate-400 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <span v-if="paginator.total > 0">
                    Mostrando {{ paginator.from }} - {{ paginator.to }} de
                    <strong class="text-slate-200">{{
                        paginator.total
                    }}</strong>
                </span>
                <span v-else>0 registros</span>

                <select
                    :value="perPage"
                    aria-label="Registros por página"
                    class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-xs text-slate-200 focus:border-amber-500 focus:outline-none"
                    @change="
                        emit(
                            'update:perPage',
                            Number(($event.target as HTMLSelectElement).value),
                        )
                    "
                >
                    <option
                        v-for="opt in perPageOptions"
                        :key="opt"
                        :value="opt"
                    >
                        {{ opt }} / pág.
                    </option>
                </select>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <button
                    v-for="(link, idx) in paginator.links"
                    :key="idx"
                    type="button"
                    :disabled="!link.url || link.active"
                    class="cursor-pointer rounded-lg border px-2.5 py-1 text-xs font-semibold transition disabled:cursor-default"
                    :class="
                        link.active
                            ? 'border-amber-500 bg-amber-500 text-slate-950'
                            : link.url
                              ? 'border-slate-700 bg-slate-950 text-slate-300 hover:border-amber-500/50 hover:text-amber-300'
                              : 'border-slate-800 bg-slate-900/50 text-slate-600'
                    "
                    @click="link.url && emit('update:page', link.url)"
                >
                    <span v-html="link.label" />
                </button>
            </div>
        </div>
    </div>
</template>
