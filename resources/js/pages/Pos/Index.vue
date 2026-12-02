<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { router, usePoll } from '@inertiajs/vue3'

interface TableItem {
  id: number
  product_id: number
  product_name: string
  quantity: number
  unit_price: number
  tax_rate?: number
  tax?: number
  subtotal: number
  station: string
  kds_status: string
  modifiers: Record<string, any> | null
}

interface PrebillInfo {
  id: number
  code: string
  total: number
  items_count: number
  created_at: string
  print_url?: string
}

interface PrintDocument {
  type: string
  id: number
  code: string
  method: string
  url: string
}

interface ActiveOrder {
  id: number
  code: string
  status: string
  diners_count: number
  subtotal: number
  tax: number
  total: number
  waiter_name: string
  customer_id?: number | null
  customer_name: string | null
  customer_identification?: string | null
  customer_address?: string | null
  customer_phone?: string | null
  opened_at: string
  has_prebill?: boolean
  latest_prebill?: { id: number; code: string; total: number; print_url?: string } | null
  prebills?: PrebillInfo[]
  items: TableItem[]
}

interface DiningTable {
  id: number
  identifier: string
  capacity: number
  status: string
  position_x: number
  position_y: number
  has_ready_items?: boolean
  ready_items_count?: number
  active_order: ActiveOrder | null
}

interface Area {
  id: number
  name: string
  tables: DiningTable[]
}

interface Product {
  id: number
  name: string
  sku: string
  price: number
  currency?: string
  tax_rate?: number
  unit_of_measure?: string
  price_ves?: number
  price_usd?: number
  price_eur?: number
  promotional_price: number | null
  effective_price: number
  is_on_promo: boolean
  available_from: string | null
  available_to: string | null
  is_available_now: boolean
  station: string
  inventory_type: string
  available_stock: number
  allow_notes: boolean
}

interface Category {
  id: number
  name: string
  station: string
  color: string | null
  products: Product[]
}

interface Customer {
  id: number
  name: string
  identification_number: string | null
  phone: string | null
  address?: string | null
}

const props = defineProps<{
  areas: Area[]
  categories: Category[]
  customers: Customer[]
  has_open_shift: boolean
  exchange_rates?: Record<string, number>
  base_currency?: string
  print_settings?: {
    invoice_print_method: string
    report_print_method: string
  }
  print_document?: PrintDocument | null
  auth_user: {
    id: number
    name: string
    role?: string
    can_prebill?: boolean
    can_charge?: boolean
    can_manage_cash?: boolean
  }
}>()

// Polling every 4 seconds for real-time order readiness & table state sync
usePoll(4000)

// Rates
const usdRate = computed(() => props.exchange_rates?.USD || 45.5)
const eurRate = computed(() => props.exchange_rates?.EUR || 49.5)

// State
const selectedAreaIndex = ref(0)
const selectedCategoryIndex = ref(0)
const searchQuery = ref('')
const selectedTable = ref<DiningTable | null>(props.areas[0]?.tables[0] || null)
const mobileActiveSection = ref<'tables' | 'catalog' | 'order'>('tables')
const isFloorMapExpanded = ref(true)
const showMobileMenu = ref(false)

// Modals
const showOpenTableModal = ref(false)
const showPaymentModal = ref(false)
const showItemModifierModal = ref(false)
const showPinModal = ref(false)
const showCashModal = ref(false)
const showPrintModal = ref(false)
const activePrintDocument = ref<PrintDocument | null>(null)
const lastPrintedDocKey = ref<string | null>(null)

function triggerDocumentPrint(doc: PrintDocument) {
  activePrintDocument.value = doc
  showPrintModal.value = true

  if (doc.method === 'pdf' && typeof window !== 'undefined') {
    try {
      window.open(doc.url, '_blank')
    } catch (e) {
      // Fallback to embedded PDF viewer modal if popup is blocked
    }
  }
}

watch(
  () => props.print_document,
  (newDoc) => {
    if (!newDoc || !newDoc.url) return
    const key = `${newDoc.type}-${newDoc.id}-${newDoc.code}`
    if (lastPrintedDocKey.value === key) return
    lastPrintedDocKey.value = key
    triggerDocumentPrint(newDoc)
  },
  { immediate: true }
)

const selectedProductToAdd = ref<Product | null>(null)
const itemNotes = ref('')
const itemQuantity = ref(1)

// Open Table Form
const openTableDiners = ref(2)
const openTableCustomerId = ref<number | null>(null)
const customerSearchQuery = ref('')
const isCreatingNewCustomer = ref(false)
const newCustomerName = ref('')
const newCustomerIdentification = ref('')
const newCustomerPhone = ref('')
const isSavingCustomer = ref(false)
const customerSaveError = ref('')

const filteredCustomers = computed(() => {
  if (!customerSearchQuery.value.trim()) {
    return props.customers || []
  }
  const q = customerSearchQuery.value.toLowerCase()
  return (props.customers || []).filter(c => 
    c.name.toLowerCase().includes(q) || 
    (c.identification_number && c.identification_number.toLowerCase().includes(q))
  )
})

const selectedCustomerObject = computed(() => {
  if (!openTableCustomerId.value) return null
  return props.customers.find(c => c.id === openTableCustomerId.value) || null
})

function selectCustomerForTable(c: Customer) {
  openTableCustomerId.value = c.id
  customerSearchQuery.value = ''
}

function clearSelectedCustomer() {
  openTableCustomerId.value = null
}

async function quickCreateCustomer() {
  if (!newCustomerName.value.trim() || !newCustomerIdentification.value.trim()) {
    customerSaveError.value = 'El nombre y la cédula/RIF son obligatorios.'
    return
  }

  try {
    isSavingCustomer.value = true
    customerSaveError.value = ''
    const res = await fetch('/pos/customers', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as any)?.content || '',
        'Accept': 'application/json',
      },
      body: JSON.stringify({
        name: newCustomerName.value,
        identification_number: newCustomerIdentification.value,
        phone: newCustomerPhone.value || null,
      })
    })

    const data = await res.json()
    if (data.customer) {
      if (!props.customers.some(c => c.id === data.customer.id)) {
        props.customers.push(data.customer)
      }
      openTableCustomerId.value = data.customer.id
      isCreatingNewCustomer.value = false
      newCustomerName.value = ''
      newCustomerIdentification.value = ''
      newCustomerPhone.value = ''
    } else {
      customerSaveError.value = 'No se pudo registrar el cliente.'
    }
  } catch (e: any) {
    customerSaveError.value = e.message || 'Error al guardar cliente.'
  } finally {
    isSavingCustomer.value = false
  }
}

// PIN Verification Form
const enteredPin = ref('')
const pinError = ref('')
const pendingTableToUnlock = ref<DiningTable | null>(null)
const unlockedTableIds = ref<number[]>([])

// Cash Management Form & States
const cashModalTab = ref<'summary' | 'open' | 'movement' | 'close' | 'report'>('summary')
const initialCashInput = ref(500)
const openShiftNotes = ref('')
const movementType = ref<'in' | 'out'>('in')
const movementAmount = ref(100)
const movementReason = ref('')
const countedClosingCash = ref(0)
const closeShiftNotes = ref('')
const shiftReportData = ref<any>(null)
const isLoadingShift = ref(false)

// Payment Form
const paymentMode = ref<'single' | 'split'>('single')
const paymentMethod = ref('cash')
const receivedAmount = ref<number>(0)
const receivedUsd = ref<number>(0)
const receivedEur = ref<number>(0)
const operationReference = ref('')
const customerName = ref('')
const customerIdentification = ref('')
const customerAddress = ref('')
const customerPhone = ref('')

interface SplitPaymentLine {
  id: string
  method: string
  amount: number
  foreign_amount?: number
  received_amount?: number
  reference: string
}

const splitPayments = ref<SplitPaymentLine[]>([])

// Sound Notification for Ready Orders
function playReadyChime() {
  try {
    const AudioCtx = window.AudioContext || (window as any).webkitAudioContext
    if (!AudioCtx) return
    const ctx = new AudioCtx()
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.connect(gain)
    gain.connect(ctx.destination)
    osc.type = 'triangle'
    osc.frequency.setValueAtTime(587.33, ctx.currentTime) // D5
    osc.frequency.setValueAtTime(880.00, ctx.currentTime + 0.15) // A5
    gain.gain.setValueAtTime(0.25, ctx.currentTime)
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.5)
    osc.start()
    osc.stop(ctx.currentTime + 0.5)
  } catch (e) {
    // Ignore audio autoplay restrictions
  }
}

// Watch for ready items to trigger audio chime
const totalReadyItems = computed(() => {
  let count = 0
  for (const area of props.areas) {
    for (const table of area.tables) {
      if (table.has_ready_items) {
        count += (table.ready_items_count || 1)
      }
    }
  }
  return count
})

const lastReadyCount = ref(0)
watch(totalReadyItems, (newCount) => {
  if (newCount > lastReadyCount.value) {
    playReadyChime()
  }
  lastReadyCount.value = newCount
}, { immediate: true })

// Active Table Order
const activeTable = computed(() => {
  if (!selectedTable.value) return null
  for (const area of props.areas) {
    const found = area.tables.find(t => t.id === selectedTable.value?.id)
    if (found) return found
  }
  return selectedTable.value
})

const activeOrder = computed(() => activeTable.value?.active_order || null)

// Converted Totals
const activeOrderTotalUsd = computed(() => {
  if (!activeOrder.value) return 0
  return Math.round((activeOrder.value.total / usdRate.value) * 100) / 100
})

const activeOrderTotalEur = computed(() => {
  if (!activeOrder.value) return 0
  return Math.round((activeOrder.value.total / eurRate.value) * 100) / 100
})

const activeOrderItemsCount = computed(() => {
  if (!activeOrder.value) return 0
  return activeOrder.value.items.reduce((sum, item) => sum + item.quantity, 0)
})

const activeOrderExemptAmount = computed(() => {
  if (!activeOrder.value) return 0
  return Math.round(activeOrder.value.items
    .filter(item => (item.tax_rate ?? 16) <= 0)
    .reduce((sum, item) => sum + item.subtotal, 0) * 100) / 100
})

const activeOrderTaxableBase = computed(() => {
  if (!activeOrder.value) return 0
  return Math.round(activeOrder.value.items
    .filter(item => (item.tax_rate ?? 16) > 0)
    .reduce((sum, item) => {
      const rate = item.tax_rate ?? 16
      const tax = item.tax ?? Math.round(item.subtotal * (rate / 100) * 100) / 100
      return sum + Math.max(0, item.subtotal - tax)
    }, 0) * 100) / 100
})

const activeOrderIgtfAmount = computed(() => {
  if (!activeOrder.value) return 0
  const foreignMethods = ['cash_usd', 'cash_eur', 'binance_pay']
  if (paymentMode.value === 'single') {
    if (foreignMethods.includes(paymentMethod.value)) {
      return Math.round(activeOrder.value.total * 0.03 * 100) / 100
    }
    return 0
  }
  const foreignSum = splitPayments.value
    .filter(p => foreignMethods.includes(p.method))
    .reduce((sum, p) => sum + (Number(p.amount) || 0), 0)
  return Math.round(foreignSum * 0.03 * 100) / 100
})

const occupiedTablesCount = computed(() => {
  let count = 0
  for (const area of props.areas) {
    for (const table of area.tables) {
      if (table.status !== 'available') count++
    }
  }
  return count
})

// Filtered products (supports -1 for "Todos" or global search across categories)
const filteredProducts = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()

  if (selectedCategoryIndex.value === -1 || q.length > 0) {
    const allProducts: Product[] = []
    const seenIds = new Set<number>()
    const sourceCategories = selectedCategoryIndex.value === -1
      ? props.categories
      : [props.categories[selectedCategoryIndex.value]].filter(Boolean)

    for (const cat of sourceCategories) {
      for (const prod of cat.products) {
        if (!seenIds.has(prod.id)) {
          seenIds.add(prod.id)
          allProducts.push(prod)
        }
      }
    }

    if (!q) return allProducts
    return allProducts.filter(p => p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q))
  }

  const cat = props.categories[selectedCategoryIndex.value]
  if (!cat) return []
  return cat.products
})

// Actions
function selectTable(table: DiningTable, targetMobileSection: 'catalog' | 'order' = 'catalog') {
  if (table.status === 'available') {
    selectedTable.value = table
    openTableDiners.value = Math.min(table.capacity, 2)
    openTableCustomerId.value = null
    customerSearchQuery.value = ''
    isCreatingNewCustomer.value = false
    customerSaveError.value = ''
    showOpenTableModal.value = true
    return
  }

  // PIN check for waiters accessing active order details
  if (props.auth_user.role === 'waiter' && !unlockedTableIds.value.includes(table.id)) {
    pendingTableToUnlock.value = table
    enteredPin.value = ''
    pinError.value = ''
    showPinModal.value = true
    return
  }

  selectedTable.value = table
  mobileActiveSection.value = table.has_ready_items ? 'order' : targetMobileSection
}

function getCsrfToken(): string {
  const meta = document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null
  if (meta && meta.content) return meta.content

  const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/)
  return match ? decodeURIComponent(match[1]) : ''
}

