<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    bookings:    Object,
    filters:     { type: Object, default: () => ({ search: '', status: 'all', ground: 'all' }) },
    grounds:     { type: Array,  default: () => [] },
    counts:      { type: Object, default: () => ({ all: 0, pending: 0, confirmed: 0, cancelled: 0 }) },
    sportCounts: { type: Array,  default: () => [] },
    summary:     { type: Object, default: () => ({ pending_count: 0, latest_id: 0, recent_ids: [] }) },
})

/* ---------- State ---------- */
const search       = ref(props.filters?.search || '')
const activeFilter = ref('pending')
const activeGround = ref(props.filters?.ground || 'all')
const updatingId   = ref(null)
const previewImage = ref(null)
const copiedKey    = ref(null)

// New booking popup
const showAlert = ref(false)
const alertData = ref({ new_count: 0, pending_count: 0, latest_id: 0 })

const filterTabs = [
    { key: 'all', label: 'All' },
    { key: 'pending', label: 'Pending' },
    { key: 'confirmed', label: 'Confirmed' },
    { key: 'cancelled', label: 'Cancelled' },
]

/* ---------- Backend-driven ---------- */
const counts = computed(() => props.counts || { all: 0, pending: 0, confirmed: 0, cancelled: 0 })
const visibleBookings = computed(() => props.bookings.data)
const hasActiveFilter = computed(
    () => !!props.filters?.search || (props.filters?.status || 'all') !== 'all' || (props.filters?.ground || 'all') !== 'all'
)

const statCards = computed(() => [
    { key: 'all', label: 'All Bookings', value: counts.value.all, tone: 'plain' },
    { key: 'pending', label: 'Pending', value: counts.value.pending, tone: 'amber' },
    { key: 'confirmed', label: 'Confirmed', value: counts.value.confirmed, tone: 'emerald' },
    { key: 'cancelled', label: 'Cancelled', value: counts.value.cancelled, tone: 'rose' },
])

let searchTimer = null

watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => applyFilters(), 350)
})

function applyFilters() {
    router.get(
        route('admin.bookings.index'),
        {
            search: search.value.trim() || undefined,
            status: activeFilter.value !== 'all' ? activeFilter.value : undefined,
            ground: activeGround.value !== 'all' ? activeGround.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['bookings', 'filters', 'grounds', 'counts', 'sportCounts', 'summary'],
        }
    )
}

function setFilter(key) {
    activeFilter.value = key
    applyFilters()
}

function setGround(id) {
    activeGround.value = String(id)
    applyFilters()
}

function clearFilters() {
    search.value = ''
    activeFilter.value = 'all'
    activeGround.value = 'all'
    applyFilters()
}

/* ---------- New booking popup ---------- */
const SEEN_KEY = 'admin_bookings_last_seen_id'

function getLastSeen() {
    try {
        const v = localStorage.getItem(SEEN_KEY)
        return v === null ? null : parseInt(v, 10)
    } catch (e) {
        return null
    }
}

function setLastSeen(id) {
    try {
        localStorage.setItem(SEEN_KEY, String(id))
    } catch (e) {
        /* storage not available */
    }
}

function checkForNewBookings() {
    const s = props.summary
    if (!s || showAlert.value) return

    const latestId = s.latest_id || 0
    const lastSeen = getLastSeen()

    // 🔍 DEBUG — Console-এ দেখুন
    console.log('[Popup Debug]', { latestId, lastSeen, showAlert: showAlert.value, ids: s.recent_ids })

    if (lastSeen === null) {
        setLastSeen(latestId)
        console.log('[Popup Debug] first visit — lastSeen set to', latestId)
        return
    }

    const newCount = (s.recent_ids || []).filter((id) => id > lastSeen).length
    console.log('[Popup Debug] newCount =', newCount)

    if (newCount > 0) {
        alertData.value = {
            new_count: newCount,
            pending_count: s.pending_count || 0,
            latest_id: latestId,
        }
        showAlert.value = true
        setLastSeen(latestId)
        console.log('[Popup Debug] POPUP SHOWED ✅', alertData.value)

        router.reload({
            only: ['bookings', 'counts', 'sportCounts', 'summary'],
            preserveScroll: true,
            preserveState: true,
        })
    } else if (latestId > lastSeen) {
        setLastSeen(latestId)
    }
}

function dismissAlert() {
    showAlert.value = false
}

