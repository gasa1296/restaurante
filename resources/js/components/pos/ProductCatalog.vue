<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ActiveOrder, Category, DiningTable, Product } from '@/types/pos';

const props = defineProps<{
    categories: Category[];
    activeTable: DiningTable | null;
    activeOrder: ActiveOrder | null;
    activeOrderItemsCount: number;
    usdRate: number;
    eurRate: number;
    mobileActiveSection: 'tables' | 'catalog' | 'order';
}>();

const emit = defineEmits<{
    switchToTables: [];
    selectProduct: [product: Product];
}>();

const selectedCategoryIndex = ref(0);
const searchQuery = ref('');

const filteredProducts = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    if (selectedCategoryIndex.value === -1 || q.length > 0) {
        const allProducts: Product[] = [];
        const seenIds = new Set<number>();
        const sourceCategories =
            selectedCategoryIndex.value === -1
                ? props.categories
                : [props.categories[selectedCategoryIndex.value]].filter(
                      (c): c is Category => Boolean(c),
                  );

        for (const cat of sourceCategories) {
            for (const prod of cat.products) {
                if (!seenIds.has(prod.id)) {
                    seenIds.add(prod.id);
                    allProducts.push(prod);
                }
            }
        }

        if (!q) return allProducts;
        return allProducts.filter(
            (p) =>
                p.name.toLowerCase().includes(q) ||
                p.sku.toLowerCase().includes(q),
        );
    }

    return props.categories[selectedCategoryIndex.value]?.products || [];
});
</script>