function appendPinDigit(digit: string) {
  if (enteredPin.value.length < 6) {
    enteredPin.value += digit
    pinError.value = ''
    if (enteredPin.value.length === 4) {
      verifyPin()
    }
  }
}

function backspacePin() {
  enteredPin.value = enteredPin.value.slice(0, -1)
  pinError.value = ''
}

async function verifyPin() {
  if (!enteredPin.value) return

  try {
    const res = await fetch('/pos/verify-pin', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
        'Accept': 'application/json',
      },
      body: JSON.stringify({ pin: enteredPin.value }),
    })
    const data = await res.json()

    if (data.valid) {
      if (pendingTableToUnlock.value) {
        unlockedTableIds.value.push(pendingTableToUnlock.value.id)
        selectedTable.value = pendingTableToUnlock.value
        mobileActiveSection.value = pendingTableToUnlock.value.has_ready_items ? 'order' : 'catalog'
        pendingTableToUnlock.value = null
      }
      showPinModal.value = false
      enteredPin.value = ''
      pinError.value = ''
    } else {
      pinError.value = data.message || 'Código PIN incorrecto.'
      enteredPin.value = ''
    }
  } catch (e) {
    pinError.value = 'Error al validar el código PIN.'
  }
}

function submitOpenTable() {
  if (!selectedTable.value) return
  router.post('/pos/orders', {
    table_id: selectedTable.value.id,
    diners_count: openTableDiners.value,
    customer_id: openTableCustomerId.value,
    new_customer_name: isCreatingNewCustomer.value ? newCustomerName.value : null,
    new_customer_identification: isCreatingNewCustomer.value ? newCustomerIdentification.value : null,
    new_customer_phone: isCreatingNewCustomer.value ? newCustomerPhone.value : null,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      showOpenTableModal.value = false
      isCreatingNewCustomer.value = false
      customerSearchQuery.value = ''
      mobileActiveSection.value = 'catalog'
    }
  })
}

function promptAddProduct(product: Product) {
  if (!product.is_available_now) {
    alert(`El producto "${product.name}" no está disponible en este momento. Horario permitido: ${product.available_from} a ${product.available_to}.`)
    return
  }
  if (!activeOrder.value) {
    alert('Primero selecciona o abre una mesa ocupada para agregar productos.')
    return
  }
  selectedProductToAdd.value = product
  itemQuantity.value = 1
  itemNotes.value = ''
  showItemModifierModal.value = true
}

function confirmAddProduct() {
  if (!activeOrder.value || !selectedProductToAdd.value) return

  router.post(`/pos/orders/${activeOrder.value.id}/items`, {
    product_id: selectedProductToAdd.value.id,
    quantity: itemQuantity.value,
    modifiers: itemNotes.value ? { notes: itemNotes.value } : null,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      showItemModifierModal.value = false
    }
  })
}

function removeItem(item: TableItem) {
  if (!activeOrder.value) return
  if (!confirm(`¿Eliminar ${item.product_name} de la comanda?`)) return

  router.delete(`/pos/orders/${activeOrder.value.id}/items/${item.id}`, {
    preserveScroll: true,
  })
}

function dispatchToKitchen() {
  if (!activeOrder.value) return
  router.post(`/pos/orders/${activeOrder.value.id}/dispatch`, {}, {
    preserveScroll: true,
  })
}

function printPrebill() {
  if (!activeOrder.value) return
  router.post(`/pos/orders/${activeOrder.value.id}/prebill`, {}, {
    preserveScroll: true,
  })
}

// Deliver ready items to table
const readyItemsInOrder = computed(() => {
  return activeOrder.value?.items.filter(i => i.kds_status === 'ready') || []
})
const hasReadyItemsInOrder = computed(() => readyItemsInOrder.value.length > 0)
const readyItemsInOrderCount = computed(() => readyItemsInOrder.value.length)

function deliverItem(item: TableItem) {
  if (!activeOrder.value) return
  router.post(`/pos/orders/${activeOrder.value.id}/items/${item.id}/deliver`, {}, {
    preserveScroll: true,
  })
}

function deliverAllReadyItems() {
  if (!activeOrder.value) return
  router.post(`/pos/orders/${activeOrder.value.id}/deliver-ready`, {}, {
    preserveScroll: true,
  })
}

// Cash Management Functions
async function openCashManagement() {
  showCashModal.value = true
  if (props.has_open_shift) {
    await fetchCurrentShiftSummary()
    cashModalTab.value = 'summary'
  } else {
    cashModalTab.value = 'open'
  }
}

async function fetchCurrentShiftSummary() {
  try {
    isLoadingShift.value = true
    const res = await fetch('/cashier/shift/current', {
      headers: { 'Accept': 'application/json' }
    })
    const data = await res.json()
    if (data.shift) {
      shiftReportData.value = data.shift
      countedClosingCash.value = data.shift.expected_cash || 0
    }
  } catch (e) {
    console.error('Error fetching shift', e)
  } finally {
    isLoadingShift.value = false
  }
}

function submitOpenShift() {
  router.post('/cashier/shift/open', {
    initial_amount: initialCashInput.value,
    notes: openShiftNotes.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      fetchCurrentShiftSummary()
      cashModalTab.value = 'summary'
    }
  })
}

function submitCashMovement() {
  if (!movementReason.value.trim()) {
    alert('Debe ingresar un motivo o justificación para el movimiento.')
    return
  }
  router.post('/cashier/shift/movement', {
    type: movementType.value,
    amount: movementAmount.value,
    reason: movementReason.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      movementReason.value = ''
      movementAmount.value = 100
      fetchCurrentShiftSummary()
      cashModalTab.value = 'summary'
    }
  })
}

function submitCloseShift() {
  if (!confirm('¿Está seguro de cerrar y arquear el turno de caja actual? Esta acción es irreversible.')) return

  router.post('/cashier/shift/close', {
    actual_cash: countedClosingCash.value,
    notes: closeShiftNotes.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      fetchCurrentShiftSummary()
      cashModalTab.value = 'report'
    }
  })
}

// Payment modal & calculation
function openPayment() {
  if (!activeOrder.value) return
  paymentMode.value = 'single'
  paymentMethod.value = 'cash'
  receivedAmount.value = activeOrder.value.total
  receivedUsd.value = activeOrderTotalUsd.value
  receivedEur.value = activeOrderTotalEur.value
  operationReference.value = ''
  customerName.value = activeOrder.value.customer_name || 'Consumidor Final'
  customerIdentification.value = activeOrder.value.customer_identification || 'V-00000000'
  customerAddress.value = activeOrder.value.customer_address || 'Caracas, Distrito Capital'
  customerPhone.value = activeOrder.value.customer_phone || ''

  splitPayments.value = [
    {
      id: String(Date.now()),
      method: 'cash',
      amount: activeOrder.value.total,
      received_amount: activeOrder.value.total,
      reference: '',
    }
  ]

  showPaymentModal.value = true
}

const availablePaymentMethods = [
  { key: 'cash', label: 'Efectivo Bs.', icon: '💵', isCash: true },
  { key: 'cash_usd', label: 'Efectivo USD', icon: '💵', isCash: true, currency: 'USD' },
  { key: 'cash_eur', label: 'Efectivo EUR', icon: '💶', isCash: true, currency: 'EUR' },
  { key: 'card', label: 'Tarjeta', icon: '💳', isCash: false },
  { key: 'pago_movil', label: 'Pago Móvil', icon: '📲', isCash: false },
  { key: 'cashea', label: 'Cashea', icon: '🛍️', isCash: false },
  { key: 'binance_pay', label: 'Binance Pay', icon: '🪙', isCash: false },
  { key: 'transfer', label: 'Transferencia', icon: '🏦', isCash: false },
]

const totalSplitAllocated = computed(() => {
  return splitPayments.value.reduce((sum, p) => sum + (Number(p.amount) || 0), 0)
})

const splitRemaining = computed(() => {
  if (!activeOrder.value) return 0
  const rem = activeOrder.value.total - totalSplitAllocated.value
  return Math.round(rem * 100) / 100
})

const totalSplitReceived = computed(() => {
  return splitPayments.value.reduce((sum, p) => {
    return sum + (Number(p.received_amount) || Number(p.amount) || 0)
  }, 0)
})

const splitTotalChange = computed(() => {
  let change = 0
  for (const p of splitPayments.value) {
    if (p.method === 'cash') {
      const lineChange = Math.max(0, (Number(p.received_amount) || Number(p.amount) || 0) - (Number(p.amount) || 0))
      change += lineChange
    } else if (p.method === 'cash_usd') {
      const foreign = Number(p.foreign_amount) || (Number(p.amount) / usdRate.value)
      const neededUsd = Number(p.amount) / usdRate.value
      const diffUsd = Math.max(0, foreign - neededUsd)
      change += Math.round(diffUsd * usdRate.value * 100) / 100
    } else if (p.method === 'cash_eur') {
      const foreign = Number(p.foreign_amount) || (Number(p.amount) / eurRate.value)
      const neededEur = Number(p.amount) / eurRate.value
      const diffEur = Math.max(0, foreign - neededEur)
      change += Math.round(diffEur * eurRate.value * 100) / 100
    }
  }
  return Math.round(change * 100) / 100
})

function addSplitPaymentLine() {
  const remaining = Math.max(0, splitRemaining.value)
  const defaultMethod = remaining > 0 && splitPayments.value.length === 1 && splitPayments.value[0].method === 'cash'
    ? 'card'
    : 'pago_movil'

  const newItem: SplitPaymentLine = {
    id: String(Date.now()) + Math.random().toString(36).substring(2, 6),
    method: defaultMethod,
    amount: remaining,
    received_amount: remaining,
    reference: '',
  }

  if (defaultMethod === 'cash_usd') {
    newItem.foreign_amount = Math.round((remaining / usdRate.value) * 100) / 100
  } else if (defaultMethod === 'cash_eur') {
    newItem.foreign_amount = Math.round((remaining / eurRate.value) * 100) / 100
  }

  splitPayments.value.push(newItem)
}

function removeSplitPaymentLine(index: number) {
  if (splitPayments.value.length <= 1) return
  splitPayments.value.splice(index, 1)
}

function onSplitMethodChange(item: SplitPaymentLine) {
  if (item.method === 'cash_usd') {
    item.foreign_amount = Math.round(((item.amount || 0) / usdRate.value) * 100) / 100
  } else if (item.method === 'cash_eur') {
    item.foreign_amount = Math.round(((item.amount || 0) / eurRate.value) * 100) / 100
  }
}

function onSplitForeignChange(item: SplitPaymentLine) {
  if (item.method === 'cash_usd') {
    item.amount = Math.round((Number(item.foreign_amount || 0) * usdRate.value) * 100) / 100
    item.received_amount = item.amount
  } else if (item.method === 'cash_eur') {
    item.amount = Math.round((Number(item.foreign_amount || 0) * eurRate.value) * 100) / 100
    item.received_amount = item.amount
  }
}

function autoFillRemaining(item: SplitPaymentLine) {
  const currentWithoutItem = totalSplitAllocated.value - (Number(item.amount) || 0)
  const needed = Math.max(0, Math.round(((activeOrder.value?.total || 0) - currentWithoutItem) * 100) / 100)
  item.amount = needed
  item.received_amount = needed
  if (item.method === 'cash_usd') {
    item.foreign_amount = Math.round((needed / usdRate.value) * 100) / 100
  } else if (item.method === 'cash_eur') {
    item.foreign_amount = Math.round((needed / eurRate.value) * 100) / 100
  }
}

const isNonCashMethod = computed(() => {
  return !['cash', 'cash_usd', 'cash_eur'].includes(paymentMethod.value)
})

const cashChange = computed(() => {
  if (!activeOrder.value) return 0
  if (paymentMethod.value === 'cash') {
    const diff = (receivedAmount.value || 0) - activeOrder.value.total
    return Math.max(0, Math.round(diff * 100) / 100)
  }
  if (paymentMethod.value === 'cash_usd') {
    const diffUsd = (receivedUsd.value || 0) - activeOrderTotalUsd.value
    return Math.max(0, Math.round(diffUsd * usdRate.value * 100) / 100)
  }
  if (paymentMethod.value === 'cash_eur') {
    const diffEur = (receivedEur.value || 0) - activeOrderTotalEur.value
    return Math.max(0, Math.round(diffEur * eurRate.value * 100) / 100)
  }
  return 0
})

