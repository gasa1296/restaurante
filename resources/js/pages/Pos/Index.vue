<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage, usePoll } from '@inertiajs/vue3';
import CashShiftModal from '@/components/pos/CashShiftModal.vue';
import FloorMap from '@/components/pos/FloorMap.vue';
import ItemModifierModal from '@/components/pos/ItemModifierModal.vue';
import OpenTableModal from '@/components/pos/OpenTableModal.vue';
import OrderTicket from '@/components/pos/OrderTicket.vue';
import PaymentModal from '@/components/pos/PaymentModal.vue';
import PinModal from '@/components/pos/PinModal.vue';
import PosHeader from '@/components/pos/PosHeader.vue';
import PrebillReviewModal from '@/components/pos/PrebillReviewModal.vue';
import PrintPreviewModal from '@/components/pos/PrintPreviewModal.vue';
import ProductCatalog from '@/components/pos/ProductCatalog.vue';
import ToastContainer from '@/components/pos/ToastContainer.vue';
import { useAudioChime } from '@/composables/useAudioChime';
import { useToast } from '@/composables/useToast';
import type {
    Area,
    Category,
    Customer,
    DiningTable,
    FiscalIssuerConfig,
    PaymentBanksConfig,
    PaymentMethodMeta,
    PosAuthUser,
    PrintDocument,
    Product,
    ScreenPrebillSummary,
    TableItem,
} from '@/types/pos';

const props = defineProps<{
    areas: Area[];
    categories: Category[];
    customers: Customer[];
    has_open_shift: boolean;
    exchange_rates?: Record<string, number>;
    base_currency?: string;
    fiscal_issuer?: FiscalIssuerConfig;
    payment_methods?: PaymentMethodMeta[];
    payment_banks?: PaymentBanksConfig;
    print_settings?: {
        invoice_print_method: string;
        report_print_method: string;
    };
    print_document?: PrintDocument | null;
    auth_user: PosAuthUser;
}>();

const page = usePage<{
    flash?: { success?: string | null; error?: string | null };
    errors?: Record<string, string>;
}>();
const toast = useToast();
const { playChime } = useAudioChime();

// Partial reload polling: only refresh live floor map & cash shift status
usePoll(4000, { only: ['areas', 'has_open_shift'] });

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) toast.success(msg);
    },
);

watch(
    () => page.props.flash?.error,
    (msg) => {
        if (msg) toast.error(msg);
    },
);

watch(
    () => page.props.errors,
    (errors) => {
        if (!errors) return;
        const firstError = Object.values(errors)[0];
        if (firstError) toast.error(firstError);
    },
    { deep: true },
);

const usdRate = computed(() => props.exchange_rates?.USD || 45.5);
const eurRate = computed(() => props.exchange_rates?.EUR || 49.5);

const selectedAreaIndex = ref(0);
const selectedTable = ref<DiningTable | null>(
    props.areas[0]?.tables[0] || null,
);
const mobileActiveSection = ref<'tables' | 'catalog' | 'order'>('tables');
const isFloorMapExpanded = ref(true);

const showOpenTableModal = ref(false);
const showPaymentModal = ref(false);
const showItemModifierModal = ref(false);
const showPinModal = ref(false);
const showCashModal = ref(false);
const showPrebillReviewModal = ref(false);
const showPrintModal = ref(false);

const selectedProductToAdd = ref<Product | null>(null);
const pendingTableToUnlock = ref<DiningTable | null>(null);
const unlockedTableIds = ref<number[]>([]);
const activePrebillSummary = ref<ScreenPrebillSummary | null>(null);
const activePrintDocument = ref<PrintDocument | null>(null);
const lastPrintedDocKey = ref<string | null>(null);

function triggerDocumentPrint(doc: PrintDocument) {
    activePrintDocument.value = doc;
    showPrintModal.value = true;

    if (doc.method === 'pdf' && typeof window !== 'undefined') {
        try {
            window.open(doc.url, '_blank', 'noopener,noreferrer');
        } catch {
            // Fallback to embedded PDF viewer modal if popup is blocked
        }
    }
}