function viewPending() {
    activeFilter.value = 'pending'
    search.value = ''
    applyFilters()
    dismissAlert()
}

watch(() => props.summary, () => checkForNewBookings(), { deep: true })

let pollTimer = null
function startPolling() {
    pollTimer = setInterval(() => {
        if (document.hidden || showAlert.value) return
        console.log('[Popup Debug] polling summary…')
        router.reload({
            only: ['summary'],
            preserveScroll: true,
            preserveState: true,
        })
    }, 5000)
}

/* ---------- Actions ---------- */
function updateStatus(booking, status) {
    if (status === booking.status) return
    if (status === 'cancelled' && !confirm(`Cancel booking ${booking.booking_code}?`)) return

    updatingId.value = booking.id
    router.patch(
        route('admin.bookings.status', booking.id),
        { status },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (updatingId.value = null),
        },
    )
}

function changeStatus(booking, event) {
    updateStatus(booking, event.target.value)
    event.target.value = booking.status
}

async function copy(text, key) {
    if (!text) return
    try {
        await navigator.clipboard.writeText(text)
        copiedKey.value = key
        setTimeout(() => (copiedKey.value = null), 1500)
    } catch (e) {}
}

function onKeydown(e) {
    if (e.key === 'Escape') {
        previewImage.value = null
        if (showAlert.value) dismissAlert()
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown)

    activeFilter.value = 'pending'
    if (props.filters?.status !== 'pending') {
        applyFilters()
    }

    checkForNewBookings()
    startPolling()
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown)
    clearInterval(pollTimer)
    clearTimeout(searchTimer)
})

/* ---------- Formatters ---------- */
function formatDate(d) {
    if (!d) return '—'
    try {
        return new Date(d).toLocaleDateString('en-GB', {
            weekday: 'short', day: '2-digit', month: 'short', year: 'numeric',
        })
    } catch (e) {
        return d
    }
}

function formatTime(t) {
    if (!t) return ''
    const [h, m] = String(t).split(':')
    const hour = parseInt(h, 10)
    if (Number.isNaN(hour)) return t
    const suffix = hour >= 12 ? 'PM' : 'AM'
    return `${hour % 12 || 12}:${m ?? '00'} ${suffix}`
}

function formatPrice(p) {
    const n = Number(p)
    return Number.isNaN(n) ? p : n.toLocaleString('en-BD')
}