function submitPayment() {
  if (!activeOrder.value) return

  if (!customerName.value.trim() || !customerIdentification.value.trim()) {
    alert('Los datos fiscales (Nombre y Cédula/RIF) son obligatorios para emitir la factura.')
    return
  }

  if (paymentMode.value === 'single') {
    if (isNonCashMethod.value && !operationReference.value.trim()) {
      alert('El ID de Operación / Folio de Referencia es estrictamente obligatorio para este método de pago.')
      return
    }

    router.post(`/pos/orders/${activeOrder.value.id}/charge`, {
      payment_method: paymentMethod.value,
      received_amount: receivedAmount.value,
      received_usd: receivedUsd.value,
      received_eur: receivedEur.value,
      reference: operationReference.value,
      operation_id: operationReference.value,
      customer_name: customerName.value,
      customer_identification: customerIdentification.value,
      customer_address: customerAddress.value,
      customer_phone: customerPhone.value,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        showPaymentModal.value = false
      }
    })
  } else {
    // Split mode validation
    if (splitPayments.value.length === 0) {
      alert('Debe agregar al menos un método de pago.')
      return
    }

    if (Math.abs(splitRemaining.value) > 0.05) {
      if (splitRemaining.value > 0) {
        alert(`Falta por asignar Bs. ${splitRemaining.value.toFixed(2)} para cubrir el total de la orden.`)
      } else {
        alert(`El monto asignado supera el total de la orden por Bs. ${Math.abs(splitRemaining.value).toFixed(2)}.`)
      }
      return
    }

    for (let i = 0; i < splitPayments.value.length; i++) {
      const p = splitPayments.value[i]
      if (!p.amount || p.amount <= 0) {
        alert(`El monto en la línea #${i + 1} debe ser mayor a 0.`)
        return
      }
      const isCash = ['cash', 'cash_usd', 'cash_eur'].includes(p.method)
      if (!isCash && !p.reference?.trim()) {
        const methodObj = availablePaymentMethods.find(m => m.key === p.method)
        alert(`Debe ingresar el ID de Operación / Referencia para la línea #${i + 1} (${methodObj?.label || p.method}).`)
        return
      }
    }

    router.post(`/pos/orders/${activeOrder.value.id}/charge`, {
      payment_method: 'split',
      customer_name: customerName.value,
      customer_identification: customerIdentification.value,
      customer_address: customerAddress.value,
      customer_phone: customerPhone.value,
      customer_id: activeOrder.value.customer_id,
      received_amount: totalSplitReceived.value,
      payments: splitPayments.value.map(p => ({
        method: p.method,
        amount: Number(p.amount),
        received_amount: Number(p.received_amount || p.amount),
        received_usd: p.method === 'cash_usd' ? Number(p.foreign_amount || (p.amount / usdRate.value)) : null,
        received_eur: p.method === 'cash_eur' ? Number(p.foreign_amount || (p.amount / eurRate.value)) : null,
        reference: p.reference?.trim() || null,
        operation_id: p.reference?.trim() || null,
      }))
    }, {
      preserveScroll: true,
      onSuccess: () => {
        showPaymentModal.value = false
      }
    })
  }
}
</script>

