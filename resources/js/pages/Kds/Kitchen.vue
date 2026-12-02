<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { router, usePoll } from '@inertiajs/vue3'

interface KdsItem {
  id: number
  name: string
  quantity: number
  modifiers: Record<string, any> | null
  kds_status: 'pending' | 'in_preparation' | 'ready' | 'delivered'
  sent_at: string | null
}

interface KdsOrder {
  id: number
  code: string
  table: string
  area: string
  waiter: string
  opened_at: string
  elapsed_minutes: number
  items: KdsItem[]
}

const props = defineProps<{
  station: string
  orders: KdsOrder[]
}>()

// Auto-poll every 4 seconds to sync live kitchen orders
usePoll(4000)

// Clock
const currentTime = ref(new Date().toLocaleTimeString())
let timerInterval: any = null

onMounted(() => {
  timerInterval = setInterval(() => {
    currentTime.value = new Date().toLocaleTimeString()
  }, 1000)
})

onUnmounted(() => {
  if (timerInterval) clearInterval(timerInterval)
})

// Audio chime alert when new orders arrive
const soundEnabled = ref(false)
const previousCount = ref(props.orders.length)

const playChime = () => {
  if (!soundEnabled.value) return
  try {
    const audioCtx = new (window.AudioContext || (window as any).webkitAudioContext)()
    const osc = audioCtx.createOscillator()
    const gain = audioCtx.createGain()
    osc.type = 'sine'
    osc.frequency.setValueAtTime(587.33, audioCtx.currentTime) // D5
    osc.frequency.setValueAtTime(880, audioCtx.currentTime + 0.15) // A5
    gain.gain.setValueAtTime(0.2, audioCtx.currentTime)
    gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.6)
    osc.connect(gain)
    gain.connect(audioCtx.destination)
    osc.start()
    osc.stop(audioCtx.currentTime + 0.6)
  } catch (e) {
    console.error('Audio chime error:', e)
  }
}

watch(
  () => props.orders.length,
  (newCount, oldCount) => {
    if (newCount > (oldCount || 0)) {
      playChime()
    }
    previousCount.value = newCount
  }
)

// SLA calculation
const getSlaClass = (minutes: number) => {
  if (minutes >= 20) {
    return {
      border: 'border-red-500 shadow-red-950/40 shadow-lg ring-1 ring-red-500/50',
      headerBg: 'bg-gradient-to-r from-red-950/90 to-red-900/60 text-red-200 border-b border-red-800/60',
      badge: 'bg-red-500/20 text-red-400 border border-red-500/40 animate-pulse',
      status: 'CRÍTICO (>20m)',
    }
  }
  if (minutes >= 10) {
    return {
      border: 'border-amber-500/80 shadow-amber-950/30 shadow-md ring-1 ring-amber-500/30',
      headerBg: 'bg-gradient-to-r from-amber-950/90 to-amber-900/50 text-amber-200 border-b border-amber-800/60',
      badge: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
      status: 'DEMORADO',
    }
  }
  return {
    border: 'border-emerald-600/60 shadow-emerald-950/20 shadow-md ring-1 ring-emerald-500/20',
    headerBg: 'bg-gradient-to-r from-emerald-950/90 to-emerald-900/50 text-emerald-200 border-b border-emerald-800/60',
    badge: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
    status: 'A TIEMPO',
  }
}

// Stats & Filters
const activeFilter = ref<'all' | 'in_preparation' | 'urgent'>('all')

const criticalOrdersCount = computed(() => {
  return props.orders.filter((o) => o.elapsed_minutes >= 20).length
})

const delayedOrdersCount = computed(() => {
  return props.orders.filter((o) => o.elapsed_minutes >= 10 && o.elapsed_minutes < 20).length
})

const inPrepOrdersCount = computed(() => {
  return props.orders.filter((o) => o.items.some((i) => i.kds_status === 'in_preparation')).length
})

const filteredOrders = computed(() => {
  if (activeFilter.value === 'urgent') {
    return props.orders.filter((o) => o.elapsed_minutes >= 10)
  }
  if (activeFilter.value === 'in_preparation') {
    return props.orders.filter((o) => o.items.some((i) => i.kds_status === 'in_preparation'))
  }
  return props.orders
})

const getOrderProgress = (order: KdsOrder) => {
  if (!order.items.length) return 0
  const readyCount = order.items.filter((i) => i.kds_status === 'ready').length
  return Math.round((readyCount / order.items.length) * 100)
}

