<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ConfirmModal from '@/components/admin/ConfirmModal.vue';
import ProductRecipesPanel from '@/components/admin/ProductRecipesPanel.vue';
import type {
    ProductFormData,
    RecipeCandidate,
    RecipeItem,
} from '@/types/admin';

const props = defineProps<{
    product: ProductFormData | null;
    categories: Array<{ id: number; name: string }>;
    can_adjust_stock: boolean;
    recipes: RecipeItem[];
    recipe_candidates: RecipeCandidate[];
}>();

const isEditing = props.product !== null;
const showDeleteModal = ref(false);
const deleteProcessing = ref(false);

const form = useForm({
    category_id: props.product?.category_id ?? ('' as string | number),
    name: props.product?.name ?? '',
    sku: props.product?.sku ?? '',
    price: props.product?.price ?? 0,
    currency: props.product?.currency ?? 'VES',
    promotional_price:
        props.product?.promotional_price ?? ('' as string | number),
    promo_starts_at: props.product?.promo_starts_at ?? '',
    promo_ends_at: props.product?.promo_ends_at ?? '',
    cost: props.product?.cost ?? 0,
    tax_rate: props.product?.tax_rate ?? 16.0,
    inventory_type: props.product?.inventory_type ?? 'compound_product',
    station: props.product?.station ?? 'kitchen',
    available_from: props.product?.available_from ?? '',
    available_to: props.product?.available_to ?? '',
    unit_of_measure: props.product?.unit_of_measure ?? 'unidad',
    minimum_stock: props.product?.minimum_stock ?? 0,
    current_stock: props.product?.current_stock ?? 0,
    image: null as File | null,
    remove_image: false,
    is_active: props.product?.is_active ?? true,
    allow_notes: props.product?.allow_notes ?? true,
});

const onImageChange = (e: Event) => {
    const input = e.target as HTMLInputElement;
    form.image = input.files?.[0] ?? null;
    if (form.image) {
        form.remove_image = false;
    }
};

const submit = () => {
    if (isEditing && props.product) {
        form.transform((data) => ({
            ...data,
            _method: 'put',
            category_id: data.category_id === '' ? null : data.category_id,
            promotional_price:
                data.promotional_price === '' ? null : data.promotional_price,
            promo_starts_at: data.promo_starts_at || null,
            promo_ends_at: data.promo_ends_at || null,
            available_from: data.available_from || null,
            available_to: data.available_to || null,
        })).post(`/admin/products/${props.product.id}`, {
            forceFormData: true,
        });
    } else {
        form.transform((data) => ({
            ...data,
            category_id: data.category_id === '' ? null : data.category_id,
            promotional_price:
                data.promotional_price === '' ? null : data.promotional_price,
            promo_starts_at: data.promo_starts_at || null,
            promo_ends_at: data.promo_ends_at || null,
            available_from: data.available_from || null,
            available_to: data.available_to || null,
        })).post('/admin/products', {
            forceFormData: true,
        });
    }
};

const confirmDelete = () => {
    if (!props.product) return;
    deleteProcessing.value = true;
    router.delete(`/admin/products/${props.product.id}`, {
        onFinish: () => {
            deleteProcessing.value = false;
            showDeleteModal.value = false;
        },
    });
};
</script>