watch(
    () => props.print_document,
    (newDoc) => {
        if (!newDoc || !newDoc.url) return;
        const key = `${newDoc.type}-${newDoc.id}-${newDoc.code}`;
        if (lastPrintedDocKey.value === key) return;
        lastPrintedDocKey.value = key;
        triggerDocumentPrint(newDoc);
    },
    { immediate: true },
);

const totalReadyItems = computed(() => {
    let count = 0;
    for (const area of props.areas) {
        for (const table of area.tables) {
            if (table.has_ready_items) {
                count += table.ready_items_count || 1;
            }
        }
    }
    return count;
});

const lastReadyCount = ref(0);
watch(
    totalReadyItems,
    (newCount) => {
        if (newCount > lastReadyCount.value) {
            playChime('pos');
        }
        lastReadyCount.value = newCount;
    },
    { immediate: true },
);

const activeTable = computed(() => {
    if (!selectedTable.value) return null;
    for (const area of props.areas) {
        const found = area.tables.find((t) => t.id === selectedTable.value?.id);
        if (found) return found;
    }
    return selectedTable.value;
});

const activeOrder = computed(() => activeTable.value?.active_order || null);

const activeOrderTotalUsd = computed(() => {
    if (!activeOrder.value) return 0;
    return Math.round((activeOrder.value.total / usdRate.value) * 100) / 100;
});

const activeOrderItemsCount = computed(() => {
    if (!activeOrder.value) return 0;
    return activeOrder.value.items.reduce(
        (sum, item) => sum + item.quantity,
        0,
    );
});

const occupiedTablesCount = computed(() => {
    let count = 0;
    for (const area of props.areas) {
        for (const table of area.tables) {
            if (table.status !== 'available') count++;
        }
    }
    return count;
});

function selectTable(
    table: DiningTable,
    targetMobileSection: 'catalog' | 'order' = 'catalog',
) {
    if (table.status === 'available') {
        selectedTable.value = table;
        showOpenTableModal.value = true;
        return;
    }

    if (
        props.auth_user.role === 'waiter' &&
        !unlockedTableIds.value.includes(table.id)
    ) {
        pendingTableToUnlock.value = table;
        showPinModal.value = true;
        return;
    }

    selectedTable.value = table;
    mobileActiveSection.value = table.has_ready_items
        ? 'order'
        : targetMobileSection;
}

function handlePinVerified(table: DiningTable) {
    unlockedTableIds.value.push(table.id);
    selectedTable.value = table;
    mobileActiveSection.value = table.has_ready_items ? 'order' : 'catalog';
    pendingTableToUnlock.value = null;
    showPinModal.value = false;
}

function submitOpenTable(payload: {
    table_id: number;
    diners_count: number;
    customer_id: number | null;
    new_customer_name: string | null;
    new_customer_identification: string | null;
    new_customer_phone: string | null;
}) {
    router.post('/pos/orders', payload, {
        preserveScroll: true,
        onSuccess: () => {
            showOpenTableModal.value = false;
            mobileActiveSection.value = 'catalog';
        },
    });
}

function promptAddProduct(product: Product) {
    if (!product.is_available_now) {
        toast.warning(
            `El producto "${product.name}" no está disponible en este momento. Horario permitido: ${product.available_from} a ${product.available_to}.`,
        );
        return;
    }
    if (!activeOrder.value) {
        toast.warning(
            'Primero selecciona o abre una mesa ocupada para agregar productos.',
        );
        return;
    }
    selectedProductToAdd.value = product;
    showItemModifierModal.value = true;
}

function confirmAddProduct(payload: {
    productId: number;
    quantity: number;
    notes: string;
}) {
    if (!activeOrder.value) return;
    router.post(
        `/pos/orders/${activeOrder.value.id}/items`,
        {
            product_id: payload.productId,
            quantity: payload.quantity,
            modifiers: payload.notes ? { notes: payload.notes } : null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showItemModifierModal.value = false;
            },
        },
    );
}

function removeItem(item: TableItem) {
    if (!activeOrder.value) return;
    router.delete(`/pos/orders/${activeOrder.value.id}/items/${item.id}`, {
        preserveScroll: true,
    });
}