<template>
  <div class="flex h-dvh w-full flex-col bg-slate-950 text-slate-100 font-sans select-none overflow-hidden">
    <!-- Top Navigation Bar (Phone, Tablet & Desktop Compatible) -->
    <header class="border-b border-slate-800/90 bg-slate-950/95 backdrop-blur-md px-3 sm:px-5 py-2 sm:py-2.5 shadow-lg z-30">
      <div class="flex items-center justify-between gap-2">
        <!-- Brand & Exchange Rates -->
        <div class="flex items-center gap-2.5 sm:gap-3.5 min-w-0">
          <div class="flex h-9 w-9 sm:h-10 sm:w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-amber-600 font-black text-slate-950 text-lg sm:text-xl shadow-lg shadow-amber-500/20">
            🍽️
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <h1 class="text-sm sm:text-base md:text-lg font-black tracking-tight text-white truncate">RESTAURANT PRO POS</h1>
              <span class="hidden sm:inline-flex items-center rounded-full bg-amber-500/15 border border-amber-500/30 px-2 py-0.5 text-[10px] font-bold text-amber-300">
                Omnicanal
              </span>
            </div>
            <!-- Compact Mobile/Tablet Currency Ticker -->
            <div class="flex items-center gap-2 text-[10px] sm:text-xs text-slate-400 mt-0.5">
              <span class="inline-flex items-center gap-1">
                💵 <strong class="text-emerald-400">{{ usdRate.toFixed(2) }} Bs.</strong>
              </span>
              <span class="text-slate-700">•</span>
              <span class="inline-flex items-center gap-1">
                💶 <strong class="text-blue-400">{{ eurRate.toFixed(2) }} Bs.</strong>
              </span>
            </div>
          </div>
        </div>

        <!-- Center / Right Quick Actions -->
        <div class="flex items-center gap-1.5 sm:gap-2.5">
          <!-- Ready items counter badge (Visible on all screens, switches to order tab on tap) -->
          <button
            v-if="totalReadyItems > 0"
            type="button"
            @click="mobileActiveSection = 'order'"
            class="flex items-center gap-1.5 rounded-xl bg-emerald-950 border border-emerald-500/80 px-2.5 sm:px-3 py-1.5 text-[11px] sm:text-xs font-black text-emerald-300 animate-pulse cursor-pointer shadow-md shadow-emerald-950/60"
          >
            <span>🔔</span>
            <span>{{ totalReadyItems }} <span class="hidden sm:inline">platillo(s)</span> listo(s)</span>
          </button>

          <!-- Desktop & Tablet Station Links -->
          <div class="hidden md:flex items-center gap-1.5">
            <a
              href="/kds/kitchen"
              target="_blank"
              class="flex items-center gap-1.5 rounded-xl bg-orange-950/60 px-2.5 py-1.5 text-xs font-bold text-orange-300 border border-orange-800/60 hover:bg-orange-900/70 transition"
            >
              <span>👨‍🍳</span>
              <span class="hidden xl:inline">KDS</span>
              <span>Cocina</span>
            </a>
            <a
              href="/kds/bar"
              target="_blank"
              class="flex items-center gap-1.5 rounded-xl bg-cyan-950/60 px-2.5 py-1.5 text-xs font-bold text-cyan-300 border border-cyan-800/60 hover:bg-cyan-900/70 transition"
            >
              <span>🍸</span>
              <span class="hidden xl:inline">KDS</span>
              <span>Barra</span>
            </a>
            <a
              href="/admin"
              target="_blank"
              class="flex items-center gap-1.5 rounded-xl bg-slate-800/90 px-2.5 py-1.5 text-xs font-semibold text-slate-300 border border-slate-700/70 hover:bg-slate-700 transition"
            >
              <span>⚙️</span>
              <span class="hidden xl:inline">Panel</span>
              <span>Admin</span>
            </a>
          </div>

          <!-- Cash Shift Button -->
          <button
            v-if="auth_user.can_manage_cash !== false"
            type="button"
            @click="openCashManagement"
            class="flex items-center gap-1.5 rounded-xl border px-2.5 sm:px-3 py-1.5 text-xs font-bold transition cursor-pointer active:scale-95"
            :class="has_open_shift ? 'bg-emerald-950/60 border-emerald-600/80 text-emerald-300 hover:bg-emerald-900/60' : 'bg-rose-950/60 border-rose-600/80 text-rose-300 hover:bg-rose-900/60'"
          >
            <span>💼</span>
            <span class="hidden sm:inline">{{ has_open_shift ? 'Caja / Turno' : 'Abrir Caja' }}</span>
          </button>

          <!-- User Pill (Desktop/Tablet) -->
          <div class="hidden sm:flex items-center gap-2 border-l border-slate-800 pl-2.5 text-right">
            <div>
              <span class="text-xs font-bold text-slate-200 block leading-tight">{{ auth_user.name }}</span>
              <span class="block text-[10px] uppercase text-amber-400 font-black tracking-wider">{{ auth_user.role || 'Personal' }}</span>
            </div>
          </div>

          <!-- Logout Button (Desktop/Tablet) -->
          <form method="POST" action="/logout" class="hidden sm:inline">
            <button
              type="submit"
              class="rounded-xl bg-slate-900 border border-slate-800 px-2.5 py-1.5 text-xs font-bold text-rose-400 hover:bg-rose-950/60 hover:border-rose-800 transition cursor-pointer"
              title="Cerrar sesión"
            >
              🚪 <span class="hidden xl:inline">Salir</span>
            </button>
          </form>

          <!-- Mobile Quick Menu Button (< md) -->
          <button
            type="button"
            @click="showMobileMenu = !showMobileMenu"
            class="md:hidden flex h-9 w-9 items-center justify-center rounded-xl border border-slate-800 bg-slate-900 text-slate-300 hover:text-white cursor-pointer"
            title="Menú de estaciones y usuario"
          >
            <span v-if="!showMobileMenu" class="text-base">☰</span>
            <span v-else class="text-sm">✕</span>
          </button>
        </div>
      </div>

      <!-- Mobile Collapsible Station & User Drawer (< md) -->
      <div v-if="showMobileMenu" class="md:hidden mt-2.5 pt-2.5 border-t border-slate-800/80 flex flex-col gap-2">
        <div class="flex items-center justify-between px-1">
          <div class="text-xs">
            <span class="font-bold text-white">{{ auth_user.name }}</span>
            <span class="ml-2 rounded bg-amber-500/20 px-1.5 py-0.5 text-[10px] font-black uppercase text-amber-300">{{ auth_user.role || 'Personal' }}</span>
          </div>
          <form method="POST" action="/logout" class="inline">
            <button type="submit" class="rounded-lg bg-rose-950/60 border border-rose-700/60 px-3 py-1 text-xs font-bold text-rose-300">
              🚪 Cerrar Sesión
            </button>
          </form>
        </div>
        <div class="grid grid-cols-3 gap-2">
          <a href="/kds/kitchen" target="_blank" class="flex items-center justify-center gap-1.5 rounded-xl bg-orange-950/60 border border-orange-800/60 py-2 text-xs font-bold text-orange-300">
            👨‍🍳 Cocina
          </a>
          <a href="/kds/bar" target="_blank" class="flex items-center justify-center gap-1.5 rounded-xl bg-cyan-950/60 border border-cyan-800/60 py-2 text-xs font-bold text-cyan-300">
            🍸 Barra
          </a>
          <a href="/admin" target="_blank" class="flex items-center justify-center gap-1.5 rounded-xl bg-slate-800 border border-slate-700 py-2 text-xs font-bold text-slate-200">
            ⚙️ Admin
          </a>
        </div>
      </div>
    </header>

    <!-- Main POS Body: Responsive Split View on Desktop/Landscape-Tablet, Tabbed View on Phone/Portrait-Tablet -->
    <div class="flex flex-1 overflow-hidden relative">
      <!-- Left / Center Section: Tables Floor Map & Catalog -->
      <div
        class="flex flex-1 flex-col overflow-hidden lg:border-r lg:border-slate-800"
        :class="mobileActiveSection === 'order' ? 'hidden lg:flex' : 'flex'"
      >
        <!-- Area Selector Bar & Floor Map Collapse Toggle -->
        <div
          class="flex items-center justify-between gap-2 border-b border-slate-800 bg-slate-900/90 px-3 sm:px-5 py-2"
          :class="mobileActiveSection === 'catalog' ? 'hidden lg:flex' : 'flex'"
        >
          <div class="flex items-center gap-1.5 sm:gap-2 overflow-x-auto no-scrollbar py-0.5">
            <button
              v-for="(area, index) in areas"
              :key="area.id"
              type="button"
              @click="selectedAreaIndex = index"
              class="shrink-0 rounded-xl px-3 sm:px-4 py-2 text-xs sm:text-sm font-bold transition cursor-pointer active:scale-95"
              :class="selectedAreaIndex === index ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20' : 'bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white'"
            >
              {{ area.name }}
              <span class="ml-1 rounded-full px-1.5 py-0.2 text-[10px]" :class="selectedAreaIndex === index ? 'bg-slate-950/20 text-slate-950' : 'bg-slate-950 text-slate-400'">
                {{ area.tables.length }}
              </span>
            </button>
          </div>

          <!-- Toggle Floor Map Height on Desktop / Landscape Tablet -->
          <button
            type="button"
            @click="isFloorMapExpanded = !isFloorMapExpanded"
            class="hidden lg:flex items-center gap-1.5 shrink-0 rounded-xl border border-slate-700/80 bg-slate-800/80 hover:bg-slate-700 px-3 py-1.5 text-xs font-semibold text-slate-300 cursor-pointer transition"
          >
            <span>🗺️</span>
            <span>{{ isFloorMapExpanded ? 'Compactar Plano' : 'Ver Plano Mesas' }}</span>
          </button>
        </div>

        <!-- Tables Floor Map (Full height when mobileActiveSection === 'tables', collapsible on Desktop/Tablet) -->
        <div
          v-show="isFloorMapExpanded || mobileActiveSection === 'tables'"
          class="border-b border-slate-800 bg-slate-900/50 p-3 sm:p-4 overflow-y-auto transition-all"
          :class="[
            mobileActiveSection === 'tables' ? 'flex-1 lg:flex-none lg:max-h-56' : 'hidden lg:block lg:max-h-56'
          ]"
        >
          <!-- Legend on Mobile/Tablet -->
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3 text-[11px] text-slate-400">
            <div class="flex items-center gap-3">
              <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span> Libre</span>
              <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span> Ocupada</span>
              <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-ping"></span> Platillo Listo</span>
            </div>
            <span class="text-slate-400 font-medium">
              Seleccionada: <strong class="text-amber-400">{{ activeTable?.identifier || 'Ninguna' }}</strong>
            </span>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-2.5 sm:gap-3">
            <div
              v-for="table in areas[selectedAreaIndex]?.tables"
              :key="table.id"
              @click="selectTable(table)"
              class="relative flex flex-col justify-between rounded-2xl p-3 sm:p-3.5 text-left transition duration-150 active:scale-98 cursor-pointer shadow-md border min-h-[104px]"
              :class="{
                'bg-emerald-950/30 border-emerald-600/50 hover:border-emerald-400 text-emerald-300': table.status === 'available',
                'bg-amber-950/40 border-amber-500/80 hover:border-amber-400 text-amber-300 ring-1 ring-amber-500/30': table.status === 'occupied' && !table.has_ready_items,
                'bg-blue-950/40 border-blue-500/80 text-blue-300': table.status === 'billed',
                'bg-emerald-950/90 border-emerald-400 text-white ring-2 ring-emerald-400 shadow-lg shadow-emerald-500/20 animate-pulse': table.has_ready_items,
                'ring-2 ring-white shadow-amber-500/10': selectedTable?.id === table.id,
              }"
            >
              <!-- Glowing Ready Badge on Table -->
              <div v-if="table.has_ready_items" class="absolute -top-2.5 -right-1.5 rounded-full bg-emerald-400 text-slate-950 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider shadow-md">
                🔔 ¡Listo! ({{ table.ready_items_count }})
              </div>

              <div class="flex items-center justify-between gap-1">
                <span class="text-base sm:text-lg font-black tracking-wide text-white">{{ table.identifier }}</span>
                <span
                  class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full"
                  :class="{
                    'bg-emerald-900/70 text-emerald-300': table.status === 'available',
                    'bg-amber-900/80 text-amber-200': table.status === 'occupied',
                    'bg-blue-900/80 text-blue-200': table.status === 'billed',
                  }"
                >
                  {{ table.status === 'available' ? 'Libre' : table.status === 'occupied' ? 'Ocupada' : 'Precuenta' }}
                </span>
              </div>

              <div class="mt-2">
                <div v-if="table.active_order" class="space-y-0.5">
                  <span class="font-black text-white text-sm sm:text-base block leading-tight">
                    Bs. {{ table.active_order.total.toFixed(2) }}
                  </span>
                  <span class="text-[11px] text-emerald-400 font-semibold block">
                    ≈ ${{ (table.active_order.total / usdRate).toFixed(2) }} • {{ table.active_order.items.length }} ítem(s)
                  </span>
                </div>
                <span v-else class="text-slate-400 text-xs block">
                  👥 Cap: {{ table.capacity }} pers.
                </span>
              </div>

              <!-- Quick mobile/tablet action buttons on occupied tables -->
              <div v-if="table.active_order" class="mt-2.5 pt-2 border-t border-white/10 flex items-center gap-1.5 lg:hidden">
                <button
                  type="button"
                  @click.stop="selectTable(table, 'catalog')"
                  class="flex-1 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/40 py-1 text-[10px] font-bold text-amber-200 text-center"
                >
                  ＋ Menú
                </button>
                <button
                  type="button"
                  @click.stop="selectTable(table, 'order')"
                  class="flex-1 rounded-lg bg-slate-950/70 hover:bg-slate-900 border border-white/15 py-1 text-[10px] font-bold text-white text-center"
                >
                  🧾 Cuenta
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Catalog Section (Visible on Desktop/Landscape-Tablet, or when mobileActiveSection === 'catalog') -->
        <div
          class="flex flex-1 flex-col overflow-hidden bg-slate-950/40"
          :class="mobileActiveSection === 'tables' ? 'hidden lg:flex' : 'flex'"
        >
          <!-- Active Table Banner on Mobile Catalog View -->
          <div class="lg:hidden flex items-center justify-between bg-slate-900/90 border-b border-slate-800 px-3.5 py-2 text-xs">
            <div class="flex items-center gap-2">
              <span class="rounded-lg bg-amber-500/20 border border-amber-500/40 px-2 py-0.5 font-black text-amber-300">
                {{ activeTable?.identifier || 'Sin Mesa' }}
              </span>
              <span v-if="activeOrder" class="text-slate-300 font-medium truncate">
                {{ activeOrderItemsCount }} ítem(s) • <strong class="text-white">Bs. {{ activeOrder.total.toFixed(2) }}</strong>
              </span>
              <span v-else class="text-rose-400 font-semibold">
                Abre una mesa para cargar productos
              </span>
            </div>
            <button
              type="button"
              @click="mobileActiveSection = 'tables'"
              class="text-amber-400 font-bold underline text-[11px] shrink-0 cursor-pointer"
            >
              Cambiar mesa
            </button>
          </div>

          <!-- Category Tabs & Search Bar (Responsive Stacked on Mobile, Row on Tablet/Desktop) -->
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 bg-slate-950/80 px-3 sm:px-5 py-2.5">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar py-0.5">
              <button
                type="button"
                @click="selectedCategoryIndex = -1"
                class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer active:scale-95"
                :class="selectedCategoryIndex === -1 ? 'bg-amber-500 text-slate-950 shadow' : 'bg-slate-800/90 text-slate-400 hover:text-white'"
              >
                ✨ Todos
              </button>
              <button
                v-for="(cat, idx) in categories"
                :key="cat.id"
                type="button"
                @click="selectedCategoryIndex = idx"
                class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer active:scale-95"
                :class="selectedCategoryIndex === idx ? 'bg-slate-100 text-slate-950 shadow' : 'bg-slate-800/90 text-slate-400 hover:text-white'"
              >
                {{ cat.name }}
              </button>
            </div>
            <div class="relative w-full sm:w-64 shrink-0">
              <input
                v-model="searchQuery"
                type="text"
                placeholder="🔍 Buscar platillo o código SKU..."
                class="w-full rounded-xl bg-slate-900 border border-slate-700/80 pl-3 pr-8 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="searchQuery = ''"
                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white text-xs cursor-pointer"
              >
                ✕
              </button>
            </div>
          </div>

          <!-- Product Cards Grid -->
          <div class="flex-1 overflow-y-auto p-3 sm:p-4 pb-24 lg:pb-4">
            <div v-if="filteredProducts.length === 0" class="flex flex-col items-center justify-center h-48 text-slate-500 text-center">
              <span class="text-3xl mb-2">🍽️</span>
              <p class="text-xs font-semibold">No se encontraron platillos con ese criterio.</p>
            </div>

            <div v-else class="grid grid-cols-1 min-[400px]:grid-cols-2 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-2.5 sm:gap-3">
              <div
                v-for="product in filteredProducts"
                :key="product.id"
                @click="promptAddProduct(product)"
                class="relative flex flex-col justify-between rounded-2xl border p-3.5 sm:p-4 transition duration-150 cursor-pointer group active:scale-98"
                :class="{
                  'border-slate-800 bg-slate-900/90 hover:border-amber-500/80 hover:bg-slate-900 hover:shadow-lg': product.is_available_now,
                  'border-slate-800/50 bg-slate-950/60 opacity-60 cursor-not-allowed': !product.is_available_now,
                }"
              >
                <!-- Promo Flame Badge -->
                <div v-if="product.is_on_promo" class="absolute -top-2 -right-1.5 rounded-full bg-rose-600 px-2 py-0.5 text-[9px] font-black text-white shadow-md">
                  🔥 PROMO
                </div>

                <!-- Outside Time Window Overlay -->
                <div v-if="!product.is_available_now" class="absolute inset-0 bg-slate-950/85 backdrop-blur-xs rounded-2xl flex flex-col items-center justify-center p-2 text-center z-10">
                  <span class="text-xl mb-1">⏳</span>
                  <span class="text-xs font-bold text-amber-300">Fuera de Horario</span>
                  <span class="text-[10px] text-slate-400 mt-0.5">Disponible: {{ product.available_from }} a {{ product.available_to }}</span>
                </div>

                <div>
                  <div class="flex items-start justify-between gap-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 font-mono">{{ product.sku }}</span>
                    <span
                      class="text-[10px] font-bold px-2 py-0.5 rounded-md uppercase shrink-0"
                      :class="product.station === 'kitchen' ? 'bg-orange-950/90 text-orange-300 border border-orange-800/50' : 'bg-purple-950/90 text-purple-300 border border-purple-800/50'"
                    >
                      {{ product.station === 'kitchen' ? '🍳 Cocina' : '🍸 Barra' }}
                    </span>
                  </div>
                  <h3 class="mt-1.5 text-sm font-extrabold text-slate-100 group-hover:text-amber-400 transition leading-snug">
                    {{ product.name }}
                  </h3>
                </div>

                <div class="mt-3.5 border-t border-slate-800/80 pt-2.5">
                  <div class="flex items-end justify-between gap-1">
                    <div>
                      <span v-if="product.is_on_promo" class="text-[11px] text-slate-500 line-through block">
                        Bs. {{ product.price.toFixed(2) }}
                      </span>
                      <span class="text-base font-black text-white block leading-tight">
                        Bs. {{ (product.price_ves ?? product.effective_price).toFixed(2) }}
                      </span>
                      <div class="flex items-center gap-1.5 text-[10px] font-semibold mt-1">
                        <span class="text-emerald-400 font-bold">
                          💵 ${{ (product.price_usd ?? (product.effective_price / usdRate)).toFixed(2) }}
                        </span>
                        <span class="text-slate-600">|</span>
                        <span class="text-blue-400 font-bold">
                          💶 €{{ (product.price_eur ?? (product.effective_price / eurRate)).toFixed(2) }}
                        </span>
                      </div>
                    </div>
                    <div class="text-right flex flex-col items-end gap-1">
                      <span
                        class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                        :class="product.available_stock > 5 ? 'bg-emerald-950 text-emerald-400 border border-emerald-800/50' : 'bg-rose-950 text-rose-400 border border-rose-800/50'"
                      >
                        Disp: {{ Math.floor(product.available_stock) }} {{ product.unit_of_measure || 'pza' }}
                      </span>
                      <span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-800 text-amber-300 font-bold border border-slate-700/60">
                        IVA {{ product.tax_rate ?? 16 }}%
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right Section: Order Pad / Ticket (Sidebar on Desktop/Landscape-Tablet, Full Tab on Phone/Portrait-Tablet) -->
      <aside
        class="flex flex-col bg-slate-950 shadow-2xl w-full lg:w-88 xl:w-96 shrink-0 pb-16 lg:pb-0"
        :class="mobileActiveSection === 'order' ? 'flex' : 'hidden lg:flex'"
      >
        <!-- Order Header -->
        <div class="border-b border-slate-800 p-3.5 sm:p-4 bg-slate-900/40">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="text-lg font-black text-amber-400">{{ activeTable?.identifier || 'Sin Mesa' }}</span>
              <span v-if="activeOrder" class="rounded-lg bg-slate-800 px-2 py-0.5 text-xs font-mono text-slate-300">
                {{ activeOrder.code }}
              </span>
            </div>
            <div class="flex items-center gap-1.5">
              <button
                v-if="activeOrder?.has_prebill && activeOrder.latest_prebill"
                type="button"
                @click="triggerDocumentPrint({
                  type: 'prebill',
                  id: activeOrder.latest_prebill.id,
                  code: activeOrder.latest_prebill.code,
                  method: print_settings?.invoice_print_method || 'pdf',
                  url: activeOrder.latest_prebill.print_url || `/pos/prebills/${activeOrder.latest_prebill.id}/print`,
                })"
                class="text-[11px] font-bold px-2.5 py-1 rounded-lg bg-blue-900/80 hover:bg-blue-800 text-blue-200 border border-blue-700 cursor-pointer transition"
                :title="`Ver / Reimprimir Precuenta #${activeOrder.latest_prebill.id}: ${activeOrder.latest_prebill.code}`"
              >
                🧾 Precuenta #{{ activeOrder.latest_prebill.id }}
              </button>
              <span
                v-if="activeOrder"
                class="text-[11px] font-bold uppercase px-2 py-0.5 rounded-lg bg-amber-900/80 text-amber-300 border border-amber-700/50"
              >
                Activa
              </span>
            </div>
          </div>
          <div v-if="activeOrder" class="mt-2 text-xs text-slate-400 flex items-center justify-between">
            <span>👤 Mesero: <strong class="text-slate-200">{{ activeOrder.waiter_name }}</strong></span>
            <span class="truncate max-w-[170px]">🧾 {{ activeOrder.customer_name || 'Consumidor Final' }}</span>
          </div>

          <!-- Banner if order has ready items to deliver -->
          <div
            v-if="hasReadyItemsInOrder"
            class="mt-3 rounded-xl bg-emerald-950/90 border border-emerald-500/70 p-2.5 flex items-center justify-between gap-2 animate-pulse"
          >
            <div class="flex items-center gap-2 text-emerald-300 text-xs font-bold">
              <span>🔔</span>
              <span>{{ readyItemsInOrderCount }} platillo(s) listo(s)</span>
            </div>
            <button
              type="button"
              @click="deliverAllReadyItems"
              class="rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs px-3 py-1.5 cursor-pointer transition shadow"
            >
              ✓ Entregar Todos
            </button>
          </div>
        </div>

        <!-- Order Items List -->
        <div class="flex-1 overflow-y-auto p-3.5 sm:p-4 space-y-2.5">
          <div v-if="!activeOrder" class="flex h-full flex-col items-center justify-center text-slate-500 text-center p-6">
            <span class="text-4xl mb-2">📋</span>
            <p class="text-sm font-semibold text-slate-300">Selecciona o abre una mesa para iniciar la comanda.</p>
            <button
              type="button"
              @click="mobileActiveSection = 'tables'"
              class="mt-4 lg:hidden rounded-xl bg-amber-500 px-4 py-2 text-xs font-black text-slate-950 shadow"
            >
              🪑 Ir al Plano de Mesas
            </button>
          </div>

          <div
            v-for="item in activeOrder?.items"
            :key="item.id"
            class="flex items-center justify-between gap-2 rounded-xl border border-slate-800/90 bg-slate-900/70 p-3 text-xs transition"
            :class="item.kds_status === 'ready' ? 'ring-2 ring-emerald-500/70 bg-emerald-950/30' : ''"
          >
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center justify-center rounded-lg bg-amber-500/20 border border-amber-500/40 px-2 py-0.5 font-black text-amber-300 text-xs">
                  {{ item.quantity }}x
                </span>
                <span class="font-bold text-slate-100 text-sm truncate">{{ item.product_name }}</span>
              </div>
              <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                <span
                  class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-md"
                  :class="{
                    'bg-slate-800 text-slate-400': item.kds_status === 'pending',
                    'bg-sky-950 text-sky-300 border border-sky-800/50': item.kds_status === 'in_preparation',
                    'bg-emerald-900 text-emerald-200 font-extrabold animate-pulse': item.kds_status === 'ready',
                    'bg-teal-950 text-teal-300 font-bold': item.kds_status === 'delivered',
                  }"
                >
                  {{ item.kds_status === 'ready' ? '🔔 LISTO PARA SERVIR' : item.kds_status === 'delivered' ? '✓ ENTREGADO' : item.kds_status === 'in_preparation' ? '🔥 PREPARANDO' : '⏳ PENDIENTE' }}
                </span>
                <span v-if="item.modifiers?.notes" class="text-[11px] text-amber-300/90 italic">
                  "{{ item.modifiers.notes }}"
                </span>
              </div>
            </div>

            <div class="text-right flex items-center gap-2 shrink-0">
              <div>
                <span class="font-black text-white text-sm block">Bs. {{ item.subtotal.toFixed(2) }}</span>
                <span class="text-[10px] text-emerald-400 block font-semibold">
                  ${{ (item.subtotal / usdRate).toFixed(2) }} | €{{ (item.subtotal / eurRate).toFixed(2) }}
                </span>
                <span v-if="item.tax_rate !== undefined" class="text-[9px] text-amber-300/80 block">
                  IVA {{ item.tax_rate }}%: Bs. {{ ((item.tax ?? (item.subtotal * (item.tax_rate / 100)))).toFixed(2) }}
                </span>
              </div>

              <!-- Action to deliver ready item directly from POS -->
              <button
                v-if="item.kds_status === 'ready'"
                type="button"
                @click="deliverItem(item)"
                class="rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs px-3 py-2 cursor-pointer transition shadow flex items-center gap-1"
                title="Marcar como entregado al comensal"
              >
                <span>✓ Entregar</span>
              </button>

              <button
                v-if="item.kds_status === 'pending'"
                type="button"
                @click="removeItem(item)"
                class="h-8 w-8 rounded-lg bg-rose-950/60 border border-rose-800/50 text-rose-400 hover:text-rose-200 hover:bg-rose-900 flex items-center justify-center cursor-pointer transition"
                title="Eliminar ítem"
              >
                ✕
              </button>
            </div>
          </div>
        </div>

        <!-- Order Totals & Actions -->
        <div v-if="activeOrder" class="border-t border-slate-800 bg-slate-900/95 p-3.5 sm:p-4 space-y-3">
          <div class="space-y-1 text-xs">
            <div v-if="activeOrderExemptAmount > 0" class="flex justify-between text-slate-400">
              <span>Exento (E 0%)</span>
              <span>Bs. {{ activeOrderExemptAmount.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-slate-400">
              <span>Base Imponible (Sin IVA)</span>
              <span>Bs. {{ activeOrderTaxableBase.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-slate-400">
              <span>Subtotal (IVA Incluido)</span>
              <span>Bs. {{ activeOrder.subtotal.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-amber-300/90 font-medium">
              <span>Del Total corresponde a IVA</span>
              <span>Bs. {{ activeOrder.tax.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between items-baseline text-lg font-black text-white pt-2 border-t border-slate-800">
              <div>
                <span>TOTAL (IVA Incluido)</span>
                <div class="text-[11px] font-semibold text-emerald-400">
                  ≈ ${{ activeOrderTotalUsd.toFixed(2) }} USD | €{{ activeOrderTotalEur.toFixed(2) }} EUR
                </div>
              </div>
              <span class="text-amber-400 text-xl">Bs. {{ activeOrder.total.toFixed(2) }}</span>
            </div>
          </div>

          <!-- Buttons according to RBAC -->
          <div class="grid grid-cols-3 gap-2 pt-1">
            <button
              type="button"
              @click="dispatchToKitchen"
              class="flex flex-col items-center justify-center rounded-xl bg-orange-600 hover:bg-orange-500 active:scale-95 px-2 py-2.5 text-xs font-bold text-white shadow-md cursor-pointer transition min-h-[52px]"
            >
              <span>🔔 Enviar</span>
              <span class="text-[10px] font-normal">a Cocina/Bar</span>
            </button>

            <!-- Prebill restricted to cashier/admin -->
            <button
              v-if="auth_user.can_prebill !== false"
              type="button"
              @click="printPrebill"
              class="flex flex-col items-center justify-center rounded-xl bg-blue-600 hover:bg-blue-500 active:scale-95 px-2 py-2.5 text-xs font-bold text-white shadow-md cursor-pointer transition min-h-[52px]"
            >
              <span>🧾 Precuenta</span>
              <span class="text-[10px] font-normal">Imprimir</span>
            </button>
            <div v-else class="flex flex-col items-center justify-center rounded-xl bg-slate-800/50 px-2 py-2.5 text-xs font-bold text-slate-500 cursor-not-allowed min-h-[52px]">
              <span>🔒 Precuenta</span>
              <span class="text-[10px] font-normal">Solo Caja</span>
            </div>

            <!-- Charge restricted to cashier/admin -->
            <button
              v-if="auth_user.can_charge !== false"
              type="button"
              @click="openPayment"
              class="flex flex-col items-center justify-center rounded-xl bg-emerald-600 hover:bg-emerald-500 active:scale-95 px-2 py-2.5 text-xs font-bold text-white shadow-md cursor-pointer transition min-h-[52px]"
            >
              <span>💳 Cobrar</span>
              <span class="text-[10px] font-normal">Facturar</span>
            </button>
            <div v-else class="flex flex-col items-center justify-center rounded-xl bg-slate-800/50 px-2 py-2.5 text-xs font-bold text-slate-500 cursor-not-allowed min-h-[52px]">
              <span>🔒 Cobrar</span>
              <span class="text-[10px] font-normal">Solo Caja</span>
            </div>
          </div>
        </div>
      </aside>

      <!-- Floating Order Summary Pill on Mobile/Tablet when browsing Catalog -->
      <div
        v-if="activeOrder && mobileActiveSection === 'catalog'"
        class="lg:hidden fixed bottom-16 inset-x-3 z-30 flex items-center justify-between rounded-2xl bg-gradient-to-r from-amber-500 to-amber-600 px-4 py-2.5 text-slate-950 shadow-2xl"
      >
        <div>
          <span class="text-xs font-black uppercase block">
            {{ activeTable?.identifier }} • {{ activeOrderItemsCount }} ítem(s)
          </span>
          <span class="text-sm font-black">
            Total: Bs. {{ activeOrder.total.toFixed(2) }} (${{ activeOrderTotalUsd.toFixed(2) }})
          </span>
        </div>
        <button
          type="button"
          @click="mobileActiveSection = 'order'"
          class="rounded-xl bg-slate-950 px-3.5 py-2 text-xs font-black text-amber-400 shadow cursor-pointer active:scale-95"
        >
          Ver Comanda →
        </button>
      </div>

      <!-- Bottom Touch Navigation Bar for Phones & Portrait Tablets (< lg) -->
      <nav class="lg:hidden fixed bottom-0 inset-x-0 z-40 grid grid-cols-3 border-t border-slate-800 bg-slate-950/95 backdrop-blur-md h-15">
        <button
          type="button"
          @click="mobileActiveSection = 'tables'"
          class="relative flex flex-col items-center justify-center gap-0.5 text-xs font-bold transition cursor-pointer"
          :class="mobileActiveSection === 'tables' ? 'text-amber-400 bg-amber-500/10' : 'text-slate-400 hover:text-white'"
        >
          <span class="text-base">🪑</span>
          <span>Mesas ({{ occupiedTablesCount }})</span>
          <span
            v-if="totalReadyItems > 0"
            class="absolute top-1.5 right-6 h-2.5 w-2.5 rounded-full bg-emerald-400 animate-ping"
          ></span>
        </button>

        <button
          type="button"
          @click="mobileActiveSection = 'catalog'"
          class="flex flex-col items-center justify-center gap-0.5 text-xs font-bold transition cursor-pointer"
          :class="mobileActiveSection === 'catalog' ? 'text-amber-400 bg-amber-500/10' : 'text-slate-400 hover:text-white'"
        >
          <span class="text-base">🍔</span>
          <span>Menú / Carta</span>
        </button>

        <button
          type="button"
          @click="mobileActiveSection = 'order'"
          class="relative flex flex-col items-center justify-center gap-0.5 text-xs font-bold transition cursor-pointer"
          :class="mobileActiveSection === 'order' ? 'text-amber-400 bg-amber-500/10' : 'text-slate-400 hover:text-white'"
        >
          <span class="text-base">🧾</span>
          <span>Comanda</span>
          <span
            v-if="activeOrderItemsCount > 0"
            class="absolute top-1 right-5 rounded-full bg-amber-500 px-1.5 py-0.2 text-[10px] font-black text-slate-950"
          >
            {{ activeOrderItemsCount }}
          </span>
        </button>
      </nav>
    </div>

    <!-- Modal: PIN de Seguridad para Meseros -->
    <div v-if="showPinModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-xs p-4">
      <div class="w-full max-w-sm rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl text-center">
        <div class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-amber-500/20 text-amber-400 text-2xl mb-3">
          🔒
        </div>
        <h2 class="text-base font-bold text-white">Autorización Requerida</h2>
        <p class="text-xs text-slate-400 mt-1">Ingrese su código PIN táctil para ver el detalle de la cuenta.</p>

        <!-- PIN Display -->
        <div class="my-4 flex justify-center space-x-2">
          <div
            v-for="i in 4"
            :key="i"
            class="h-10 w-10 rounded-lg border flex items-center justify-center text-lg font-black"
            :class="enteredPin.length >= i ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-700 bg-slate-950 text-slate-600'"
          >
            {{ enteredPin.length >= i ? '●' : '' }}
          </div>
        </div>

        <div v-if="pinError" class="text-rose-400 text-xs mb-3 font-semibold">
          {{ pinError }}
        </div>

        <!-- Numeric Keypad -->
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="num in ['1','2','3','4','5','6','7','8','9']"
            :key="num"
            @click="appendPinDigit(num)"
            class="rounded-xl border border-slate-800 bg-slate-950 py-3 text-lg font-bold text-white hover:bg-slate-800 transition cursor-pointer"
          >
            {{ num }}
          </button>
          <button
            @click="enteredPin = ''"
            class="rounded-xl border border-slate-800 bg-slate-950 py-3 text-xs font-bold text-rose-400 hover:bg-slate-800 transition cursor-pointer"
          >
            C
          </button>
          <button
            @click="appendPinDigit('0')"
            class="rounded-xl border border-slate-800 bg-slate-950 py-3 text-lg font-bold text-white hover:bg-slate-800 transition cursor-pointer"
          >
            0
          </button>
          <button
            @click="backspacePin"
            class="rounded-xl border border-slate-800 bg-slate-950 py-3 text-xs font-bold text-slate-400 hover:bg-slate-800 transition cursor-pointer"
          >
            ⌫
          </button>
        </div>

        <div class="mt-4 flex space-x-2">
          <button
            @click="showPinModal = false; pendingTableToUnlock = null"
            class="flex-1 rounded-xl bg-slate-800 py-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-700 transition"
          >
            Cancelar
          </button>
          <button
            @click="verifyPin"
            class="flex-1 rounded-xl bg-amber-500 py-2.5 text-xs font-bold text-slate-950 hover:bg-amber-400 transition"
          >
            Validar PIN
          </button>
        </div>
      </div>
    </div>

    <!-- Modal: Abrir Mesa -->
    <div v-if="showOpenTableModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-xs p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl">
        <h2 class="text-lg font-bold text-white">Abrir {{ selectedTable?.identifier }}</h2>
        <p class="text-xs text-slate-400 mt-1">Capacidad máxima: {{ selectedTable?.capacity }} personas.</p>

        <div class="mt-4 space-y-4">
          <div>
            <label class="block text-xs font-semibold text-slate-300">Número de Comensales</label>
            <input
              v-model.number="openTableDiners"
              type="number"
              min="1"
              :max="selectedTable?.capacity || 10"
              class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-amber-500 focus:outline-none"
            />
          </div>

          <!-- Customer Search & Fast Registration -->
          <div class="border-t border-slate-800 pt-3">
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-semibold text-slate-300">Cliente (Asignación)</label>
              <button
                type="button"
                @click="isCreatingNewCustomer = !isCreatingNewCustomer"
                class="text-[11px] text-amber-400 hover:text-amber-300 font-semibold cursor-pointer"
              >
                {{ isCreatingNewCustomer ? '← Buscar existente' : '＋ Crear nuevo cliente' }}
              </button>
            </div>

            <!-- Existing Customer Search & Selection -->
            <div v-if="!isCreatingNewCustomer" class="space-y-2">
              <div v-if="selectedCustomerObject" class="flex items-center justify-between rounded-lg border border-amber-500/50 bg-amber-950/20 px-3 py-2 text-xs">
                <div>
                  <span class="font-bold text-white">{{ selectedCustomerObject.name }}</span>
                  <span class="text-amber-400 ml-2">({{ selectedCustomerObject.identification_number || 'S/N' }})</span>
                </div>
                <button
                  type="button"
                  @click="clearSelectedCustomer"
                  class="text-rose-400 hover:text-rose-300 text-xs font-bold cursor-pointer"
                >
                  ✕ Quitar
                </button>
              </div>

              <div v-else>
                <input
                  v-model="customerSearchQuery"
                  type="text"
                  placeholder="Buscar por nombre o cédula/RIF..."
                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
                />

                <div v-if="customerSearchQuery" class="mt-1 max-h-36 overflow-y-auto rounded-lg border border-slate-800 bg-slate-950 divide-y divide-slate-800/80">
                  <div
                    v-for="c in filteredCustomers"
                    :key="c.id"
                    @click="selectCustomerForTable(c)"
                    class="p-2 text-xs hover:bg-slate-800/60 cursor-pointer flex justify-between items-center transition"
                  >
                    <span class="font-semibold text-slate-200">{{ c.name }}</span>
                    <span class="text-[11px] text-amber-400 font-mono">{{ c.identification_number || 'S/N' }}</span>
                  </div>
                  <div v-if="filteredCustomers.length === 0" class="p-2.5 text-center text-xs text-slate-500">
                    No se encontró ningún cliente.
                    <button
                      type="button"
                      @click="isCreatingNewCustomer = true; newCustomerName = customerSearchQuery"
                      class="text-amber-400 underline block mx-auto mt-1 cursor-pointer font-bold"
                    >
                      Crear "{{ customerSearchQuery }}"
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- New Customer Inline Form -->
            <div v-else class="space-y-2 rounded-lg border border-amber-500/30 bg-slate-950/80 p-3 text-xs">
              <span class="font-bold text-amber-400 block mb-1">Registrar Nuevo Cliente</span>
              <div>
                <label class="block text-[11px] text-slate-400">Nombre o Razón Social *</label>
                <input
                  v-model="newCustomerName"
                  type="text"
                  placeholder="Ej: Juan Pérez o Inversiones XYZ"
                  class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-[11px] text-slate-400">Cédula o RIF *</label>
                <input
                  v-model="newCustomerIdentification"
                  type="text"
                  placeholder="Ej: V-12345678 o J-12345678-9"
                  class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-[11px] text-slate-400">Teléfono (Opcional)</label>
                <input
                  v-model="newCustomerPhone"
                  type="text"
                  placeholder="Ej: 0414-1234567"
                  class="mt-0.5 w-full rounded border border-slate-700 bg-slate-900 px-2 py-1.5 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div v-if="customerSaveError" class="text-rose-400 text-[11px] font-semibold">
                {{ customerSaveError }}
              </div>
              <button
                type="button"
                @click="quickCreateCustomer"
                :disabled="isSavingCustomer"
                class="w-full rounded bg-amber-500 hover:bg-amber-400 py-1.5 text-xs font-bold text-slate-950 cursor-pointer transition disabled:opacity-50"
              >
                {{ isSavingCustomer ? 'Guardando...' : '✓ Guardar y Seleccionar Cliente' }}
              </button>
            </div>
          </div>
        </div>

        <div class="mt-6 flex justify-end space-x-3">
          <button
            @click="showOpenTableModal = false; isCreatingNewCustomer = false"
            class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700 transition cursor-pointer"
          >
            Cancelar
          </button>
          <button
            @click="submitOpenTable"
            class="rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 transition cursor-pointer"
          >
            Abrir Comanda
          </button>
        </div>
      </div>
    </div>

    <!-- Modal: Modificadores y Cantidad -->
    <div v-if="showItemModifierModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-xs p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl">
        <h2 class="text-base font-bold text-white">Agregar: {{ selectedProductToAdd?.name }}</h2>
        <p class="text-xs text-amber-400 font-semibold mt-0.5">Bs. {{ selectedProductToAdd?.effective_price.toFixed(2) }} c/u</p>

        <div class="mt-4 space-y-4">
          <div>
            <label class="block text-xs font-semibold text-slate-300">Cantidad</label>
            <div class="flex items-center space-x-3 mt-1">
              <button
                @click="itemQuantity = Math.max(1, itemQuantity - 1)"
                class="h-9 w-9 rounded-lg bg-slate-800 text-lg font-bold text-white hover:bg-slate-700"
              >-</button>
              <span class="text-lg font-bold text-white w-8 text-center">{{ itemQuantity }}</span>
              <button
                @click="itemQuantity++"
                class="h-9 w-9 rounded-lg bg-slate-800 text-lg font-bold text-white hover:bg-slate-700"
              >+</button>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-300">Instrucciones de Cocina / Notas</label>
            <textarea
              v-model="itemNotes"
              rows="2"
              placeholder="Ej: Término medio, sin cebolla, salsa aparte..."
              class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-amber-500 focus:outline-none"
            ></textarea>
          </div>
        </div>

        <div class="mt-6 flex justify-end space-x-3">
          <button
            @click="showItemModifierModal = false"
            class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-300 hover:bg-slate-700 transition"
          >
            Cancelar
          </button>
          <button
            @click="confirmAddProduct"
            class="rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 transition"
          >
            Agregar a Comanda
          </button>
        </div>
      </div>
    </div>

    <!-- Modal: Módulo Operativo de Caja (Cash Management / Corte Z) -->
    <div v-if="showCashModal" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/80 backdrop-blur-xs p-0 sm:p-4">
      <div class="w-full max-w-2xl rounded-t-3xl sm:rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-6 shadow-2xl max-h-[92dvh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
          <div class="flex items-center space-x-2">
            <span class="text-2xl">💼</span>
            <div>
              <h2 class="text-base sm:text-lg font-bold text-white">Gestión Operativa de Caja</h2>
              <p class="text-xs text-slate-400">Control de Turnos, Arqueos, Movimientos y Corte Z</p>
            </div>
          </div>
          <button @click="showCashModal = false" class="text-slate-400 hover:text-white text-lg px-2">✕</button>
        </div>

        <!-- Navigation Tabs inside Cash Modal -->
        <div class="flex overflow-x-auto border-b border-slate-800 bg-slate-950 mt-4 rounded-xl p-1 gap-1">
          <button
            v-if="has_open_shift"
            @click="cashModalTab = 'summary'"
            class="flex-1 shrink-0 px-2.5 py-2 text-xs font-semibold rounded-lg transition"
            :class="cashModalTab === 'summary' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
          >
            📊 Resumen en Vivo
          </button>
          <button
            v-if="!has_open_shift"
            @click="cashModalTab = 'open'"
            class="flex-1 shrink-0 px-2.5 py-2 text-xs font-semibold rounded-lg transition"
            :class="cashModalTab === 'open' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
          >
            🔓 Apertura de Turno
          </button>
          <button
            v-if="has_open_shift"
            @click="cashModalTab = 'movement'"
            class="flex-1 shrink-0 px-2.5 py-2 text-xs font-semibold rounded-lg transition"
            :class="cashModalTab === 'movement' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
          >
            💸 Entradas / Salidas
          </button>
          <button
            v-if="has_open_shift"
            @click="cashModalTab = 'close'"
            class="flex-1 shrink-0 px-2.5 py-2 text-xs font-semibold rounded-lg transition"
            :class="cashModalTab === 'close' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
          >
            🔒 Cierre & Arqueo
          </button>
          <button
            v-if="shiftReportData"
            @click="cashModalTab = 'report'"
            class="flex-1 shrink-0 px-2.5 py-2 text-xs font-semibold rounded-lg transition"
            :class="cashModalTab === 'report' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
          >
            🧾 Corte Z
          </button>
        </div>

        <!-- Tab: Apertura de Caja -->
        <div v-if="cashModalTab === 'open'" class="mt-4 space-y-4">
          <div class="rounded-xl bg-amber-950/30 border border-amber-600/40 p-4 text-xs text-amber-200">
            No hay ningún turno de caja abierto en este momento. Ingrese el fondo inicial de efectivo para habilitar el cobro y las operaciones del restaurante.
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-300">Fondo Inicial en Efectivo (Bs.)</label>
            <input
              v-model.number="initialCashInput"
              type="number"
              min="0"
              step="10"
              class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-base font-bold text-white focus:border-amber-500 focus:outline-none"
            />
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-300">Notas / Observaciones de Apertura</label>
            <input
              v-model="openShiftNotes"
              type="text"
              placeholder="Fondo de caja turno matutino / cajero..."
              class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
            />
          </div>
          <button
            @click="submitOpenShift"
            class="w-full rounded-xl bg-emerald-500 py-3 text-xs font-bold text-slate-950 hover:bg-emerald-400 transition cursor-pointer"
          >
            Confirmar Apertura de Caja
          </button>
        </div>

        <!-- Tab: Resumen en Vivo -->
        <div v-if="cashModalTab === 'summary' && shiftReportData" class="mt-4 space-y-4">
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 sm:gap-3 text-center">
            <div class="rounded-xl border border-slate-800 bg-slate-950 p-3">
              <span class="text-[10px] text-slate-400 uppercase block font-semibold">Fondo Inicial</span>
              <span class="text-sm font-black text-white">Bs. {{ shiftReportData.initial_amount?.toFixed(2) }}</span>
            </div>
            <div class="rounded-xl border border-slate-800 bg-slate-950 p-3">
              <span class="text-[10px] text-slate-400 uppercase block font-semibold">Ventas Efectivo</span>
              <span class="text-sm font-black text-emerald-400">+ Bs. {{ shiftReportData.cash_sales?.toFixed(2) }}</span>
            </div>
            <div class="rounded-xl border border-slate-800 bg-slate-950 p-3">
              <span class="text-[10px] text-slate-400 uppercase block font-semibold">Mov. Manuales</span>
              <span class="text-sm font-black text-sky-400">
                +{{ shiftReportData.manual_entries?.toFixed(2) }} / -{{ shiftReportData.manual_exits?.toFixed(2) }}
              </span>
            </div>
            <div class="rounded-xl border border-amber-600/60 bg-amber-950/20 p-3">
              <span class="text-[10px] text-amber-300 uppercase block font-semibold">Saldo Esperado</span>
              <span class="text-sm font-black text-amber-400">Bs. {{ shiftReportData.expected_cash?.toFixed(2) }}</span>
            </div>
          </div>

          <!-- Total Facturación del Turno -->
          <div class="rounded-xl border border-slate-800 bg-slate-950 p-4">
            <h3 class="text-xs font-bold uppercase text-slate-300 mb-2">Desglose de Cobros por Método</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
              <div v-for="(info, method) in shiftReportData.financials?.by_method" :key="method" class="flex justify-between border-b border-slate-900 pb-1">
                <span class="text-slate-400 capitalize">{{ method.replace('_', ' ') }}:</span>
                <span class="font-bold text-white">Bs. {{ info.total?.toFixed(2) }} ({{ info.count }} fac)</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Tab: Registro de Movimiento Manual (Entrada / Salida) -->
        <div v-if="cashModalTab === 'movement'" class="mt-4 space-y-4">
          <div class="grid grid-cols-2 gap-2">
            <button
              @click="movementType = 'in'"
              class="rounded-xl border p-3 text-xs font-bold transition"
              :class="movementType === 'in' ? 'border-emerald-500 bg-emerald-950/40 text-emerald-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
            >
              📥 Entrada de Efectivo (Ingreso)
            </button>
            <button
              @click="movementType = 'out'"
              class="rounded-xl border p-3 text-xs font-bold transition"
              :class="movementType === 'out' ? 'border-rose-500 bg-rose-950/40 text-rose-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
            >
              📤 Salida de Efectivo (Egreso)
            </button>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-300">Monto (Bs.)</label>
            <input
              v-model.number="movementAmount"
              type="number"
              min="0.5"
              step="1"
              class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-base font-bold text-white focus:border-amber-500 focus:outline-none"
            />
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-300">Motivo / Justificación *</label>
            <input
              v-model="movementReason"
              type="text"
              required
              placeholder="Ej: Pago urgente a proveedor de hielo, reposición de sencillo..."
              class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
            />
          </div>
          <button
            @click="submitCashMovement"
            class="w-full rounded-xl bg-amber-500 py-3 text-xs font-bold text-slate-950 hover:bg-amber-400 transition cursor-pointer"
          >
            Registrar Movimiento en Caja
          </button>
        </div>

        <!-- Tab: Cierre & Arqueo -->
        <div v-if="cashModalTab === 'close'" class="mt-4 space-y-4">
          <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 space-y-2">
            <div class="flex justify-between text-xs text-slate-400">
              <span>Saldo Teórico Esperado en Caja:</span>
              <span class="font-bold text-amber-400">Bs. {{ (shiftReportData?.expected_cash || 0).toFixed(2) }}</span>
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-300">Conteo Real de Efectivo en Caja (Arqueo Físico) *</label>
              <input
                v-model.number="countedClosingCash"
                type="number"
                min="0"
                step="0.5"
                class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-900 px-4 py-2.5 text-lg font-black text-white focus:border-amber-500 focus:outline-none"
              />
            </div>

            <!-- Difference calculation -->
            <div class="pt-2 border-t border-slate-800 flex justify-between items-center text-xs">
              <span class="font-semibold text-slate-300">Diferencia / Descuadre:</span>
              <span
                class="font-black text-sm px-2 py-0.5 rounded"
                :class="{
                  'bg-emerald-950 text-emerald-400': Math.abs(countedClosingCash - (shiftReportData?.expected_cash || 0)) < 0.01,
                  'bg-blue-950 text-blue-400': countedClosingCash > (shiftReportData?.expected_cash || 0) + 0.01,
                  'bg-rose-950 text-rose-400': countedClosingCash < (shiftReportData?.expected_cash || 0) - 0.01,
                }"
              >
                {{ countedClosingCash - (shiftReportData?.expected_cash || 0) >= 0 ? '+' : '' }}
                Bs. {{ (countedClosingCash - (shiftReportData?.expected_cash || 0)).toFixed(2) }}
                ({{ Math.abs(countedClosingCash - (shiftReportData?.expected_cash || 0)) < 0.01 ? 'Cuadrado' : countedClosingCash > (shiftReportData?.expected_cash || 0) ? 'Sobrante' : 'Faltante' }})
              </span>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-300">Observaciones Finales del Cajero</label>
            <textarea
              v-model="closeShiftNotes"
              rows="2"
              placeholder="Arqueo verificado, turno sin novedades..."
              class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
            ></textarea>
          </div>

          <button
            @click="submitCloseShift"
            class="w-full rounded-xl bg-rose-600 py-3 text-xs font-bold text-white hover:bg-rose-500 transition cursor-pointer shadow-lg shadow-rose-600/20"
          >
            Finalizar Turno y Generar Corte Z
          </button>
        </div>

        <!-- Tab: Reporte Corte Z -->
        <div v-if="cashModalTab === 'report' && shiftReportData" class="mt-4 space-y-3 font-mono text-xs bg-slate-950 p-4 rounded-xl border border-slate-800">
          <div class="text-center border-b border-slate-800 pb-2">
            <h3 class="font-bold text-white text-sm">RESTAURANTE PRO - CORTE Z / CIERRE</h3>
            <p class="text-[10px] text-slate-400">Turno #{{ shiftReportData.shift_id }} | Cajero: {{ shiftReportData.cashier_name }}</p>
            <p class="text-[10px] text-slate-500">Cierre: {{ shiftReportData.closed_at || 'En curso' }}</p>
          </div>

          <div class="space-y-1">
            <div class="flex justify-between">
              <span>Fondo Inicial:</span>
              <span>Bs. {{ shiftReportData.initial_amount?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-emerald-400">
              <span>Ventas en Efectivo:</span>
              <span>+Bs. {{ shiftReportData.cash_sales?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-sky-400">
              <span>Entradas Manuales:</span>
              <span>+Bs. {{ shiftReportData.manual_entries?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-amber-400">
              <span>Salidas Manuales:</span>
              <span>-Bs. {{ shiftReportData.manual_exits?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between font-bold border-t border-slate-800 pt-1 text-white">
              <span>Total Esperado en Efectivo:</span>
              <span>Bs. {{ shiftReportData.expected_cash?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between font-bold text-amber-300">
              <span>Efectivo Real Contado:</span>
              <span>Bs. {{ (shiftReportData.actual_cash || shiftReportData.expected_cash)?.toFixed(2) }}</span>
            </div>
            <div class="flex justify-between font-bold" :class="shiftReportData.difference >= 0 ? 'text-emerald-400' : 'text-rose-400'">
              <span>Descuadre / Diferencia:</span>
              <span>Bs. {{ shiftReportData.difference?.toFixed(2) }}</span>
            </div>
          </div>

          <div class="border-t border-slate-800 pt-2 text-[11px]">
            <span class="block font-bold text-slate-300 mb-1">TOTAL FACTURADO: Bs. {{ shiftReportData.financials?.gross_sales?.toFixed(2) }} ({{ shiftReportData.financials?.total_invoices }} facturas)</span>
          </div>

          <button
            onclick="window.print()"
            class="w-full mt-2 rounded-lg bg-slate-800 py-2 text-xs font-bold text-slate-200 hover:bg-slate-700 transition"
          >
            🖨️ Imprimir Ticket Corte Z
          </button>
        </div>
      </div>
    </div>

    <!-- Modal: Cobro y Facturación Fiscal (Multi-moneda y Métodos Extendidos) -->
    <div v-if="showPaymentModal" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/80 backdrop-blur-xs p-0 sm:p-4">
      <div class="w-full max-w-xl rounded-t-3xl sm:rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-6 shadow-2xl overflow-y-auto max-h-[92dvh]">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
          <div>
            <h2 class="text-base sm:text-lg font-bold text-white">Facturación y Cobro Fiscal</h2>
            <p class="text-xs text-slate-400">{{ activeTable?.identifier }} - {{ activeOrder?.code }}</p>
          </div>
          <div class="text-right">
            <span class="text-xs text-slate-400">Total a Pagar</span>
            <span class="block text-xl sm:text-2xl font-black text-amber-400">Bs. {{ activeOrder?.total.toFixed(2) }}</span>
            <span class="block text-[11px] font-semibold text-emerald-400">
              ≈ ${{ activeOrderTotalUsd.toFixed(2) }} USD | €{{ activeOrderTotalEur.toFixed(2) }} EUR
            </span>
          </div>
        </div>

        <div class="mt-4 space-y-4">
          <!-- Datos Fiscales Obligatorios del Cliente -->
          <div class="rounded-xl bg-slate-950 p-3.5 sm:p-4 border border-slate-800 space-y-3">
            <div class="flex items-center justify-between">
              <span class="block text-xs font-bold text-amber-400 uppercase tracking-wide">
                📋 Datos Fiscales del Adquiriente (SENIAT Venezuela)
              </span>
              <span class="text-[10px] font-mono text-slate-400">Providencia 0071</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-[11px] font-semibold text-slate-300">Nombre / Razón Social *</label>
                <input
                  v-model="customerName"
                  type="text"
                  required
                  placeholder="Juan Pérez / Empresa C.A."
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-300">Cédula / RIF / Pasaporte *</label>
                <input
                  v-model="customerIdentification"
                  type="text"
                  required
                  placeholder="V-12345678 / J-12345678-0"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-300">Domicilio Fiscal / Dirección</label>
                <input
                  v-model="customerAddress"
                  type="text"
                  placeholder="Caracas, Distrito Capital"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-300">Teléfono de Contacto</label>
                <input
                  v-model="customerPhone"
                  type="text"
                  placeholder="0414-0000000"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
            </div>

            <!-- Resumen Tributario Venezolano (Base Imponible, Exento, IVA Incluido e IGTF) -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2 border-t border-slate-800/80 text-[11px]">
              <div class="rounded-lg bg-slate-900/90 px-2.5 py-1.5 border border-slate-800">
                <span class="text-slate-400 block text-[10px]">Exento (E 0%)</span>
                <span class="font-bold text-slate-200 font-mono">Bs. {{ activeOrderExemptAmount.toFixed(2) }}</span>
              </div>
              <div class="rounded-lg bg-slate-900/90 px-2.5 py-1.5 border border-slate-800">
                <span class="text-slate-400 block text-[10px]">Base sin IVA (G/R)</span>
                <span class="font-bold text-slate-200 font-mono">Bs. {{ activeOrderTaxableBase.toFixed(2) }}</span>
              </div>
              <div class="rounded-lg bg-slate-900/90 px-2.5 py-1.5 border border-slate-800">
                <span class="text-slate-400 block text-[10px]">Del Total es IVA</span>
                <span class="font-bold text-amber-300 font-mono">Bs. {{ (activeOrder?.tax || 0).toFixed(2) }}</span>
              </div>
              <div class="rounded-lg bg-slate-900/90 px-2.5 py-1.5 border border-slate-800">
                <span class="text-slate-400 block text-[10px]">IGTF Divisas (3%)</span>
                <span class="font-bold font-mono" :class="activeOrderIgtfAmount > 0 ? 'text-emerald-400' : 'text-slate-400'">
                  Bs. {{ activeOrderIgtfAmount.toFixed(2) }}
                </span>
              </div>
            </div>
          </div>

          <!-- Selector: Modo de Pago (Pago Único vs Múltiples Métodos) -->
          <div class="flex rounded-xl bg-slate-950 p-1 border border-slate-800">
            <button
              type="button"
              @click="paymentMode = 'single'"
              class="flex-1 rounded-lg py-2 text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer"
              :class="paymentMode === 'single' ? 'bg-amber-500 text-slate-950 shadow-md' : 'text-slate-400 hover:text-white'"
            >
              <span>💳 Pago Único</span>
            </button>
            <button
              type="button"
              @click="paymentMode = 'split'"
              class="flex-1 rounded-lg py-2 text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer"
              :class="paymentMode === 'split' ? 'bg-emerald-500 text-slate-950 shadow-md' : 'text-slate-400 hover:text-white'"
            >
              <span>🔀 Múltiples Métodos</span>
              <span class="rounded bg-black/25 px-1.5 py-0.5 text-[9px] uppercase font-black tracking-wider">Pago Mixto</span>
            </button>
          </div>

          <!-- MODO 1: Pago Único -->
          <div v-if="paymentMode === 'single'" class="space-y-4">
            <!-- Extended Payment Methods -->
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-2">Método de Pago Seleccionado</label>
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <button
                  type="button"
                  @click="paymentMethod = 'cash'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'cash' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  💵 Efectivo Bs.
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'cash_usd'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'cash_usd' ? 'border-emerald-500 bg-emerald-500/20 text-emerald-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  💵 Efectivo USD
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'cash_eur'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'cash_eur' ? 'border-blue-500 bg-blue-500/20 text-blue-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  💶 Efectivo EUR
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'card'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'card' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  💳 Tarjeta
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'pago_movil'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'pago_movil' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  📲 Pago Móvil
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'cashea'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'cashea' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  🛍️ Cashea
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'binance_pay'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'binance_pay' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  🪙 Binance Pay
                </button>
                <button
                  type="button"
                  @click="paymentMethod = 'transfer'"
                  class="rounded-xl border p-2.5 text-center font-bold transition cursor-pointer"
                  :class="paymentMethod === 'transfer' ? 'border-amber-500 bg-amber-500/20 text-amber-300' : 'border-slate-800 bg-slate-950 text-slate-400'"
                >
                  🏦 Transferencia
                </button>
              </div>
            </div>

            <!-- Cash Received Calculator (VES) -->
            <div v-if="paymentMethod === 'cash'" class="space-y-3 rounded-xl bg-slate-950 p-4 border border-slate-800">
              <div>
                <label class="block text-xs font-semibold text-slate-300">Monto Recibido en Bolívares (Bs.)</label>
                <input
                  v-model.number="receivedAmount"
                  type="number"
                  step="0.5"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-amber-500 focus:outline-none"
                />
              </div>
              <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                <span class="text-xs font-semibold text-slate-400">Vuelto / Cambio en Bolívares:</span>
                <span class="text-xl font-black text-emerald-400">Bs. {{ cashChange.toFixed(2) }}</span>
              </div>
            </div>

            <!-- Cash Received Calculator (USD) -->
            <div v-if="paymentMethod === 'cash_usd'" class="space-y-3 rounded-xl bg-slate-950 p-4 border border-emerald-800/60">
              <div class="flex justify-between text-xs text-emerald-300">
                <span>Total en USD (Tasa {{ usdRate.toFixed(2) }} Bs.):</span>
                <span class="font-bold">${{ activeOrderTotalUsd.toFixed(2) }} USD</span>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300">Monto Recibido en Billetes USD ($)</label>
                <input
                  v-model.number="receivedUsd"
                  type="number"
                  step="1"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-emerald-500 focus:outline-none"
                />
              </div>
              <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                <span class="text-xs font-semibold text-slate-400">Vuelto / Cambio Estimado:</span>
                <div class="text-right">
                  <span class="text-lg font-black text-emerald-400 block">${{ Math.max(0, (receivedUsd - activeOrderTotalUsd)).toFixed(2) }} USD</span>
                  <span class="text-xs text-slate-400">(o Bs. {{ cashChange.toFixed(2) }})</span>
                </div>
              </div>
            </div>

            <!-- Cash Received Calculator (EUR) -->
            <div v-if="paymentMethod === 'cash_eur'" class="space-y-3 rounded-xl bg-slate-950 p-4 border border-blue-800/60">
              <div class="flex justify-between text-xs text-blue-300">
                <span>Total en EUR (Tasa {{ eurRate.toFixed(2) }} Bs.):</span>
                <span class="font-bold">€{{ activeOrderTotalEur.toFixed(2) }} EUR</span>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300">Monto Recibido en Billetes EUR (€)</label>
                <input
                  v-model.number="receivedEur"
                  type="number"
                  step="1"
                  class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-lg font-bold text-white focus:border-blue-500 focus:outline-none"
                />
              </div>
              <div class="flex items-center justify-between pt-2 border-t border-slate-800">
                <span class="text-xs font-semibold text-slate-400">Vuelto / Cambio Estimado:</span>
                <div class="text-right">
                  <span class="text-lg font-black text-blue-400 block">€{{ Math.max(0, (receivedEur - activeOrderTotalEur)).toFixed(2) }} EUR</span>
                  <span class="text-xs text-slate-400">(o Bs. {{ cashChange.toFixed(2) }})</span>
                </div>
              </div>
            </div>

            <!-- Non-Cash Operation Reference Input (Mandatory) -->
            <div v-if="isNonCashMethod" class="space-y-2 rounded-xl bg-slate-950 p-4 border border-amber-600/50">
              <label class="block text-xs font-semibold text-amber-300">
                ID de Operación / Folio de Referencia Bancaria / TXID *
              </label>
              <input
                v-model="operationReference"
                type="text"
                required
                placeholder="Ej: Ref 884920, Auth 5932, Binance TXID..."
                class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm font-mono text-white focus:border-amber-500 focus:outline-none"
              />
              <p class="text-[10px] text-slate-400">Este comprobante es estrictamente obligatorio para conciliar la transacción contable.</p>
            </div>
          </div>

          <!-- MODO 2: Múltiples Métodos de Pago (Pago Mixto) -->
          <div v-else class="space-y-3.5">
            <!-- Balance & Status Bar -->
            <div
              class="rounded-xl border p-3.5 bg-slate-950 space-y-2 transition"
              :class="Math.abs(splitRemaining) <= 0.02
                ? 'border-emerald-500/50 bg-emerald-950/20'
                : (splitRemaining > 0.02 ? 'border-amber-500/50 bg-amber-950/15' : 'border-rose-500/50 bg-rose-950/15')"
            >
              <div class="flex items-center justify-between text-xs">
                <span class="text-slate-400 font-semibold">Total a Cubrir:</span>
                <span class="font-bold text-white">Bs. {{ activeOrder?.total.toFixed(2) }}</span>
              </div>
              <div class="flex items-center justify-between text-xs">
                <span class="text-slate-400 font-semibold">Total Asignado en Métodos:</span>
                <span class="font-bold text-slate-200">Bs. {{ totalSplitAllocated.toFixed(2) }}</span>
              </div>
              <div class="flex items-center justify-between border-t border-slate-800/80 pt-2 text-xs">
                <span
                  class="font-bold"
                  :class="Math.abs(splitRemaining) <= 0.02 ? 'text-emerald-400' : (splitRemaining > 0.02 ? 'text-amber-400' : 'text-rose-400')"
                >
                  {{ Math.abs(splitRemaining) <= 0.02 ? '✓ Monto Cubierto al 100%' : (splitRemaining > 0.02 ? 'Falta por Asignar:' : 'Monto Excedido:') }}
                </span>
                <span
                  class="font-black text-sm"
                  :class="Math.abs(splitRemaining) <= 0.02 ? 'text-emerald-400' : (splitRemaining > 0.02 ? 'text-amber-400' : 'text-rose-400')"
                >
                  Bs. {{ Math.abs(splitRemaining).toFixed(2) }}
                </span>
              </div>
              <div v-if="splitTotalChange > 0" class="flex items-center justify-between border-t border-slate-800/80 pt-2 text-xs text-emerald-400">
                <span class="font-semibold">Vuelto / Cambio Total Estimado:</span>
                <span class="font-bold">Bs. {{ splitTotalChange.toFixed(2) }}</span>
              </div>
            </div>

            <!-- List of Payment Lines -->
            <div class="space-y-3">
              <div
                v-for="(line, idx) in splitPayments"
                :key="line.id"
                class="rounded-xl border border-slate-800 bg-slate-950 p-3 sm:p-4 space-y-3 relative shadow-inner"
              >
                <div class="flex items-center justify-between border-b border-slate-800/80 pb-2">
                  <div class="flex items-center gap-2">
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-slate-800 text-[10px] font-bold text-slate-300">
                      {{ idx + 1 }}
                    </span>
                    <span class="text-xs font-bold text-slate-200">Método #{{ idx + 1 }}</span>
                  </div>
                  <div class="flex items-center gap-1.5">
                    <button
                      v-if="splitRemaining > 0.02"
                      type="button"
                      @click="autoFillRemaining(line)"
                      class="rounded bg-amber-500/20 border border-amber-500/40 px-2 py-0.5 text-[10px] font-bold text-amber-300 hover:bg-amber-500/30 transition cursor-pointer"
                    >
                      Asignar Restante
                    </button>
                    <button
                      v-if="splitPayments.length > 1"
                      type="button"
                      @click="removeSplitPaymentLine(idx)"
                      title="Eliminar método"
                      class="rounded bg-rose-500/20 border border-rose-500/40 px-2 py-0.5 text-[10px] font-bold text-rose-300 hover:bg-rose-500/30 transition cursor-pointer"
                    >
                      ✕ Quitar
                    </button>
                  </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <!-- Method selection -->
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Método de Pago *</label>
                    <select
                      v-model="line.method"
                      @change="onSplitMethodChange(line)"
                      class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs text-white focus:border-emerald-500 focus:outline-none"
                    >
                      <option v-for="m in availablePaymentMethods" :key="m.key" :value="m.key">
                        {{ m.icon }} {{ m.label }}
                      </option>
                    </select>
                  </div>

                  <!-- Amount in VES -->
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Monto en Bolívares (Bs.) *</label>
                    <input
                      v-model.number="line.amount"
                      type="number"
                      step="0.01"
                      min="0"
                      required
                      placeholder="0.00"
                      @input="line.received_amount = line.amount; onSplitMethodChange(line)"
                      class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs font-bold text-white focus:border-emerald-500 focus:outline-none"
                    />
                  </div>
                </div>

                <!-- Foreign currency details for USD -->
                <div v-if="line.method === 'cash_usd'" class="rounded-lg bg-emerald-950/20 border border-emerald-800/40 p-2.5 space-y-2">
                  <div class="flex items-center justify-between text-[11px] text-emerald-300">
                    <span>Equivalente en USD (Tasa {{ usdRate.toFixed(2) }} Bs.):</span>
                    <span class="font-bold font-mono">${{ ((line.amount || 0) / usdRate).toFixed(2) }} USD</span>
                  </div>
                  <div>
                    <label class="block text-[10px] font-semibold text-emerald-300 mb-1">Monto Entregado en Billetes USD ($)</label>
                    <input
                      v-model.number="line.foreign_amount"
                      type="number"
                      step="1"
                      min="0"
                      placeholder="Ej: 5, 10, 20..."
                      @input="onSplitForeignChange(line)"
                      class="w-full rounded border border-emerald-700/60 bg-slate-900 px-2.5 py-1 text-xs font-bold text-white focus:border-emerald-500 focus:outline-none"
                    />
                  </div>
                </div>

                <!-- Foreign currency details for EUR -->
                <div v-if="line.method === 'cash_eur'" class="rounded-lg bg-blue-950/20 border border-blue-800/40 p-2.5 space-y-2">
                  <div class="flex items-center justify-between text-[11px] text-blue-300">
                    <span>Equivalente en EUR (Tasa {{ eurRate.toFixed(2) }} Bs.):</span>
                    <span class="font-bold font-mono">€{{ ((line.amount || 0) / eurRate).toFixed(2) }} EUR</span>
                  </div>
                  <div>
                    <label class="block text-[10px] font-semibold text-blue-300 mb-1">Monto Entregado en Billetes EUR (€)</label>
                    <input
                      v-model.number="line.foreign_amount"
                      type="number"
                      step="1"
                      min="0"
                      placeholder="Ej: 5, 10, 20..."
                      @input="onSplitForeignChange(line)"
                      class="w-full rounded border border-blue-700/60 bg-slate-900 px-2.5 py-1 text-xs font-bold text-white focus:border-blue-500 focus:outline-none"
                    />
                  </div>
                </div>

                <!-- Cash in VES: Received amount for change calculation -->
                <div v-if="line.method === 'cash'" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 border-t border-slate-800/60">
                  <div>
                    <label class="block text-[10px] font-semibold text-slate-300 mb-1">Billetes Recibidos Bs. (Opcional)</label>
                    <input
                      v-model.number="line.received_amount"
                      type="number"
                      step="0.5"
                      min="0"
                      placeholder="Monto recibido"
                      class="w-full rounded border border-slate-700 bg-slate-900 px-2.5 py-1 text-xs text-white focus:border-emerald-500 focus:outline-none"
                    />
                  </div>
                  <div class="flex flex-col justify-end text-right">
                    <span class="text-[10px] text-slate-400">Vuelto en esta línea:</span>
                    <span class="text-xs font-bold text-emerald-400">
                      Bs. {{ Math.max(0, (Number(line.received_amount) || 0) - (Number(line.amount) || 0)).toFixed(2) }}
                    </span>
                  </div>
                </div>

                <!-- Non-cash: Reference is mandatory -->
                <div v-if="!['cash', 'cash_usd', 'cash_eur'].includes(line.method)" class="pt-1 border-t border-slate-800/60">
                  <label class="block text-[11px] font-semibold text-amber-300 mb-1">
                    ID de Operación / Referencia Bancaria / TXID *
                  </label>
                  <input
                    v-model="line.reference"
                    type="text"
                    required
                    placeholder="Ej: Ref 482910, Auth 9921, TXID..."
                    class="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs font-mono text-white focus:border-amber-500 focus:outline-none"
                  />
                </div>
              </div>
            </div>

            <!-- Add Line Button -->
            <button
              type="button"
              @click="addSplitPaymentLine"
              class="w-full rounded-xl border border-dashed border-slate-700 hover:border-emerald-500 bg-slate-950/60 hover:bg-emerald-500/10 py-2.5 text-xs font-bold text-slate-300 hover:text-emerald-300 transition cursor-pointer flex items-center justify-center gap-1.5"
            >
              <span>➕ Agregar Otro Método de Pago</span>
            </button>
          </div>
        </div>

        <div class="mt-6 flex justify-end space-x-3">
          <button
            @click="showPaymentModal = false"
            class="rounded-xl bg-slate-800 px-4 py-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-700 transition"
          >
            Cancelar
          </button>
          <button
            @click="submitPayment"
            class="rounded-xl bg-emerald-500 px-5 py-2.5 text-xs font-bold text-slate-950 hover:bg-emerald-400 transition cursor-pointer"
          >
            Confirmar y Facturar
          </button>
        </div>
      </div>
    </div>

    <!-- Modal: Automatic Print Preview (PDF) -->
    <div v-if="showPrintModal && activePrintDocument" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/80 backdrop-blur-xs p-0 sm:p-4">
      <div class="w-full max-w-2xl rounded-t-3xl sm:rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-6 shadow-2xl flex flex-col max-h-[92dvh]">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-base sm:text-lg font-bold text-white">
                🖨️ {{ activePrintDocument.type === 'invoice' ? 'Factura Fiscal Emitida' : 'Precuenta Generada' }}
              </span>
              <span class="rounded bg-amber-500/20 border border-amber-500/50 px-2 py-0.5 text-[11px] font-bold uppercase text-amber-300">
                Método: {{ activePrintDocument.method.toUpperCase() }}
              </span>
            </div>
            <p class="text-xs text-slate-400 mt-0.5">
              Documento Nro: <span class="font-mono text-slate-200">{{ activePrintDocument.code }}</span>
            </p>
          </div>
          <button
            @click="showPrintModal = false"
            class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-bold text-slate-300 hover:bg-slate-700 cursor-pointer"
          >
            ✕
          </button>
        </div>

        <div class="mt-4 flex-1 overflow-hidden rounded-xl border border-slate-800 bg-slate-950">
          <iframe
            v-if="activePrintDocument.method === 'pdf'"
            :src="activePrintDocument.url"
            class="w-full h-[55dvh] sm:h-[65vh] bg-white"
            title="Vista previa de impresión PDF"
          />
        </div>

        <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2 border-t border-slate-800">
          <span class="text-[11px] text-slate-400">
            Impresión generada automáticamente según el método configurado ({{ activePrintDocument.method.toUpperCase() }}).
          </span>
          <div class="flex items-center justify-end gap-2">
            <a
              :href="activePrintDocument.url"
              target="_blank"
              rel="noopener noreferrer"
              class="rounded-xl bg-blue-600 hover:bg-blue-500 px-4 py-2 text-xs font-bold text-white transition shadow"
            >
              📄 Abrir / Imprimir PDF
            </a>
            <button
              @click="showPrintModal = false"
              class="rounded-xl bg-slate-800 hover:bg-slate-700 px-4 py-2 text-xs font-semibold text-slate-300 transition cursor-pointer"
            >
              Cerrar
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