const paidOf = (b) => Number(b.group_paid ?? b.paid_amount ?? 0)
const dueOf = (b) => Math.max(0, Number(bookingPrice(b)) - paidOf(b))
function initials(name) {
    if (!name) return '?'
    const parts = String(name).trim().split(/\s+/)
    return ((parts[0]?.[0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() || '?'
}

/* ---------- Multi-hour booking (group) helpers ---------- */
function rangeStart(booking) {
    return booking.range_start || booking.slot?.start_time
}

function rangeEnd(booking) {
    return booking.range_end || booking.slot?.end_time
}

function bookingPrice(booking) {
    return booking.group_price ?? booking.price
}

function hoursLabel(booking) {
    if (!booking.slot_count || booking.slot_count < 2) return ''
    const mins = Number(booking.total_minutes) || 0
    if (!mins) return `${booking.slot_count} slots`
    const h = Math.floor(mins / 60)
    const m = mins % 60
    if (h && m) return `${h} hr ${m} min`
    if (h) return `${h} ${h > 1 ? 'hours' : 'hour'}`
    return `${m} min`
}

/* ---------- Sport ---------- */
const sportIcons = {
    football: '⚽', cricket: '🏏', badminton: '🏸', tennis: '🎾',
    basketball: '🏀', volleyball: '🏐', futsal: '⚽',
    'table tennis': '🏓', swimming: '🏊',
}

function sportName(booking) {
    return booking?.sport?.name || booking?.slot?.sport?.name || null
}

function sportIcon(name) {
    if (!name) return ''
    return sportIcons[String(name).trim().toLowerCase()] || '🏟️'
}

/* ---------- Ground ---------- */
function groundName(booking) {
    return booking?.ground?.name || null
}

/* ---------- Styles ---------- */
const statusStyle = {
    confirmed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    pending: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    cancelled: 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
}
const statusBar = {
    confirmed: 'bg-emerald-500',
    pending: 'bg-amber-500',
    cancelled: 'bg-rose-500',
}
const cardBorder = {
    confirmed: 'border-slate-200 dark:border-slate-700',
    pending: 'border-amber-300 dark:border-amber-500/30',
    cancelled: 'border-slate-200 dark:border-slate-700',
}

function paymentBadge(method) {
    if (method === 'free') return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
    if (method === 'bkash') return 'bg-[#e2136e]/10 text-[#e2136e] dark:bg-[#e2136e]/20 dark:text-pink-300'
    if (method === 'nagad') return 'bg-[#f26522]/10 text-[#d4521a] dark:bg-[#f26522]/20 dark:text-orange-300'
    return 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300'
}

function statTone(card, active) {
    const base = {
        plain:   { wrap: 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800', label: 'text-slate-500 dark:text-slate-400', value: 'text-slate-800 dark:text-white', ring: 'ring-slate-800 dark:ring-white' },
        amber:   { wrap: 'border-amber-200 bg-amber-50/60 dark:border-amber-500/20 dark:bg-amber-500/5', label: 'text-amber-800/80 dark:text-amber-200/70', value: 'text-amber-600 dark:text-amber-400', ring: 'ring-amber-500' },
        emerald: { wrap: 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800', label: 'text-slate-500 dark:text-slate-400', value: 'text-emerald-600 dark:text-emerald-400', ring: 'ring-emerald-500' },
        rose:    { wrap: 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800', label: 'text-slate-500 dark:text-slate-400', value: 'text-rose-600 dark:text-rose-400', ring: 'ring-rose-500' },
    }[card.tone]
    return { ...base, ringClass: active ? `ring-2 ${base.ring}` : '' }
}
</script>

<template>
    <Head title="Bookings" />

    <AuthenticatedLayout>
        <div>
            <div class="w-full space-y-5 sm:space-y-6 lg:space-y-8">

                <!-- Header -->
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Bookings</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Showing {{ bookings.from ?? 0 }}–{{ bookings.to ?? 0 }} of {{ bookings.total }} bookings
                        </p>
                    </div>
                </div>

                <!-- Status summary (click to filter) -->
                <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <button
                        v-for="s in statCards"
                        :key="s.key"
                        type="button"
                        @click="setFilter(s.key)"
                        class="rounded-2xl border p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:p-5"
                        :class="[statTone(s, activeFilter === s.key).wrap, statTone(s, activeFilter === s.key).ringClass]"
                    >
                        <p class="text-[11px] uppercase tracking-wider sm:text-xs" :class="statTone(s).label">{{ s.label }}</p>
                        <p class="mt-2 text-xl font-bold tabular-nums sm:text-2xl" :class="statTone(s).value">{{ s.value }}</p>
                    </button>
                </div>

                <!-- ✅ Sport-wise booking counts (backend-driven) -->
                <div v-if="sportCounts.length" class="rounded-2xl border border-brand-100 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-800 dark:text-white">Bookings by Sport</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Total booking count per sport</p>
                        </div>
                        <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                            {{ sportCounts.length }} {{ sportCounts.length === 1 ? 'sport' : 'sports' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                        <div
                            v-for="s in sportCounts"
                            :key="s.sport_id"
                            class="rounded-xl border border-brand-100 bg-brand-50/40 p-3 transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-600 dark:bg-slate-700/40"
                        >
                            <div class="flex items-center gap-2">
                                <span class="text-2xl" aria-hidden="true">{{ sportIcon(s.name) }}</span>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-semibold text-slate-800 dark:text-white">{{ s.name }}</p>
                                    <p class="text-lg font-bold text-brand-700 dark:text-brand-300">{{ s.total }}</p>
                                </div>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-1 text-[10px] font-semibold">
                                <span v-if="s.pending > 0" class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                    {{ s.pending }} pending
                                </span>
                                <span v-if="s.confirmed > 0" class="rounded-full bg-emerald-100 px-2 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                    {{ s.confirmed }} confirmed
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search + filter bar -->
                <div class="rounded-2xl border border-slate-200 bg-white/80 p-3 shadow-sm backdrop-blur sm:p-4 dark:border-slate-700 dark:bg-slate-800/80">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="f in filterTabs"
                                :key="f.key"
                                type="button"
                                @click="setFilter(f.key)"
                                class="rounded-full px-3 py-1.5 text-xs font-medium transition sm:px-4 sm:text-sm"
                                :class="activeFilter === f.key
                                    ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                                    : 'bg-slate-50 text-slate-600 hover:bg-slate-100 dark:bg-slate-700 dark:text-slate-300 dark:hover:bg-slate-600'"
                            >
                                {{ f.label }}
                                <span class="ml-1 opacity-70">{{ counts[f.key] }}</span>
                            </button>
                        </div>

                        <div class="relative w-full lg:max-w-md">
                            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.45 4.39l3.58 3.58a.75.75 0 1 1-1.06 1.06l-3.58-3.58A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
                            </svg>
                            <input
                                v-model="search"
                                type="search"
                                placeholder="Search name, phone, code…"
                                class="w-full rounded-lg border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-700 placeholder-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 dark:placeholder-slate-400"
                            />
                        </div>
                    </div>

                    <!-- ✅ Ground filter (grounds table theke) -->
                    <div v-if="grounds.length" class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 sm:text-xs dark:text-slate-400">Ground</span>
                        <button
                            type="button"
                            @click="setGround('all')"
                            class="rounded-full px-3 py-1.5 text-xs font-medium transition sm:px-4 sm:text-sm"
                            :class="activeGround === 'all'
                                ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                                : 'bg-brand-50 text-slate-600 hover:bg-brand-100 dark:bg-slate-700 dark:text-slate-300 dark:hover:bg-slate-600'"
                        >
                            All grounds
                        </button>
                        <button
                            v-for="g in grounds"
                            :key="g.id"
                            type="button"
                            @click="setGround(g.id)"
                            class="rounded-full px-3 py-1.5 text-xs font-medium transition sm:px-4 sm:text-sm"
                            :class="String(activeGround) === String(g.id)
                                ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                                : 'bg-brand-50 text-slate-600 hover:bg-brand-100 dark:bg-slate-700 dark:text-slate-300 dark:hover:bg-slate-600'"
                        >
                            📍 {{ g.name }}
                        </button>
                    </div>
                </div>

                <!-- Booking list -->
                <div class="space-y-4">
                    <article
                        v-for="booking in visibleBookings"
                        :key="booking.id"
                        class="overflow-hidden rounded-2xl border bg-white shadow-sm transition dark:bg-slate-800"
                        :class="[cardBorder[booking.status], updatingId === booking.id ? 'pointer-events-none opacity-60' : '']"
                    >
                        <!-- Status accent line -->
                        <div class="h-1 w-full" :class="statusBar[booking.status] || 'bg-slate-400'"></div>

                        <div class="p-3.5 sm:p-4">
                            <!-- Customer + status + price -->
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-xs font-bold text-white shadow-sm">
                                        {{ initials(booking.customer_name) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-[14px] font-semibold text-slate-800 dark:text-white">{{ booking.customer_name }}</p>
                                        <a
                                            :href="`tel:${booking.customer_phone}`"
                                            class="text-[12.5px] font-medium text-brand-700 hover:underline dark:text-brand-400"
                                        >
                                            {{ booking.customer_phone }}
                                        </a>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-3">
                                    <p
                                        class="text-[15px] font-bold tabular-nums"
                                        :class="booking.status === 'cancelled'
                                            ? 'text-slate-400 line-through dark:text-slate-500'
                                            : 'text-slate-800 dark:text-white'"
                                    >
                                        ৳{{ formatPrice(bookingPrice(booking)) }}
                                    </p>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium capitalize" :class="statusStyle[booking.status]">
                                        {{ booking.status }}
                                    </span>
                                </div>
                            </div>

                            <!-- Meta: ground · sport · date · time -->
                            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[12.5px] text-slate-600 dark:text-slate-300">
                                <span v-if="groundName(booking)" class="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 font-semibold text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">
                                    <span aria-hidden="true">📍</span>{{ groundName(booking) }}
                                </span>
                                <span v-if="sportName(booking)" class="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2 py-0.5 font-semibold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">
                                    <span aria-hidden="true">{{ sportIcon(sportName(booking)) }}</span>{{ sportName(booking) }}
                                </span>
                                <span class="inline-flex items-center gap-1.5 font-medium">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z" /></svg>
                                    {{ formatDate(booking.booking_date) }}
                                </span>
                                <span v-if="booking.slot" class="inline-flex items-center gap-1.5 font-medium">
                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" /></svg>
                                    {{ formatTime(rangeStart(booking)) }} – {{ formatTime(rangeEnd(booking)) }}
                                    <span v-if="hoursLabel(booking)" class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10.5px] font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-300">{{ hoursLabel(booking) }}</span>
                                </span>
                            </div>

                            <!-- Info strip -->
                            <div class="mt-3 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 text-[12.5px] lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-700">
                                <div class="min-w-0 bg-white px-3 py-2 dark:bg-slate-800">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Booking code</p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2">
                                        <span class="font-mono font-semibold text-slate-800 dark:text-white">{{ booking.booking_code }}</span>
                                        <span class="flex items-center gap-1 text-[11px] font-medium">
                                            <a :href="`/voucher/${booking.booking_code}`" target="_blank" rel="noopener" class="text-brand-600 hover:underline dark:text-brand-400">Voucher</a>
                                            <span class="text-slate-300">·</span>
                                            <button type="button" @click="copy(booking.booking_code, `code-${booking.id}`)" class="hover:underline" :class="copiedKey === `code-${booking.id}` ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'">{{ copiedKey === `code-${booking.id}` ? 'Copied' : 'Copy' }}</button>
                                        </span>
                                    </p>
                                </div>

                                <div class="min-w-0 bg-white px-3 py-2 dark:bg-slate-800">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Payment</p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <span v-if="booking.payment_method" class="inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize" :class="paymentBadge(booking.payment_method)">{{ booking.payment_method }}</span>
                                        <span v-else class="text-slate-400">—</span>
                                        <span v-if="booking.status === 'pending' && ['bkash', 'nagad'].includes(booking.payment_method) && !booking.transaction_id" class="font-semibold text-amber-600 dark:text-amber-400">Waiting for online payment</span>
                                        <span v-else-if="booking.payment_method === 'free'" class="font-semibold text-emerald-600 dark:text-emerald-400">৳0<span class="font-normal text-slate-500 dark:text-slate-400"><template v-if="booking.free_by"> · by {{ booking.free_by }}</template><template v-if="booking.free_reason"> · {{ booking.free_reason }}</template></span></span>
                                        <template v-else-if="booking.status !== 'cancelled'">
                                            <span v-if="dueOf(booking) > 0" class="font-semibold">
                                                <span class="text-emerald-600 dark:text-emerald-400">৳{{ formatPrice(paidOf(booking)) }}</span>
                                                <span class="text-slate-400"> / </span>
                                                <span class="text-rose-600 dark:text-rose-400">৳{{ formatPrice(dueOf(booking)) }} due</span>
                                            </span>
                                            <span v-else class="font-semibold text-emerald-600 dark:text-emerald-400">Paid in full</span>
                                        </template>
                                    </p>
                                </div>

                                <div class="min-w-0 bg-white px-3 py-2 dark:bg-slate-800">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Transaction ID</p>
                                    <p class="mt-0.5 flex items-center gap-2">
                                        <template v-if="booking.transaction_id">
                                            <span class="min-w-0 break-all font-mono font-semibold text-slate-800 dark:text-brand-200">{{ booking.transaction_id }}</span>
                                            <button type="button" @click="copy(booking.transaction_id, `trx-${booking.id}`)" class="shrink-0 text-[11px] font-medium hover:underline" :class="copiedKey === `trx-${booking.id}` ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'">{{ copiedKey === `trx-${booking.id}` ? 'Copied' : 'Copy' }}</button>
                                        </template>
                                        <span v-else class="text-slate-400 dark:text-slate-500">Not provided</span>
                                    </p>
                                </div>

                                <div class="min-w-0 bg-white px-3 py-2 dark:bg-slate-800">
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Payment proof</p>
                                    <p class="mt-0.5">
                                        <button v-if="booking.screenshot_path" type="button" @click="previewImage = `/storage/${booking.screenshot_path}`" class="inline-flex items-center gap-2 text-brand-600 hover:underline dark:text-brand-400" aria-label="View payment screenshot">
                                            <img :src="`/storage/${booking.screenshot_path}`" alt="" class="h-7 w-7 rounded object-cover ring-1 ring-slate-200 dark:ring-slate-600" loading="lazy" />
                                            <span class="font-medium">View</span>
                                        </button>
                                        <span v-else class="text-slate-400 dark:text-slate-500">No proof</span>
                                    </p>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="mt-3 grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap sm:justify-end">
                                <select
                                    :value="booking.status"
                                    :disabled="updatingId === booking.id"
                                    @change="changeStatus(booking, $event)"
                                    aria-label="Change status"
                                    class="col-span-2 w-full rounded-lg border-slate-200 bg-white py-1.5 pl-3 pr-8 text-[13px] text-slate-700 sm:w-auto focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200"
                                >
                                    <option value="pending">Pending</option>
                                    <option value="confirmed">Confirmed</option>
                                    <option value="cancelled">Cancelled</option>
                                </select>
                                <button
                                    v-if="booking.status !== 'cancelled'"
                                    type="button"
                                    :disabled="updatingId === booking.id"
                                    @click="updateStatus(booking, 'cancelled')"
                                    :class="booking.status === 'pending' ? '' : 'col-span-2'"
                                    class="w-full rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-[13px] font-medium text-rose-600 sm:w-auto transition hover:bg-rose-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-rose-500/30 dark:bg-transparent dark:text-rose-400 dark:hover:bg-rose-500/10"
                                >
                                    Cancel
                                </button>
                                <button
                                    v-if="booking.status === 'pending'"
                                    type="button"
                                    :disabled="updatingId === booking.id"
                                    @click="updateStatus(booking, 'confirmed')"
                                    class="w-full rounded-lg bg-brand-600 px-4 py-1.5 text-[13px] font-semibold text-white shadow-sm sm:w-auto transition hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-slate-800"
                                >
                                    Confirm
                                </button>
                            </div>
                        </div>
                    </article>

                    <!-- Empty state -->
                    <div
                        v-if="!visibleBookings.length"
                        class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center dark:border-slate-600 dark:bg-slate-800"
                    >
                        <p class="font-semibold text-slate-800 dark:text-slate-100">
                            {{ hasActiveFilter ? 'No bookings match your search' : 'No bookings yet' }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            {{ hasActiveFilter ? 'Try a different keyword or filter.' : 'New bookings will show up here.' }}
                        </p>
                        <button
                            v-if="hasActiveFilter"
                            type="button"
                            @click="clearFilters"
                            class="mt-4 rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-700 dark:bg-brand-600 dark:hover:bg-brand-500"
                        >
                            Clear filters
                        </button>
                    </div>
                </div>

                <!-- Pagination -->
                <nav v-if="bookings.links.length > 3" class="flex flex-wrap items-center justify-center gap-1.5" aria-label="Pagination">
                    <template v-for="(link, i) in bookings.links" :key="i">
                        <button
                            v-if="link.url"
                            @click="router.get(link.url, {}, { preserveScroll: false })"
                            class="min-w-[2.5rem] rounded-full px-3.5 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                            :class="link.active
                                ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'"
                            v-html="link.label"
                        ></button>

                        <span
                            v-else
                            class="min-w-[2.5rem] rounded-full border border-slate-200 px-3.5 py-1.5 text-center text-sm text-slate-300 dark:border-slate-700 dark:text-slate-600"
                            v-html="link.label"
                        ></span>
                    </template>
                </nav>
            </div>
        </div>

        <!-- New booking popup -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showAlert"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-labelledby="new-booking-title"
                @click.self="dismissAlert"
            >
                <div class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-800">
                    <h2 id="new-booking-title" class="text-lg font-bold text-slate-800 dark:text-white">New bookings</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Here is what needs your attention.</p>

                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 p-4 text-center text-white shadow-md">
                            <p class="text-3xl font-bold tabular-nums">{{ alertData.new_count }}</p>
                            <p class="mt-1 text-xs font-medium text-white/90">
                                New {{ alertData.new_count === 1 ? 'booking' : 'bookings' }}
                            </p>
                        </div>

                        <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 text-center dark:border-amber-500/20 dark:bg-amber-500/5">
                            <p class="text-3xl font-bold tabular-nums text-amber-600 dark:text-amber-400">{{ alertData.pending_count }}</p>
                            <p class="mt-1 text-xs font-medium text-amber-800/80 dark:text-amber-200/70">
                                Pending {{ alertData.pending_count === 1 ? 'request' : 'requests' }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 flex gap-2">
                        <button
                            type="button"
                            @click="dismissAlert"
                            class="flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            Close
                        </button>
                        <button
                            type="button"
                            @click="viewPending"
                            class="flex-1 rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-800"
                        >
                            View pending
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Screenshot lightbox -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="previewImage"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/85 p-4 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-label="Payment screenshot"
                @click.self="previewImage = null"
            >
                <button
                    type="button"
                    @click="previewImage = null"
                    class="absolute right-4 top-4 rounded-full bg-white/10 px-4 py-1.5 text-sm font-medium text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >
                    Close
                </button>
                <img :src="previewImage" alt="Payment screenshot" class="max-h-full max-w-full rounded-xl object-contain shadow-2xl" />
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>