function dispatchToKitchen() {
    if (!activeOrder.value) return;
    router.post(
        `/pos/orders/${activeOrder.value.id}/dispatch`,
        {},
        { preserveScroll: true },
    );
}

async function openPrebillReview() {
    if (!activeOrder.value) return;

    try {
        const response = await fetch(
            `/pos/orders/${activeOrder.value.id}/prebill-review`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        const data = (await response.json()) as {
            summary?: ScreenPrebillSummary;
            message?: string;
        };

        if (!response.ok || !data.summary) {
            toast.error(
                data.message ||
                    'No se pudo cargar la revisión de consumo en pantalla.',
            );
            return;
        }

        activePrebillSummary.value = data.summary;
        showPrebillReviewModal.value = true;
    } catch {
        toast.error('Error de conexión al consultar la revisión de consumo.');
    }
}

function proceedFromReviewToPayment() {
    showPrebillReviewModal.value = false;
    showPaymentModal.value = true;
}

function deliverItem(item: TableItem) {
    if (!activeOrder.value) return;
    router.post(
        `/pos/orders/${activeOrder.value.id}/items/${item.id}/deliver`,
        {},
        { preserveScroll: true },
    );
}

function deliverAllReadyItems() {
    if (!activeOrder.value) return;
    router.post(
        `/pos/orders/${activeOrder.value.id}/deliver-ready`,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <div
        class="flex h-dvh w-full flex-col overflow-hidden bg-slate-950 font-sans text-slate-100 select-none"
    >
        <ToastContainer />

        <PosHeader
            :usd-rate="usdRate"
            :eur-rate="eurRate"
            :total-ready-items="totalReadyItems"
            :has-open-shift="has_open_shift"
            :auth-user="auth_user"
            @open-order-tab="mobileActiveSection = 'order'"
            @open-cash-modal="showCashModal = true"
        />

        <div class="relative flex flex-1 overflow-hidden">
            <div
                class="flex flex-1 flex-col overflow-hidden lg:border-r lg:border-slate-800"
                :class="
                    mobileActiveSection === 'order' ? 'hidden lg:flex' : 'flex'
                "
            >
                <FloorMap
                    :areas="areas"
                    :selected-area-index="selectedAreaIndex"
                    :active-table="activeTable"
                    :selected-table-id="selectedTable?.id ?? null"
                    :usd-rate="usdRate"
                    :mobile-active-section="mobileActiveSection"
                    :is-floor-map-expanded="isFloorMapExpanded"
                    @update:selected-area-index="selectedAreaIndex = $event"
                    @update:is-floor-map-expanded="isFloorMapExpanded = $event"
                    @select-table="selectTable"
                />

                <ProductCatalog
                    :categories="categories"
                    :active-table="activeTable"
                    :active-order="activeOrder"
                    :active-order-items-count="activeOrderItemsCount"
                    :usd-rate="usdRate"
                    :eur-rate="eurRate"
                    :mobile-active-section="mobileActiveSection"
                    @switch-to-tables="mobileActiveSection = 'tables'"
                    @select-product="promptAddProduct"
                />
            </div>

            <OrderTicket
                :active-table="activeTable"
                :active-order="activeOrder"
                :usd-rate="usdRate"
                :eur-rate="eurRate"
                :auth-user="auth_user"
                :mobile-active-section="mobileActiveSection"
                @switch-to-tables="mobileActiveSection = 'tables'"
                @deliver-item="deliverItem"
                @deliver-all-ready="deliverAllReadyItems"
                @remove-item="removeItem"
                @dispatch-to-kitchen="dispatchToKitchen"
                @review-account="openPrebillReview"
                @open-payment="showPaymentModal = true"
            />

            <div
                v-if="activeOrder && mobileActiveSection === 'catalog'"
                class="fixed inset-x-3 bottom-16 z-30 flex items-center justify-between rounded-2xl bg-gradient-to-r from-amber-500 to-amber-600 px-4 py-2.5 text-slate-950 shadow-2xl lg:hidden"
            >
                <div>
                    <span class="block text-xs font-black uppercase">
                        {{ activeTable?.identifier }} •
                        {{ activeOrderItemsCount }} ítem(s)
                    </span>
                    <span class="text-sm font-black">
                        Total: Bs. {{ activeOrder.total.toFixed(2) }} (${{
                            activeOrderTotalUsd.toFixed(2)
                        }})
                    </span>
                </div>
                <button
                    type="button"
                    @click="mobileActiveSection = 'order'"
                    class="cursor-pointer rounded-xl bg-slate-950 px-3.5 py-2 text-xs font-black text-amber-400 shadow active:scale-95"
                >
                    Ver Comanda →
                </button>
            </div>

            <nav
                class="fixed inset-x-0 bottom-0 z-40 grid h-15 grid-cols-3 border-t border-slate-800 bg-slate-950/95 backdrop-blur-md lg:hidden"
            >
                <button
                    type="button"
                    @click="mobileActiveSection = 'tables'"
                    class="relative flex cursor-pointer flex-col items-center justify-center gap-0.5 text-xs font-bold transition"
                    :class="
                        mobileActiveSection === 'tables'
                            ? 'bg-amber-500/10 text-amber-400'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    <span class="text-base">🪑</span>
                    <span>Mesas ({{ occupiedTablesCount }})</span>
                    <span
                        v-if="totalReadyItems > 0"
                        class="absolute top-1.5 right-6 h-2.5 w-2.5 animate-ping rounded-full bg-emerald-400"
                    ></span>
                </button>

                <button
                    type="button"
                    @click="mobileActiveSection = 'catalog'"
                    class="flex cursor-pointer flex-col items-center justify-center gap-0.5 text-xs font-bold transition"
                    :class="
                        mobileActiveSection === 'catalog'
                            ? 'bg-amber-500/10 text-amber-400'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    <span class="text-base">🍔</span>
                    <span>Menú / Carta</span>
                </button>

                <button
                    type="button"
                    @click="mobileActiveSection = 'order'"
                    class="relative flex cursor-pointer flex-col items-center justify-center gap-0.5 text-xs font-bold transition"
                    :class="
                        mobileActiveSection === 'order'
                            ? 'bg-amber-500/10 text-amber-400'
                            : 'text-slate-400 hover:text-white'
                    "
                >
                    <span class="text-base">🧾</span>
                    <span>Comanda</span>
                    <span
                        v-if="activeOrderItemsCount > 0"
                        class="py-0.2 absolute top-1 right-5 rounded-full bg-amber-500 px-1.5 text-[10px] font-black text-slate-950"
                    >
                        {{ activeOrderItemsCount }}
                    </span>
                </button>
            </nav>
        </div>

        <PinModal
            :show="showPinModal"
            :table="pendingTableToUnlock"
            @close="
                showPinModal = false;
                pendingTableToUnlock = null;
            "
            @verified="handlePinVerified"
        />

        <OpenTableModal
            :show="showOpenTableModal"
            :table="selectedTable"
            :customers="customers"
            @close="showOpenTableModal = false"
            @submit="submitOpenTable"
        />

        <ItemModifierModal
            :show="showItemModifierModal"
            :product="selectedProductToAdd"
            @close="showItemModifierModal = false"
            @confirm="confirmAddProduct"
        />

        <CashShiftModal
            :show="showCashModal"
            :has-open-shift="has_open_shift"
            @close="showCashModal = false"
        />

        <PaymentModal
            :show="showPaymentModal"
            :table="activeTable"
            :order="activeOrder"
            :usd-rate="usdRate"
            :eur-rate="eurRate"
            :payment-methods="payment_methods"
            :payment-banks="payment_banks"
            :fiscal-issuer="fiscal_issuer"
            @close="showPaymentModal = false"
        />

        <PrebillReviewModal
            :show="showPrebillReviewModal"
            :summary="activePrebillSummary"
            :can-charge="Boolean(auth_user.can_charge)"
            @close="showPrebillReviewModal = false"
            @proceed-to-payment="proceedFromReviewToPayment"
        />

        <PrintPreviewModal
            :show="showPrintModal"
            :document="activePrintDocument"
            @close="showPrintModal = false"
        />
    </div>
</template>