<template>
    <section
        class="flex flex-1 flex-col overflow-hidden bg-slate-950/40"
        :class="mobileActiveSection === 'tables' ? 'hidden lg:flex' : 'flex'"
    >
        <div
            class="flex items-center justify-between border-b border-slate-800 bg-slate-900/90 px-3.5 py-2 text-xs lg:hidden"
        >
            <div class="flex items-center gap-2">
                <span
                    class="rounded-lg border border-amber-500/40 bg-amber-500/20 px-2 py-0.5 font-black text-amber-300"
                >
                    {{ activeTable?.identifier || 'Sin Mesa' }}
                </span>
                <span
                    v-if="activeOrder"
                    class="truncate font-medium text-slate-300"
                >
                    {{ activeOrderItemsCount }} ítem(s) •
                    <strong class="text-white"
                        >Bs. {{ activeOrder.total.toFixed(2) }}</strong
                    >
                </span>
                <span v-else class="font-semibold text-rose-400">
                    Abre una mesa para cargar productos
                </span>
            </div>
            <button
                type="button"
                @click="emit('switchToTables')"
                class="shrink-0 cursor-pointer text-[11px] font-bold text-amber-400 underline"
            >
                Cambiar mesa
            </button>
        </div>

        <div
            class="flex flex-col justify-between gap-2 border-b border-slate-800 bg-slate-950/80 px-3 py-2.5 sm:flex-row sm:items-center sm:px-5"
        >
            <div
                class="no-scrollbar flex items-center gap-1.5 overflow-x-auto py-0.5"
            >
                <button
                    type="button"
                    @click="selectedCategoryIndex = -1"
                    class="shrink-0 cursor-pointer rounded-xl px-3.5 py-2 text-xs font-bold transition active:scale-95"
                    :class="
                        selectedCategoryIndex === -1
                            ? 'bg-amber-500 text-slate-950 shadow'
                            : 'bg-slate-800/90 text-slate-400 hover:text-white'
                    "
                >
                    ✨ Todos
                </button>
                <button
                    v-for="(cat, idx) in categories"
                    :key="cat.id"
                    type="button"
                    @click="selectedCategoryIndex = idx"
                    class="shrink-0 cursor-pointer rounded-xl px-3.5 py-2 text-xs font-bold transition active:scale-95"
                    :class="
                        selectedCategoryIndex === idx
                            ? 'bg-slate-100 text-slate-950 shadow'
                            : 'bg-slate-800/90 text-slate-400 hover:text-white'
                    "
                >
                    {{ cat.name }}
                </button>
            </div>
            <div class="relative w-full shrink-0 sm:w-64">
                <input
                    v-model="searchQuery"
                    type="text"
                    placeholder="🔍 Buscar platillo o código SKU..."
                    class="w-full rounded-xl border border-slate-700/80 bg-slate-900 py-2 pr-8 pl-3 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
                />
                <button
                    v-if="searchQuery"
                    type="button"
                    @click="searchQuery = ''"
                    class="absolute top-1/2 right-2.5 -translate-y-1/2 cursor-pointer text-xs text-slate-400 hover:text-white"
                >
                    ✕
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-3 pb-24 sm:p-4 lg:pb-4">
            <div
                v-if="filteredProducts.length === 0"
                class="flex h-48 flex-col items-center justify-center text-center text-slate-500"
            >
                <span class="mb-2 text-3xl">🍽️</span>
                <p class="text-xs font-semibold">
                    No se encontraron platillos con ese criterio.
                </p>
            </div>

            <div
                v-else
                class="grid grid-cols-1 gap-2.5 min-[400px]:grid-cols-2 sm:grid-cols-2 sm:gap-3 md:grid-cols-3 xl:grid-cols-4"
            >
                <div
                    v-for="product in filteredProducts"
                    :key="product.id"
                    @click="emit('selectProduct', product)"
                    class="group relative flex cursor-pointer flex-col justify-between rounded-2xl border p-3.5 transition duration-150 active:scale-98 sm:p-4"
                    :class="{
                        'border-slate-800 bg-slate-900/90 hover:border-amber-500/80 hover:bg-slate-900 hover:shadow-lg':
                            product.is_available_now,
                        'cursor-not-allowed border-slate-800/50 bg-slate-950/60 opacity-60':
                            !product.is_available_now,
                    }"
                >
                    <div
                        v-if="product.is_on_promo"
                        class="absolute -top-2 -right-1.5 rounded-full bg-rose-600 px-2 py-0.5 text-[9px] font-black text-white shadow-md"
                    >
                        🔥 PROMO
                    </div>

                    <div
                        v-if="!product.is_available_now"
                        class="absolute inset-0 z-10 flex flex-col items-center justify-center rounded-2xl bg-slate-950/85 p-2 text-center backdrop-blur-xs"
                    >
                        <span class="mb-1 text-xl">⏳</span>
                        <span class="text-xs font-bold text-amber-300"
                            >Fuera de Horario</span
                        >
                        <span class="mt-0.5 text-[10px] text-slate-400"
                            >Disponible: {{ product.available_from }} a
                            {{ product.available_to }}</span
                        >
                    </div>

                    <div>
                        <div class="flex items-start justify-between gap-1">
                            <span
                                class="font-mono text-[10px] font-bold tracking-wider text-slate-400 uppercase"
                                >{{ product.sku }}</span
                            >
                            <span
                                class="shrink-0 rounded-md px-2 py-0.5 text-[10px] font-bold uppercase"
                                :class="
                                    product.station === 'kitchen'
                                        ? 'border border-orange-800/50 bg-orange-950/90 text-orange-300'
                                        : 'border border-purple-800/50 bg-purple-950/90 text-purple-300'
                                "
                            >
                                {{
                                    product.station === 'kitchen'
                                        ? '🍳 Cocina'
                                        : '🍸 Barra'
                                }}
                            </span>
                        </div>
                        <h3
                            class="mt-1.5 text-sm leading-snug font-extrabold text-slate-100 transition group-hover:text-amber-400"
                        >
                            {{ product.name }}
                        </h3>
                    </div>

                    <div class="mt-3.5 border-t border-slate-800/80 pt-2.5">
                        <div class="flex items-end justify-between gap-1">
                            <div>
                                <span
                                    v-if="product.is_on_promo"
                                    class="block text-[11px] text-slate-500 line-through"
                                >
                                    Bs. {{ product.price.toFixed(2) }}
                                </span>
                                <span
                                    class="block text-base leading-tight font-black text-white"
                                >
                                    Bs.
                                    {{
                                        (
                                            product.price_ves ??
                                            product.effective_price
                                        ).toFixed(2)
                                    }}
                                </span>
                                <div
                                    class="mt-1 flex items-center gap-1.5 text-[10px] font-semibold"
                                >
                                    <span class="font-bold text-emerald-400">
                                        💵 ${{
                                            (
                                                product.price_usd ??
                                                product.effective_price /
                                                    usdRate
                                            ).toFixed(2)
                                        }}
                                    </span>
                                    <span class="text-slate-600">|</span>
                                    <span class="font-bold text-blue-400">
                                        💶 €{{
                                            (
                                                product.price_eur ??
                                                product.effective_price /
                                                    eurRate
                                            ).toFixed(2)
                                        }}
                                    </span>
                                </div>
                            </div>
                            <div
                                class="flex flex-col items-end gap-1 text-right"
                            >
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        product.available_stock > 5
                                            ? 'border border-emerald-800/50 bg-emerald-950 text-emerald-400'
                                            : 'border border-rose-800/50 bg-rose-950 text-rose-400'
                                    "
                                >
                                    Disp:
                                    {{ Math.floor(product.available_stock) }}
                                    {{ product.unit_of_measure || 'pza' }}
                                </span>
                                <span
                                    class="rounded border border-slate-700/60 bg-slate-800 px-1.5 py-0.5 text-[9px] font-bold text-amber-300"
                                >
                                    IVA {{ product.tax_rate ?? 16 }}%
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