// Item status toggle
const toggleItemStatus = (item: KdsItem) => {
  let nextStatus = 'in_preparation'
  if (item.kds_status === 'pending') nextStatus = 'in_preparation'
  else if (item.kds_status === 'in_preparation') nextStatus = 'ready'
  else if (item.kds_status === 'ready') nextStatus = 'in_preparation'

  router.patch(`/kds/items/${item.id}/status`, { status: nextStatus }, { preserveScroll: true })
}

// Bump whole order ticket
const bumpOrder = (orderId: number) => {
  router.post(`/kds/orders/${orderId}/bump/${props.station}`, {}, { preserveScroll: true })
}

// Fullscreen toggle
const isFullscreen = ref(false)
const toggleFullscreen = () => {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen().catch((err) => console.error(err))
    isFullscreen.value = true
  } else {
    if (document.exitFullscreen) {
      document.exitFullscreen()
      isFullscreen.value = false
    }
  }
}
</script>

<template>
  <div class="min-h-dvh bg-zinc-950 text-zinc-100 flex flex-col font-sans select-none antialiased">
    <!-- Responsive Top Bar (Phone, Tablet & Wall Monitor) -->
    <header class="bg-zinc-900/95 backdrop-blur-md border-b border-zinc-800 px-3 sm:px-6 py-2.5 sm:py-3.5 sticky top-0 z-40 shadow-lg">
      <div class="flex flex-wrap items-center justify-between gap-2.5 sm:gap-4">
        <!-- Title & Station Badge -->
        <div class="flex items-center gap-2.5 sm:gap-3.5 min-w-0">
          <div class="w-9 h-9 sm:w-11 sm:h-11 shrink-0 rounded-xl bg-gradient-to-br from-orange-500/30 to-amber-600/20 border border-orange-500/40 flex items-center justify-center text-orange-400 font-black text-lg sm:text-xl shadow-inner">
            🍳
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <h1 class="text-base sm:text-xl font-black tracking-wide uppercase text-white truncate">KDS Cocina Caliente</h1>
              <span class="hidden sm:inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-orange-500/20 text-orange-300 border border-orange-500/30">
                Estación Cocina
              </span>
            </div>
            <div class="flex items-center gap-2 text-[11px] text-zinc-400">
              <span class="truncate">Comandas en tiempo real</span>
              <span class="sm:hidden font-mono text-emerald-400 font-bold">• {{ currentTime }}</span>
            </div>
          </div>
        </div>

        <!-- Station Navigation & Actions -->
        <div class="flex items-center gap-1.5 sm:gap-2.5">
          <!-- Live Clock (Tablet & Desktop) -->
          <div class="hidden sm:flex flex-col items-end mr-1">
            <span class="text-sm sm:text-base font-mono font-bold tracking-widest text-emerald-400">{{ currentTime }}</span>
            <span class="text-[10px] text-zinc-500 uppercase tracking-wider">En Línea</span>
          </div>

          <!-- Sound Alert Toggle -->
          <button
            type="button"
            @click="soundEnabled = !soundEnabled"
            :class="[
              'px-2.5 sm:px-3 py-2 rounded-xl border text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer active:scale-95',
              soundEnabled
                ? 'bg-emerald-500/20 border-emerald-500/50 text-emerald-300'
                : 'bg-zinc-800/90 border-zinc-700 text-zinc-400 hover:text-zinc-200'
            ]"
            :title="soundEnabled ? 'Alerta sonora activada' : 'Alerta sonora silenciada'"
          >
            <span>{{ soundEnabled ? '🔔' : '🔕' }}</span>
            <span class="hidden md:inline">{{ soundEnabled ? 'Alerta ON' : 'Alerta OFF' }}</span>
          </button>

          <!-- Switch to Bar Station -->
          <a
            href="/kds/bar"
            class="px-2.5 sm:px-3 py-2 rounded-xl bg-blue-950/50 hover:bg-blue-900/60 border border-blue-700/50 text-blue-300 text-xs font-bold transition-colors flex items-center gap-1.5"
          >
            <span>🍸</span>
            <span class="hidden sm:inline">Ver Bar</span>
          </a>

          <!-- Switch to POS -->
          <a
            href="/pos"
            class="px-2.5 sm:px-3 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 border border-zinc-700 text-zinc-300 text-xs font-bold transition-colors flex items-center gap-1.5"
          >
            <span>💻</span>
            <span class="hidden sm:inline">POS</span>
          </a>

          <!-- Fullscreen -->
          <button
            type="button"
            @click="toggleFullscreen"
            class="p-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 border border-zinc-700 text-zinc-300 text-xs sm:text-sm font-bold transition-colors cursor-pointer"
            title="Pantalla Completa"
          >
            ⛶
          </button>
        </div>
      </div>

      <!-- Responsive Sub-bar: Quick Metrics & Touch Filter Pills -->
      <div class="mt-2.5 pt-2.5 border-t border-zinc-800/80 flex items-center justify-between gap-2 overflow-x-auto no-scrollbar">
        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
          <button
            type="button"
            @click="activeFilter = 'all'"
            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
            :class="activeFilter === 'all' ? 'bg-orange-500 text-zinc-950 shadow' : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'"
          >
            <span>📋 Todas</span>
            <span class="rounded-full px-1.5 py-0.2 text-[10px] font-black" :class="activeFilter === 'all' ? 'bg-zinc-950/20 text-zinc-950' : 'bg-zinc-950 text-zinc-400'">
              {{ orders.length }}
            </span>
          </button>

          <button
            type="button"
            @click="activeFilter = 'in_preparation'"
            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
            :class="activeFilter === 'in_preparation' ? 'bg-amber-500 text-zinc-950 shadow' : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'"
          >
            <span>🔥 En Fuego</span>
            <span class="rounded-full px-1.5 py-0.2 text-[10px] font-black" :class="activeFilter === 'in_preparation' ? 'bg-zinc-950/20 text-zinc-950' : 'bg-zinc-950 text-amber-400'">
              {{ inPrepOrdersCount }}
            </span>
          </button>

          <button
            type="button"
            @click="activeFilter = 'urgent'"
            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
            :class="activeFilter === 'urgent' ? 'bg-red-500 text-white shadow' : 'bg-zinc-800/90 text-zinc-300 hover:bg-zinc-800'"
          >
            <span>⚠️ Demora / Críticas</span>
            <span class="rounded-full px-1.5 py-0.2 text-[10px] font-black" :class="activeFilter === 'urgent' ? 'bg-black/30 text-white' : 'bg-zinc-950 text-red-400'">
              {{ delayedOrdersCount + criticalOrdersCount }}
            </span>
          </button>
        </div>

        <!-- SLA Legend Badges -->
        <div class="hidden lg:flex items-center gap-2 text-[11px] shrink-0">
          <span class="px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 font-semibold">
            🟢 A Tiempo (&lt;10m)
          </span>
          <span v-if="delayedOrdersCount > 0" class="px-2.5 py-1 rounded-lg bg-amber-500/15 border border-amber-500/40 text-amber-300 font-bold">
            🟡 Demora (10m+): {{ delayedOrdersCount }}
          </span>
          <span v-if="criticalOrdersCount > 0" class="px-2.5 py-1 rounded-lg bg-red-500/20 border border-red-500/50 text-red-200 font-black animate-pulse">
            🔴 Urgentes (20m+): {{ criticalOrdersCount }}
          </span>
        </div>
      </div>
    </header>

    <!-- Main Kanban Orders Board (Phone 1-col, Tablet 2-col, Desktop 3-5 col) -->
    <main class="flex-1 p-3 sm:p-5 lg:p-6 overflow-y-auto">
      <!-- Empty State -->
      <div
        v-if="filteredOrders.length === 0"
        class="min-h-[65dvh] flex flex-col items-center justify-center text-center p-6 sm:p-8 rounded-3xl border-2 border-dashed border-zinc-800/80 bg-zinc-900/30"
      >
        <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-zinc-800/60 flex items-center justify-center text-4xl sm:text-5xl mb-4 shadow-inner">
          ✨
        </div>
        <h2 class="text-xl sm:text-2xl font-black text-zinc-200 tracking-wide mb-2">¡Todo al día en Cocina!</h2>
        <p class="text-xs sm:text-sm text-zinc-400 max-w-md mb-6">
          No hay comandas pendientes de preparación con el filtro seleccionado. Las nuevas órdenes enviadas desde el POS aparecerán automáticamente.
        </p>
        <div class="flex items-center gap-2 text-xs text-zinc-500 font-mono">
          <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-ping"></span>
          Escuchando nuevas comandas...
        </div>
      </div>

      <!-- Orders Columns Grid -->
      <div
        v-else
        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-3.5 sm:gap-5 items-start"
      >
        <article
          v-for="order in filteredOrders"
          :key="order.id"
          :class="[
            'flex flex-col rounded-2xl bg-zinc-900/95 border transition-all duration-200 overflow-hidden shadow-xl',
            getSlaClass(order.elapsed_minutes).border
          ]"
        >
          <!-- Order Card Header with SLA Bar -->
          <div :class="['px-4 py-3 flex items-center justify-between gap-2', getSlaClass(order.elapsed_minutes).headerBg]">
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <span class="text-lg font-black tracking-wide text-white truncate">{{ order.table }}</span>
                <span class="text-[11px] px-2 py-0.5 rounded-md font-mono font-bold bg-black/35 border border-white/10 shrink-0">
                  {{ order.code }}
                </span>
              </div>
              <div class="text-[11px] font-medium opacity-85 mt-0.5 truncate">
                📍 {{ order.area }} • 👤 {{ order.waiter }}
              </div>
            </div>

            <!-- Elapsed Time Pill -->
            <div class="text-right shrink-0">
              <div :class="['px-2.5 py-1 rounded-xl text-xs font-black tracking-wider flex items-center gap-1', getSlaClass(order.elapsed_minutes).badge]">
                ⏱️ {{ order.elapsed_minutes }} min
              </div>
              <div class="text-[10px] font-bold tracking-tight uppercase mt-0.5 opacity-90">
                {{ getSlaClass(order.elapsed_minutes).status }}
              </div>
            </div>
          </div>

          <!-- Ticket Completion Progress Bar -->
          <div class="h-1.5 w-full bg-zinc-950 overflow-hidden">
            <div
              class="h-full bg-gradient-to-r from-orange-500 to-emerald-500 transition-all duration-300"
              :style="{ width: `${getOrderProgress(order)}%` }"
            ></div>
          </div>

          <!-- Items List in Order (Entire Row Tappable for Mobile/Tablet Gloves) -->
          <div class="p-3 sm:p-3.5 space-y-2 flex-1 divide-y divide-zinc-800/60">
            <div
              v-for="item in order.items"
              :key="item.id"
              @click="toggleItemStatus(item)"
              :class="[
                'pt-2.5 first:pt-0 rounded-xl p-2 -mx-1 transition cursor-pointer active:scale-98 hover:bg-zinc-800/40',
                item.kds_status === 'ready' ? 'opacity-50' : ''
              ]"
            >
              <div class="flex items-start justify-between gap-2.5">
                <div class="flex items-start gap-2.5 min-w-0">
                  <!-- Quantity Badge -->
                  <span class="inline-flex items-center justify-center min-w-8 h-8 px-1.5 rounded-xl bg-zinc-800 border border-zinc-700 text-white font-black text-sm shrink-0">
                    {{ item.quantity }}x
                  </span>
                  <div class="min-w-0">
                    <h3
                      class="text-sm sm:text-base font-bold text-zinc-100 leading-snug"
                      :class="item.kds_status === 'ready' ? 'line-through text-zinc-400' : ''"
                    >
                      {{ item.name }}
                    </h3>

                    <!-- Modifiers / Custom Notes -->
                    <div v-if="item.modifiers && (item.modifiers.notes || item.modifiers.customization)" class="mt-1.5 flex flex-wrap gap-1">
                      <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[11px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40">
                        ⚡ {{ item.modifiers.notes || item.modifiers.customization }}
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Item Status Toggle Button -->
                <button
                  type="button"
                  @click.stop="toggleItemStatus(item)"
                  :class="[
                    'px-3 py-2 rounded-xl text-xs font-extrabold transition-all border shrink-0 min-h-[40px] flex items-center',
                    item.kds_status === 'pending'
                      ? 'bg-zinc-800 hover:bg-zinc-700 border-zinc-600 text-zinc-200'
                      : item.kds_status === 'in_preparation'
                      ? 'bg-amber-500/25 hover:bg-amber-500/35 border-amber-500/60 text-amber-200 animate-pulse'
                      : 'bg-emerald-500/25 hover:bg-emerald-500/35 border-emerald-500/60 text-emerald-200'
                  ]"
                  :title="item.kds_status === 'ready' ? 'Marcar en preparación' : 'Avanzar estado'"
                >
                  <span v-if="item.kds_status === 'pending'">🕒 Pendiente</span>
                  <span v-else-if="item.kds_status === 'in_preparation'">🔥 Cocinando</span>
                  <span v-else>✅ Listo</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Card Footer Action: Bump Entire Order Ticket -->
          <div class="p-3 bg-zinc-950/80 border-t border-zinc-800/80">
            <button
              type="button"
              @click="bumpOrder(order.id)"
              class="w-full py-3 px-4 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs sm:text-sm tracking-wider uppercase shadow-lg shadow-emerald-950/50 transition-all flex items-center justify-center gap-2 active:scale-95 cursor-pointer"
            >
              <span>🚀 BUMP / DESPACHAR TICKET</span>
            </button>
          </div>
        </article>
      </div>
    </main>
  </div>
</template>