<template>
    <AdminLayout
        :title="
            isEditing ? `Editar Producto: ${product?.name}` : 'Nuevo Producto'
        "
    >
        <AdminPageHeader
            :title="
                isEditing
                    ? `Editar Producto: ${product?.name}`
                    : 'Nuevo Producto / Platillo'
            "
            back-href="/admin/products"
            back-label="Volver a Productos"
        >
            <template v-if="isEditing" #actions>
                <button
                    type="button"
                    class="cursor-pointer rounded-xl border border-rose-800/60 bg-rose-950/60 px-3.5 py-2 text-xs font-bold text-rose-300 hover:bg-rose-900/70"
                    @click="showDeleteModal = true"
                >
                    Eliminar Producto
                </button>
            </template>
        </AdminPageHeader>

        <form
            class="space-y-6 rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-xl"
            @submit.prevent="submit"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Categoría</label
                    >
                    <select
                        v-model="form.category_id"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="">Sin categoría</option>
                        <option
                            v-for="cat in categories"
                            :key="cat.id"
                            :value="cat.id"
                        >
                            {{ cat.name }}
                        </option>
                    </select>
                    <p
                        v-if="form.errors.category_id"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.category_id }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Nombre del Producto *</label
                    >
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.name"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.name }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Código / SKU *</label
                    >
                    <input
                        v-model="form.sku"
                        type="text"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p
                        v-if="form.errors.sku"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.sku }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Precio de Venta Base (IVA Incluido) *</label
                    >
                    <input
                        v-model.number="form.price"
                        type="number"
                        step="0.01"
                        min="0"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p class="mt-1 text-[10px] text-slate-400">
                        Precio final de venta (con IVA ya incluido) fijado en la
                        moneda seleccionada.
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Moneda de Venta *</label
                    >
                    <select
                        v-model="form.currency"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="VES">Bolívares (VES)</option>
                        <option value="USD">Dólares ($ USD)</option>
                        <option value="EUR">Euros (€ EUR)</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >IVA a Pagar (%) *</label
                    >
                    <input
                        v-model.number="form.tax_rate"
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                    <p class="mt-1 text-[10px] text-slate-400">
                        16% general, 8% reducido, 0% exento.
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Precio Promocional (Rebaja)</label
                    >
                    <input
                        v-model="form.promotional_price"
                        type="number"
                        step="0.01"
                        min="0"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Inicio de Promoción</label
                    >
                    <input
                        v-model="form.promo_starts_at"
                        type="datetime-local"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Fin de Promoción</label
                    >
                    <input
                        v-model="form.promo_ends_at"
                        type="datetime-local"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Costo Unitario (Bs.) *</label
                    >
                    <input
                        v-model.number="form.cost"
                        type="number"
                        step="0.0001"
                        min="0"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Tipo de Inventario *</label
                    >
                    <select
                        v-model="form.inventory_type"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="simple_product">
                            Producto directo (con stock propio)
                        </option>
                        <option value="compound_product">
                            Producto compuesto / Receta / Combo
                        </option>
                    </select>
                    <p
                        v-if="form.errors.inventory_type"
                        class="mt-1 text-xs text-rose-400"
                    >
                        {{ form.errors.inventory_type }}
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Estación de Preparación (KDS) *</label
                    >
                    <select
                        v-model="form.station"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="kitchen">Cocina Caliente</option>
                        <option value="bar">Barra / Bebidas</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Disponible Desde</label
                    >
                    <input
                        v-model="form.available_from"
                        type="time"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Disponible Hasta</label
                    >
                    <input
                        v-model="form.available_to"
                        type="time"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Unidad de Medida *</label
                    >
                    <select
                        v-model="form.unit_of_measure"
                        required
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    >
                        <option value="unidad">Unidad (unidad)</option>
                        <option value="gr">Gramos (gr)</option>
                        <option value="ml">Mililitros (ml)</option>
                        <option value="kg">Kilogramos (kg)</option>
                        <option value="l">Litros (l)</option>
                        <option value="pza">Pieza (pza)</option>
                        <option value="porción">Porción</option>
                    </select>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Stock Mínimo (Alerta)</label
                    >
                    <input
                        v-model.number="form.minimum_stock"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Stock Actual</label
                    >
                    <input
                        v-model.number="form.current_stock"
                        type="number"
                        step="0.0001"
                        min="0"
                        :disabled="!can_adjust_stock"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-amber-500 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    />
                    <p class="mt-1 text-[10px] text-slate-400">
                        Solo usuarios con permiso de ajuste de inventario pueden
                        actualizar la existencia.
                    </p>
                </div>

                <div>
                    <label
                        class="mb-1.5 block text-xs font-semibold text-slate-300"
                        >Foto del Platillo</label
                    >
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 file:mr-3 file:rounded-lg file:border-0 file:bg-amber-500/20 file:px-3 file:py-1 file:text-xs file:font-bold file:text-amber-300"
                        @change="onImageChange"
                    />
                    <div
                        v-if="product?.image_display_url && !form.remove_image"
                        class="mt-2 flex items-center gap-3"
                    >
                        <img
                            :src="product.image_display_url"
                            :alt="product.name"
                            class="h-12 w-12 rounded-lg object-cover ring-1 ring-slate-700"
                        />
                        <button
                            type="button"
                            class="cursor-pointer text-xs font-semibold text-rose-400 hover:underline"
                            @click="form.remove_image = true"
                        >
                            Quitar imagen actual
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-950/60 p-3"
                >
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="rounded border-slate-600 bg-slate-950 text-amber-500"
                    />
                    <span class="text-xs font-semibold text-slate-200"
                        >Producto Activo en Menú</span
                    >
                </label>

                <label
                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-slate-800 bg-slate-950/60 p-3"
                >
                    <input
                        v-model="form.allow_notes"
                        type="checkbox"
                        class="rounded border-slate-600 bg-slate-950 text-amber-500"
                    />
                    <span class="text-xs font-semibold text-slate-200"
                        >Permite Modificadores / Notas de Cocina</span
                    >
                </label>
            </div>

            <div
                class="flex items-center justify-end gap-2.5 border-t border-slate-800 pt-4"
            >
                <Link
                    href="/admin/products"
                    class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700"
                >
                    Cancelar
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="cursor-pointer rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 shadow-lg shadow-amber-500/20 hover:bg-amber-400 disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar Producto' }}
                </button>
            </div>
        </form>

        <!-- Recipes Relation Manager for Compound Products -->
        <ProductRecipesPanel
            v-if="isEditing && product && product.is_compound"
            :product-id="product.id"
            :recipes="recipes"
            :candidates="recipe_candidates"
        />

        <ConfirmModal
            :open="showDeleteModal"
            title="Eliminar producto"
            :message="`¿Estás seguro de eliminar '${product?.name ?? ''}'?`"
            confirm-label="Eliminar"
            :processing="deleteProcessing"
            @close="showDeleteModal = false"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
