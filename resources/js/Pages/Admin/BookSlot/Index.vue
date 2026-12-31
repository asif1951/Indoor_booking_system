<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  today:       { type: String,  default: '' },
  canBackdate: { type: Boolean, default: false },
  canFree:     { type: Boolean, default: false },
  advance:     { type: Object,  default: () => ({ mode: 'percent', value: 100 }) },
  date:        { type: String,  default: '' },
  closed:      { type: Boolean, default: false },
  closedHours: { type: Array, default: () => [] },
  slots:       { type: Array,   default: () => [] },
  sports:      { type: Array,   default: () => [] },
  grounds:     { type: Array,   default: () => [] },   // ✅ [{ id, name }]
  counts:      { type: Object,  default: () => ({ total: 0, available: 0, booked: 0, pending: 0 }) },
  sportTotals: { type: Object,  default: () => ({ all: 0 }) },
  groundTotals: { type: Object, default: () => ({ all: 0 }) },
  serverTime:  { type: Number,  default: 0 },
  filters:     { type: Object,  default: () => ({ status: 'all', sport: 'all', ground: 'all' }) },
})

const page = usePage()
const flashSuccess = computed(() => '')

// 🔒 Hold token — home page er moto: slot select korle onno der kache "On hold" dekhay
const genToken = () =>
  (typeof crypto !== 'undefined' && crypto.randomUUID)
    ? crypto.randomUUID()
    : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)
const holdToken = genToken()
const HOLD_HEADERS = { 'X-Hold-Token': holdToken }

const form = useForm({
  hold_token: holdToken,
  slot_ids: [],          // ✅ array
  ground_id: null,       // ✅ selected slots kon ground er
  date: props.date,
  days: 1,               // ✅ koyta din ek sathe (1–14)
  name: '',
  phone: '',
  payment_method: 'cash',
  transaction_id: '',
  amount: '',
  free_reason: '',
})

const paymentOptions = computed(() => [
  { value: 'cash',  label: 'Cash' },
  { value: 'bkash', label: 'bKash' },
  { value: 'nagad', label: 'Nagad' },
  { value: 'other', label: 'Other' },
  ...(props.canFree ? [{ value: 'free', label: 'Free' }] : []),
])
const isFree = computed(() => form.payment_method === 'free')

// ---------- backend filter (status + sport + ground + date) ----------
const statusFilter   = computed(() => props.filters?.status || 'all')
const selectedSport  = computed(() => String(props.filters?.sport || 'all'))
const selectedGround = computed(() => String(props.filters?.ground || 'all'))
const filtering      = ref(false)

const LIST_PROPS = ['slots', 'closed', 'closedHours', 'date', 'counts', 'sportTotals', 'groundTotals', 'serverTime', 'filters']

const applyFilter = (status, sport, date = form.date, ground = selectedGround.value) => {
  clearSelection()

  router.get(
    route('admin.book-slot.create'),
    {
      date,
      status: status !== 'all' ? status : undefined,
      sport:  sport  !== 'all' ? sport  : undefined,
      ground: ground !== 'all' ? ground : undefined,
    },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      headers: HOLD_HEADERS,
      only: LIST_PROPS,
      onStart:   () => { filtering.value = true },
      onSuccess: () => { lastUpdated.value = new Date() },
      onFinish:  () => { filtering.value = false },
    }
  )
}

const setStatus = (key) => applyFilter(statusFilter.value === key ? 'all' : key, selectedSport.value)
const setSport  = (id)  => applyFilter(statusFilter.value, String(id))
const setGround = (id)  => applyFilter(statusFilter.value, selectedSport.value, form.date, String(id))

const changeDate = (e) => {
  const d = e.target.value
  if (!d) return
  form.date = d
  applyFilter(statusFilter.value, selectedSport.value, d)
}

const sportTotal = (id) => Number(props.sportTotals?.[id] ?? 0)
const groundTotal = (id) => Number(props.groundTotals?.[id] ?? 0)

const emptyText = computed(() => {
  if (statusFilter.value === 'available') return 'No available slots for this date.'
  if (statusFilter.value === 'booked')    return 'No booked slots for this date.'
  return 'No active slots found.'
})

// ---------- live polling (5 sec) ----------
const notice = ref('')
const isPast = computed(() => !!form.date && form.date < props.today)

const lastUpdated = ref(new Date())
const checking = ref(false)
let pollTimer = null

const timeLabel = computed(() =>
  lastUpdated.value.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
)

let inFlight = false
const POLL_MS = 3000

const refreshSlots = (extra = {}) => {
  if (inFlight) return
  inFlight = true

  router.reload({
    only: ['slots', 'closed', 'closedHours', 'counts', 'sportTotals', 'groundTotals', 'serverTime'],
    preserveScroll: true,
    preserveState: true,
    headers: { 'Cache-Control': 'no-cache', ...HOLD_HEADERS },   // ✅ browser cache bypass
    ...extra,
    onSuccess: (p) => {
      lastUpdated.value = new Date()
      if (extra.onSuccess) extra.onSuccess(p)
    },
    onFinish: (v) => {
      inFlight = false
      if (extra.onFinish) extra.onFinish(v)
    },
  })
}

const canPoll = () => !(document.hidden || form.processing || checking.value || filtering.value)

// ✅ tab e fire ashle sathe sathe refresh (Home page e booking hoye thakle ekhane sathe sathe dekha jabe)
const onVisible = () => {
  if (!document.hidden && canPoll()) refreshSlots()
}

const tick = () => {
  if (canPoll()) refreshSlots()
  pollTimer = setTimeout(tick, POLL_MS)
}

onMounted(() => {
  // ✅ page refresh (F5 / reload) hole URL er date/filter clear kore ajker date e fire jabe
  const navEntry = performance.getEntriesByType?.('navigation')?.[0]
  if (navEntry?.type === 'reload' && window.location.search) {
    router.get(route('admin.book-slot.create'), {}, { replace: true })
  }

  pollTimer = setTimeout(tick, POLL_MS)
  heldTimer = setInterval(() => { heldNow.value = Date.now() }, 1000)
  window.addEventListener('pagehide', onPageHide)
  window.addEventListener('keydown', onKey)
  document.addEventListener('visibilitychange', onVisible)
  window.addEventListener('focus', onVisible)
})

onBeforeUnmount(() => {
  releaseHold(true)
  clearInterval(heldTimer)
  window.removeEventListener('pagehide', onPageHide)
  window.removeEventListener('keydown', onKey)
  document.body.style.overflow = ''
  clearTimeout(dayTimer)
  clearTimeout(pollTimer)
  document.removeEventListener('visibilitychange', onVisible)
  window.removeEventListener('focus', onVisible)
})

// ---------- 🔒 Slot hold (home page er moto) ----------
const locked = (slot) => !!(slot.booked || slot.is_held)

const xsrfToken = () => {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return m ? decodeURIComponent(m[1]) : ''
}
let heldDate = null
let holdBeat = null

const holdRequest = async (url, date, ids = [], keepalive = false) => {
  try {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
        'X-Hold-Token': holdToken,
      },
      body: JSON.stringify({ date, token: holdToken, slot_ids: ids }),
    })
    let data = {}
    try { data = await res.json() } catch (e) { data = {} }
    if (res.ok && data.ok !== false) return { ok: true, message: '' }
    return { ok: false, message: data.message || 'Could not reserve this slot. Please try again.' }
  } catch (e) {
    return { ok: false, message: 'Network problem. Please try again.' }
  }
}

const releaseHold = (keepalive = false) => {
  if (!heldDate) return
  const d = heldDate
  heldDate = null
  stopBeat()
  holdRequest('/slots/release', d, [], keepalive)
}

const stopBeat = () => {
  if (holdBeat) { clearInterval(holdBeat); holdBeat = null }
}

const syncHold = async () => {
  const ids = [...form.slot_ids]
  if (!ids.length || isPast.value) return // ager date e hold lage na
  const date = form.date
  heldDate = date
  const r = await holdRequest('/slots/hold', date, ids)
  if (!r.ok) {
    notice.value = r.message
    heldDate = null
    clearSelection()
    refreshSlots()
    return
  }
  if (!holdBeat) {
    // 30 second por por hold renew (5 min e expire hoy)
    holdBeat = setInterval(async () => {
      if (!form.slot_ids.length) return
      const rr = await holdRequest('/slots/hold', heldDate || form.date, [...form.slot_ids])
      if (!rr.ok) {
        notice.value = rr.message
        clearSelection()
        refreshSlots()
      }
    }, 30000)
  }
}

watch(
  () => form.slot_ids.join(','),
  (v, old) => {
    if (v) syncHold()
    else if (old) releaseHold()
  }
)

// "On hold" countdown (server clock er sathe milano)
const heldNow = ref(Date.now())
let heldTimer = null
const serverOffsetMs = ref(0)
watch(
  () => props.serverTime,
  (t) => { if (t) serverOffsetMs.value = t * 1000 - Date.now() },
  { immediate: true }
)
const heldRemaining = (slot) => {
  if (!slot.is_held || !slot.held_until) return 0
  return Math.max(0, Math.ceil(Number(slot.held_until) - (heldNow.value + serverOffsetMs.value) / 1000))
}
const fmtWait = (sec) => {
  const s = Math.max(0, Number(sec) || 0)
  return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')
}

// ---------- Booking popup (scroll korte hobe na) ----------
const showForm = ref(false)
const openForm = () => { if (form.slot_ids.length) showForm.value = true }
const closeForm = () => { showForm.value = false }
const onKey = (e) => { if (e.key === 'Escape') closeForm() }
watch(showForm, (v) => { document.body.style.overflow = v ? 'hidden' : '' })
watch(() => form.slot_ids.length, (n) => { if (!n) showForm.value = false })

const onPageHide = () => releaseHold(true)

// ---------- Multi-slot selection ----------
const selectedSlotIds = computed(() => form.slot_ids || [])

const selectedSlots = computed(() =>
  props.slots.filter((s) => selectedSlotIds.value.includes(s.id))
)

// ---------- Multi-day (ek sathe onek din) ----------
const MAX_DAYS = 14
const dayChecks = ref([])      // [{ date, label, ok, reason }]
const checkingDays = ref(false)
let dayTimer = null
let dayReq = 0

const setDays = (n) => {
  n = Math.max(1, Math.min(MAX_DAYS, parseInt(n, 10) || 1))
  form.days = n
}

const okDayCount = computed(() => {
  if (form.days <= 1) return 1
  if (!dayChecks.value.length) return form.days
  return dayChecks.value.filter((d) => d.ok).length
})

const reasonText = (r) => ({ closed: 'Closed', passed: 'Time passed', booked: 'Booked' }[r] || '')

const runDayCheck = async () => {
  if (form.days <= 1 || !form.slot_ids.length) {
    dayChecks.value = []
    return
  }
  const my = ++dayReq
  checkingDays.value = true
  try {
    const q = new URLSearchParams()
    form.slot_ids.forEach((id) => q.append('slot_ids[]', id))
    q.set('date', form.date)
    q.set('days', form.days)
    const res = await fetch(route('admin.book-slot.check') + '?' + q.toString(), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
    if (my !== dayReq) return
    dayChecks.value = res.ok ? (await res.json()).days || [] : []
  } catch (e) {
    if (my === dayReq) dayChecks.value = []
  } finally {
    if (my === dayReq) checkingDays.value = false
  }
}

watch(
  () => [form.slot_ids.join(','), form.date, form.days],
  () => {
    clearTimeout(dayTimer)
    if (form.days <= 1) {
      dayChecks.value = []
      return
    }
    dayTimer = setTimeout(runDayCheck, 250)
  }
)

const selectedGroundName = computed(() => selectedSlots.value[0]?.ground_name || '')

const rangeStart = computed(() => {
  if (!selectedSlots.value.length) return null
  return selectedSlots.value.reduce((a, b) => (a.start_time < b.start_time ? a : b))
})
const rangeEnd = computed(() => {
  if (!selectedSlots.value.length) return null
  return selectedSlots.value.reduce((a, b) => (a.end_time > b.end_time ? a : b))
})

const totalPrice = computed(() =>
  selectedSlots.value.reduce((sum, s) => sum + Number(s.price || 0), 0)
)

// ek din er dam × koyta din book hobe
// offer onno din e alada hote pare, tai multi-day te server er per-day total
const grandTotal = computed(() => {
  const ok = form.days > 1 ? dayChecks.value.filter((d) => d.ok) : []
  return ok.length ? ok.reduce((sum, d) => sum + Number(d.total || 0), 0) : totalPrice.value * okDayCount.value
})

// 💰 home page er moto: settings er minimum advance (fixed = proti ghonta, percent = total er)
const requiredAdvance = computed(() => {
  const total = grandTotal.value
  const value = Number(props.advance?.value) || 0
  const hours = selectedSlots.value.reduce(
    (sum, s) => sum + (normEnd(s.start_time, s.end_time) - toMin(s.start_time)) / 60, 0
  )
  const need = props.advance?.mode === 'fixed'
    ? Math.ceil(value * hours * okDayCount.value)
    : Math.ceil((total * value) / 100)
  return Math.min(total, Math.max(0, need))
})
const paidNow = computed(() => Math.min(grandTotal.value, Math.max(0, Number(form.amount) || 0)))
const dueNow = computed(() => Math.max(0, grandTotal.value - paidNow.value))

const toMin = (t) => {
  if (!t) return 0
  const [h, m] = String(t).split(':')
  return parseInt(h, 10) * 60 + parseInt(m, 10)
}
const normEnd = (start, end) => {
  const s = toMin(start), e = toMin(end)
  return e <= s ? e + 1440 : e
}

// ✅ duita slot ki same ground er?
const sameGround = (a, b) => (a.ground_id ?? null) === (b.ground_id ?? null)

// Slot select করা যাবে কিনা (same ground + contiguous)
const isSelectable = (slot) => {
  if (locked(slot)) return false
  if (!selectedSlots.value.length) return true

  // ❌ onno ground er slot mix kora jabe na
  if (!sameGround(selectedSlots.value[0], slot)) return false

  const curStart = Math.min(...selectedSlots.value.map((s) => toMin(s.start_time)))
  const curEnd   = Math.max(...selectedSlots.value.map((s) => normEnd(s.start_time, s.end_time)))
  const sStart   = toMin(slot.start_time)
  const sEnd     = normEnd(slot.start_time, slot.end_time)

  const newStart = Math.min(curStart, sStart)
  const newEnd   = Math.max(curEnd, sEnd)

  // ✅ shudhu EI ground er slot gulo check hobe
  return props.slots
    .filter((x) => sameGround(x, slot))
    .filter((x) => {
      const xs = toMin(x.start_time)
      const xe = normEnd(x.start_time, x.end_time)
      return xs >= newStart && xe <= newEnd
    })
    .every((x) => !locked(x))
}

const pickSlot = (slot) => {
  if (locked(slot)) return

  if (selectedSlotIds.value.includes(slot.id)) {
    form.slot_ids = selectedSlotIds.value.filter((id) => id !== slot.id)
    if (!form.slot_ids.length) form.ground_id = null
    return
  }

  if (!isSelectable(slot)) {
    notice.value =
      selectedSlots.value.length && !sameGround(selectedSlots.value[0], slot)
        ? 'You can only select slots from one ground at a time.'
        : 'Selected slots must be continuous. There is a gap or a booked slot in between.'
    return
  }

  notice.value = ''
  form.ground_id = slot.ground_id ?? null
  form.slot_ids = [...selectedSlotIds.value, slot.id]
  form.clearErrors('slot_ids')
}

const clearSelection = () => {
  form.slot_ids = []
  form.ground_id = null
  form.amount = ''
  notice.value = ''
}

// Selected slots booked হয়ে গেলে (ba shomoy chole gele) auto-clear
watch(
  () => props.slots,
  (list) => {
    if (!form.slot_ids.length) return
    const fresh = (list || []).filter((s) => form.slot_ids.includes(s.id))
    const anyBooked = fresh.some((s) => s.booked)
    if (fresh.length !== form.slot_ids.length) {
      // slot list theke hide hoye geche (shomoy chole gese)
      clearSelection()
      notice.value = 'One or more selected slots are no longer available (time has passed). Please pick again.'
    } else if (anyBooked) {
      clearSelection()
      notice.value = 'One or more selected slots were just booked. Please pick again.'
    }
  }
)

// amount e prothome minimum advance boshe; admin chaile bodlate pare
watch(
  () => (form.slot_ids.length ? `${grandTotal.value}|${requiredAdvance.value}` : ''),
  (v) => { if (v) form.amount = form.payment_method === 'free' ? 0 : requiredAdvance.value }
)

const fmt12 = (t) => {
  if (!t) return ''
  const m = String(t).match(/^(\d{1,2}):(\d{2})/)
  if (!m) return t
  let h = parseInt(m[1], 10)
  const ap = h >= 12 ? 'PM' : 'AM'
  h = h % 12 || 12
  return `${h}:${m[2]} ${ap}`
}

watch(isFree, (free) => { if (form.slot_ids.length) form.amount = free ? 0 : requiredAdvance.value })

// ---------- Submit ----------
const doPost = () => {
  form.post(route('admin.book-slot.store'), {
    preserveScroll: true,
    onSuccess: () => {
      form.reset('name', 'phone', 'transaction_id', 'amount', 'free_reason')
      form.days = 1
      dayChecks.value = []
      showForm.value = false
      form.slot_ids = []
      form.ground_id = null
      form.payment_method = 'cash'
      notice.value = ''
      lastUpdated.value = new Date()
    },
    onError: (errs) => {
      if (errs && (errs.slot_ids || errs.date)) {
        notice.value = errs.slot_ids || errs.date
        showForm.value = false
        form.slot_ids = []
        form.ground_id = null
        form.amount = ''
        refreshSlots()
      }
    },
  })
}

const submit = () => {
  if (!form.slot_ids.length || checking.value || form.processing) return
  checking.value = true

  router.reload({
    only: ['slots', 'closed', 'closedHours', 'counts', 'sportTotals', 'groundTotals', 'serverTime'],
    preserveScroll: true,
    preserveState: true,
    headers: { 'Cache-Control': 'no-cache', ...HOLD_HEADERS },
    onSuccess: () => {
      lastUpdated.value = new Date()
    },
    onFinish: () => {
      checking.value = false
      if (props.closed) {
        clearSelection()
        notice.value = 'Booking is closed on this date.'
        return
      }

      const fresh = props.slots.filter((s) => form.slot_ids.includes(s.id))
      const anyBooked = fresh.some((s) => s.booked)
      if (fresh.length !== form.slot_ids.length) {
        // slot list theke hide hoye geche (shomoy chole gese)
        clearSelection()
        notice.value = 'One or more selected slots are no longer available (time has passed). Please pick again.'
        return
      }
      if (anyBooked) {
        clearSelection()
        notice.value = 'One or more selected slots were just booked. Please pick again.'
        return
      }

      doPost()
    },
  })
}
</script>

<template>
  <Head title="Book Slot" />

  <AuthenticatedLayout>
    <div class="w-full space-y-5 sm:space-y-6 lg:space-y-8">
      <!-- Header -->
      <div class="flex flex-col gap-3 sm:gap-4 md:flex-row md:items-end md:justify-between">
        <div>
          <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Book a slot</h1>
          <p class="mt-1 max-w-2xl text-xs sm:text-sm text-slate-500 dark:text-slate-400">
            For walk-in or phone customers. Pick one or more continuous slots — booking is confirmed immediately.
          </p>
          <p v-if="!closed" class="mt-2 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
            Live · updated {{ timeLabel }}
          </p>
        </div>

        <div class="flex w-full items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 shadow-sm md:w-auto md:shrink-0 dark:border-slate-700 dark:bg-slate-800">
          <svg class="h-5 w-5 shrink-0 text-brand-600 dark:text-brand-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
          </svg>
          <div class="min-w-0 flex-1 md:flex-none">
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date</label>
            <input
              type="date"
              :value="form.date"
              :min="canBackdate ? undefined : today"
              @change="changeDate"
              class="w-full min-w-0 bg-transparent text-base font-bold text-slate-800 outline-none md:w-auto sm:text-sm dark:text-white"
            />
          </div>
        </div>
      </div>

      <div v-if="isPast" class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        Previous date ({{ form.date }}) — you can book it, no SMS will be sent to the customer.
      </div>

      <div
        v-if="flashSuccess"
        class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
      >
        ✓ {{ flashSuccess }}
      </div>

      <div
        v-if="notice"
        class="flex items-start justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300"
      >
        <span>{{ notice }}</span>
        <button type="button" @click="notice = ''" class="shrink-0 text-amber-700/70 hover:text-amber-700 dark:text-amber-300/70" aria-label="Dismiss">✕</button>
      </div>

      <!-- Live status (click to filter — backend) -->
      <div v-if="!closed && closedHours.length" class="rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
        <b>Closed for some hours:</b> {{ closedHours.join(' · ') }}
      </div>

      <div v-if="!closed" class="grid grid-cols-3 gap-2 sm:gap-3 lg:gap-4">
        <button
          type="button"
          @click="setStatus('all')"
          class="flex items-center gap-2 rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 max-sm:p-3 sm:p-5 dark:bg-slate-800"
          :class="statusFilter === 'all'
            ? 'border-slate-800 ring-2 ring-slate-800 dark:border-white dark:ring-white'
            : 'border-slate-200 dark:border-slate-700'"
        >
          <span class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 sm:flex dark:bg-slate-700 dark:text-slate-300">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 sm:text-[11px] dark:text-slate-400">Total</p>
            <p class="text-xl font-extrabold tabular-nums sm:text-2xl text-slate-800 dark:text-white">{{ counts.total }}</p>
          </div>
        </button>

        <button
          type="button"
          @click="setStatus('available')"
          class="flex items-center gap-2 rounded-2xl border bg-emerald-50/60 p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 max-sm:p-3 sm:p-5 dark:bg-emerald-500/5"
          :class="statusFilter === 'available'
            ? 'border-emerald-500 ring-2 ring-emerald-500'
            : 'border-emerald-200 dark:border-emerald-500/20'"
        >
          <span class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600 sm:flex dark:bg-emerald-500/15 dark:text-emerald-300">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700/80 sm:text-[11px] dark:text-emerald-300/70">Available</p>
            <p class="text-xl font-extrabold tabular-nums sm:text-2xl text-emerald-600 dark:text-emerald-400">{{ counts.available }}</p>
          </div>
        </button>

        <button
          type="button"
          @click="setStatus('booked')"
          class="flex items-center gap-2 rounded-2xl border bg-rose-50/60 p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 max-sm:p-3 sm:p-5 dark:bg-rose-500/5"
          :class="statusFilter === 'booked'
            ? 'border-rose-500 ring-2 ring-rose-500'
            : 'border-rose-200 dark:border-rose-500/20'"
        >
          <span class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-600 sm:flex dark:bg-rose-500/15 dark:text-rose-300">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-rose-700/80 sm:text-[11px] dark:text-rose-300/70">Booked</p>
            <p class="text-xl font-extrabold tabular-nums sm:text-2xl text-rose-600 dark:text-rose-400">
              {{ counts.booked }}
              <span v-if="counts.pending > 0" class="block text-[11px] font-bold text-amber-600 sm:inline dark:text-amber-400">({{ counts.pending }} pending)</span>
            </p>
          </div>
        </button>
      </div>

      <div class="grid items-start gap-5" :class="selectedSlotIds.length ? 'pb-24' : ''">
        <!-- ============ SLOTS ============ -->
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-5 dark:border-slate-700 dark:bg-slate-800">
          <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-slate-800 dark:text-white">
              {{ statusFilter === 'available' ? 'Available slots' : statusFilter === 'booked' ? 'Booked slots' : 'Pick a time slot' }}
              <span class="ml-1 text-xs font-semibold text-slate-500 dark:text-slate-400">({{ slots.length }})</span>
            </h2>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
              <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Available</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Pending / On hold</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-500"></span>Booked</span>
            </div>
          </div>

          <!-- Ground filter -->
          <div v-if="grounds.length" class="mb-3 flex flex-wrap gap-2">
            <button
              v-if="grounds.length > 1"
              type="button"
              @click="setGround('all')"
              class="min-w-0 max-w-full grow truncate rounded-full border px-3 py-2 text-center text-xs font-bold transition min-[480px]:grow-0 sm:px-4 sm:py-1.5"
              :class="selectedGround === 'all'
                ? 'border-brand-600 bg-brand-600 text-white'
                : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
            >
              All ({{ groundTotal('all') }})
            </button>
            <button
              v-for="g in grounds"
              :key="g.id"
              type="button"
              @click="setGround(g.id)"
              class="min-w-0 max-w-full grow truncate rounded-full border px-3 py-2 text-center text-xs font-bold transition min-[480px]:grow-0 sm:px-4 sm:py-1.5"
              :class="selectedGround === String(g.id) || grounds.length === 1
                ? 'border-brand-600 bg-brand-600 text-white'
                : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
            >
              {{ g.name }} ({{ groundTotal(g.id) }})
            </button>
          </div>

          <div v-if="sports.length > 1" class="mb-3 flex flex-wrap gap-2">
            <button
              type="button"
              @click="setSport('all')"
              class="min-w-0 max-w-full grow truncate rounded-full border px-3 py-2 text-center text-xs font-bold transition min-[480px]:grow-0 sm:px-4 sm:py-1.5"
              :class="selectedSport === 'all'
                ? 'border-brand-600 bg-brand-600 text-white'
                : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
            >
              All ({{ sportTotal('all') }})
            </button>
            <button
              v-for="s in sports"
              :key="s.id"
              type="button"
              @click="setSport(s.id)"
              class="min-w-0 max-w-full grow truncate rounded-full border px-3 py-2 text-center text-xs font-bold transition min-[480px]:grow-0 sm:px-4 sm:py-1.5"
              :class="selectedSport === String(s.id)
                ? 'border-brand-600 bg-brand-600 text-white'
                : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
            >
              {{ s.name }} ({{ sportTotal(s.id) }})
            </button>
          </div>

          <p v-if="closed" class="rounded-xl bg-amber-50 p-6 text-center text-sm font-semibold text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">
            Booking is closed on this date. Pick another date.
          </p>

          <p v-else-if="!slots.length" class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-600 dark:text-slate-400">
            {{ emptyText }}
          </p>

          <div
            v-else
            class="grid grid-cols-1 gap-2.5 transition-opacity min-[400px]:grid-cols-2 sm:gap-3 sm:[grid-template-columns:repeat(auto-fill,minmax(190px,1fr))]"
            :class="filtering ? 'opacity-50' : ''"
          >
            <button
              v-for="slot in slots"
              :key="slot.id"
              type="button"
              :disabled="locked(slot)"
              @click="pickSlot(slot)"
              class="group relative min-w-0 overflow-hidden rounded-xl border p-3 pl-4 text-left transition sm:p-4 sm:pl-5"
              :class="[
                locked(slot)
                  ? 'cursor-not-allowed border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900/40'
                  : selectedSlotIds.includes(slot.id)
                    ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-600 dark:bg-brand-500/10'
                    : isSelectable(slot)
                      ? 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-brand-400 hover:shadow-md dark:border-slate-600 dark:bg-slate-800 dark:hover:border-brand-400'
                      : 'cursor-not-allowed border-slate-200 bg-slate-50 opacity-50 dark:border-slate-700 dark:bg-slate-900/40',
              ]"
            >
              <!-- status accent bar -->
              <span
                class="absolute inset-y-0 left-0 w-1.5"
                :class="slot.booked
                  ? (slot.booking_status === 'pending' ? 'bg-amber-500' : 'bg-rose-500')
                  : slot.is_held ? 'bg-amber-500'
                  : selectedSlotIds.includes(slot.id) ? 'bg-brand-600' : 'bg-emerald-500'"
              ></span>

              <div class="flex items-center justify-between gap-2">
                <span class="truncate text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                  {{ slot.ground_name ? slot.ground_name + ' · ' : '' }}{{ slot.sport_name || 'No sport' }}
                </span>
                <span
                  v-if="selectedSlotIds.includes(slot.id)"
                  class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white"
                >
                  <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                </span>
                <span
                  v-else
                  class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
                  :class="slot.booked
                    ? (slot.booking_status === 'pending'
                        ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
                        : 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300')
                    : slot.is_held
                      ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'
                      : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'"
                >
                  {{ slot.booked ? (slot.booking_status === 'pending' ? 'Pending' : 'Booked') : slot.is_held ? 'On hold · ' + fmtWait(heldRemaining(slot)) : 'Available' }}
                </span>
              </div>

              <p class="mt-2 text-base font-extrabold leading-tight sm:mt-2.5 sm:text-[17px] text-slate-800 dark:text-white" :class="locked(slot) ? 'opacity-60' : ''">
                {{ fmt12(slot.start_time) }} – {{ fmt12(slot.end_time) }}
              </p>

              <p v-if="slot.is_held" class="mt-1 text-[11px] font-semibold text-amber-600 dark:text-amber-400">Someone is booking this now</p>

              <div class="mt-2 flex items-center justify-between gap-2">
                <p class="text-sm font-extrabold text-brand-600 dark:text-brand-400" :class="locked(slot) ? 'opacity-60' : ''">
                  <s v-if="slot.old_price" class="mr-1 text-xs font-semibold text-slate-400">৳{{ slot.old_price }}</s>৳{{ slot.price }}
                  <span v-if="slot.offer_percent" class="ml-1 rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">{{ slot.offer_percent }}% OFF</span>
                </p>
                <p v-if="slot.booked && slot.booked_by_name" class="min-w-0 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                  👤 {{ slot.booked_by_name }}<span v-if="slot.blocked_by_other_sport"> · other sport</span>
                </p>
              </div>
            </button>
          </div>

          <p v-if="form.errors.slot_ids" class="mt-4 text-sm font-semibold text-red-500">{{ form.errors.slot_ids }}</p>
        </section>

        <!-- ============ FORM ============ -->
        <Teleport to="body">
        <div
          v-if="showForm"
          class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-900/60 backdrop-blur-[2px] sm:items-center sm:p-4"
          @click.self="closeForm"
        >
        <section
          role="dialog"
          aria-modal="true"
          class="max-h-[92dvh] w-full overflow-y-auto overscroll-contain rounded-t-3xl border border-slate-200 bg-white p-4 shadow-2xl sm:max-w-lg sm:rounded-2xl sm:p-6 dark:border-slate-700 dark:bg-slate-800"
          style="padding-bottom: max(1rem, env(safe-area-inset-bottom))"
        >
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-base font-bold text-slate-800 dark:text-white">Customer details</h2>
            <button type="button" @click="closeForm" class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700" aria-label="Close">✕</button>
          </div>

          <!-- Selected slots summary -->
          <div
            class="mt-3 rounded-xl border border-dashed p-4 text-sm"
            :class="selectedSlotIds.length ? 'border-brand-300 bg-brand-50 dark:border-brand-500/40 dark:bg-brand-500/10' : 'border-slate-300 dark:border-slate-600'"
          >
            <template v-if="selectedSlotIds.length">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate font-bold text-slate-800 dark:text-white">
                    {{ selectedSlotIds.length }} slot{{ selectedSlotIds.length > 1 ? 's' : '' }} selected
                  </p>
                  <p v-if="selectedGroundName" class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ selectedGroundName }}</p>
                  <p class="mt-1 text-slate-600 dark:text-slate-300">{{ form.date }}</p>
                  <p class="font-extrabold text-slate-800 dark:text-white">
                    {{ fmt12(rangeStart.start_time) }} – {{ fmt12(rangeEnd.end_time) }}
                  </p>
                </div>
                <div class="flex flex-col items-end gap-1">
                  <p class="shrink-0 text-lg font-extrabold text-brand-600 dark:text-brand-400">৳{{ isFree ? 0 : grandTotal }}</p>
                  <p v-if="form.days > 1 && !isFree" class="-mt-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400"><template v-if="grandTotal === totalPrice * okDayCount">৳{{ totalPrice }} × </template>{{ okDayCount }} day{{ okDayCount > 1 ? 's' : '' }}</p>
                  <button type="button" @click="clearSelection" class="text-[11px] font-semibold text-red-500 hover:underline">
                    Clear
                  </button>
                </div>
              </div>
            </template>
            <p v-else class="text-center text-slate-500 dark:text-slate-400">Pick one or more continuous slots.</p>
          </div>

          <!-- ✅ Ek sathe onek din book -->
          <div v-if="selectedSlotIds.length" class="mt-3 rounded-xl border border-slate-200 p-3 dark:border-slate-600">
            <div class="flex items-center justify-between gap-2">
              <label class="text-xs font-bold text-slate-700 dark:text-slate-200">Book for how many days?</label>
              <div class="inline-flex items-center overflow-hidden rounded-lg border border-slate-200 dark:border-slate-600">
                <button type="button" @click="setDays(form.days - 1)" :disabled="form.days <= 1" class="h-9 w-9 text-lg font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-40 dark:text-slate-200 dark:hover:bg-slate-700" aria-label="Fewer days">−</button>
                <input
                  :value="form.days"
                  @change="setDays($event.target.value); $event.target.value = form.days"
                  type="number" min="1" :max="MAX_DAYS" inputmode="numeric"
                  class="h-9 w-14 border-x border-slate-200 bg-transparent px-0 text-center text-base font-bold tabular-nums text-slate-800 outline-none [appearance:textfield] sm:text-sm dark:border-slate-600 dark:text-white [&::-webkit-inner-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:m-0 [&::-webkit-outer-spin-button]:appearance-none"
                />
                <button type="button" @click="setDays(form.days + 1)" :disabled="form.days >= MAX_DAYS" class="h-9 w-9 text-lg font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-40 dark:text-slate-200 dark:hover:bg-slate-700" aria-label="More days">+</button>
              </div>
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
              <button
                v-for="n in [1, 3, 7, 10, 14]"
                :key="n"
                type="button"
                @click="setDays(n)"
                class="rounded-full border px-3 py-1 text-[11px] font-bold transition"
                :class="form.days === n
                  ? 'border-brand-600 bg-brand-600 text-white'
                  : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
              >
                {{ n === 1 ? '1 day' : n + ' days' }}
              </button>
            </div>

            <template v-if="form.days > 1">
              <p class="mt-3 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                {{ checkingDays ? 'Checking availability…' : 'Starting ' + form.date + ' · same time every day' }}
              </p>
              <div v-if="dayChecks.length" class="mt-2 grid grid-cols-2 gap-1.5 min-[420px]:grid-cols-3 xl:grid-cols-2 2xl:grid-cols-3">
                <div
                  v-for="d in dayChecks"
                  :key="d.date"
                  class="rounded-lg border px-2 py-1.5 text-[11px] font-bold leading-tight"
                  :class="d.ok
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300'
                    : 'border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300'"
                >
                  {{ d.label }}
                  <span class="block font-semibold opacity-80">{{ d.ok ? '✓ Free' : '✕ ' + reasonText(d.reason) }}</span>
                </div>
              </div>
              <p v-if="dayChecks.length" class="mt-2 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                {{ okDayCount }} of {{ form.days }} day{{ form.days > 1 ? 's' : '' }} available — unavailable days will be skipped.
              </p>
              <p v-if="dayChecks.length && !okDayCount" class="mt-1 text-[11px] font-bold text-rose-600">These slots are not free on any of the selected days.</p>
            </template>
          </div>

          <form class="mt-4 space-y-3.5" @submit.prevent="submit">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Name</label>
              <input
                v-model="form.name"
                type="text"
                placeholder="Customer name"
                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2.5 text-base text-slate-800 outline-none transition focus:border-brand-500 sm:text-sm focus:bg-white focus:ring-2 focus:ring-brand-500/20 dark:border-slate-600 dark:bg-slate-900/30 dark:text-white"
              />
              <p v-if="form.errors.name" class="mt-1 text-xs text-red-500">{{ form.errors.name }}</p>
            </div>

            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Mobile number</label>
              <input
                v-model="form.phone"
                type="tel"
                inputmode="numeric"
                maxlength="11"
                placeholder="01XXXXXXXXX"
                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2.5 text-base text-slate-800 outline-none transition focus:border-brand-500 sm:text-sm focus:bg-white focus:ring-2 focus:ring-brand-500/20 dark:border-slate-600 dark:bg-slate-900/30 dark:text-white"
              />
              <p v-if="form.errors.phone" class="mt-1 text-xs text-red-500">{{ form.errors.phone }}</p>
            </div>

            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Payment method</label>
              <div class="grid grid-cols-2 gap-2" :class="canFree ? 'min-[380px]:grid-cols-5' : 'min-[380px]:grid-cols-4'">
                <button
                  v-for="p in paymentOptions"
                  :key="p.value"
                  type="button"
                  @click="form.payment_method = p.value"
                  class="rounded-lg border px-2 py-2 text-xs font-bold transition"
                  :class="form.payment_method === p.value
                    ? 'border-brand-600 bg-brand-600 text-white'
                    : 'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
                >
                  {{ p.label }}
                </button>
              </div>
              <p v-if="form.errors.payment_method" class="mt-1 text-xs text-red-500">{{ form.errors.payment_method }}</p>
            </div>

            <div v-if="form.payment_method !== 'cash' && !isFree">
              <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Transaction ID (optional)</label>
              <input
                v-model="form.transaction_id"
                type="text"
                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2.5 text-base uppercase text-slate-800 outline-none transition focus:border-brand-500 sm:text-sm focus:bg-white focus:ring-2 focus:ring-brand-500/20 dark:border-slate-600 dark:bg-slate-900/30 dark:text-white"
              />
              <p v-if="form.errors.transaction_id" class="mt-1 text-xs text-red-500">{{ form.errors.transaction_id }}</p>
            </div>

            <div v-if="isFree" class="space-y-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 dark:border-emerald-500/30 dark:bg-emerald-500/10">
              <p class="text-sm font-extrabold text-emerald-700 dark:text-emerald-300">Free booking · ৳0</p>
              <p class="text-xs text-emerald-800 dark:text-emerald-200">No money is counted in income, dues or reports. The slot stays booked.</p>
              <input
                v-model="form.free_reason"
                type="text"
                maxlength="200"
                placeholder="Reason (optional), e.g. owner's guest"
                aria-label="Reason for free booking"
                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-base text-slate-800 placeholder-slate-400 outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"
              />
              <p v-if="form.errors.amount" class="text-xs text-red-500">{{ form.errors.amount }}</p>
            </div>

            <div v-else>
              <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Amount received (৳)</label>
              <input
                v-model="form.amount"
                type="number"
                min="0"
                step="1"
                class="w-full rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2.5 text-base font-bold text-slate-800 outline-none transition focus:border-brand-500 sm:text-sm focus:bg-white focus:ring-2 focus:ring-brand-500/20 dark:border-slate-600 dark:bg-slate-900/30 dark:text-white"
              />
              <p v-if="form.errors.amount" class="mt-1 text-xs text-red-500">{{ form.errors.amount }}</p>

              <div v-if="grandTotal" class="mt-2 rounded-xl border border-slate-200 p-3 dark:border-slate-600">
                <div class="flex items-center justify-between gap-3 text-xs font-semibold text-slate-500 dark:text-slate-400">
                  <span>
                    Minimum advance
                    <template v-if="advance.mode === 'percent' && advance.value < 100">({{ advance.value }}%)</template>
                    <template v-if="advance.mode === 'fixed'">(৳{{ advance.value }}/hour)</template>
                  </span>
                  <span class="font-bold text-slate-800 dark:text-white">৳{{ requiredAdvance }}</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                  <button
                    v-for="o in [...new Set([requiredAdvance, grandTotal])]"
                    :key="o"
                    type="button"
                    @click="form.amount = o"
                    class="rounded-full border px-3 py-1 text-[11px] font-bold transition"
                    :class="Number(form.amount) === o
                      ? 'border-brand-600 bg-brand-600 text-white'
                      : 'border-slate-200 text-slate-600 dark:border-slate-600 dark:text-slate-300'"
                  >
                    {{ o === grandTotal ? 'Full' : 'Advance' }} ৳{{ o }}
                  </button>
                </div>
                <div class="mt-2 flex items-center justify-between text-sm font-extrabold">
                  <span class="text-emerald-600">Paid ৳{{ paidNow }}</span>
                  <span :class="dueNow ? 'text-rose-600' : 'text-slate-500'">Due ৳{{ dueNow }}</span>
                </div>
                <p v-if="paidNow < requiredAdvance" class="mt-1 text-[11px] font-semibold text-amber-600">Less than the minimum advance.</p>
                <p v-if="dueNow" class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">The due amount goes to the Due list.</p>
              </div>
            </div>

            <p v-if="form.errors.date" class="text-xs font-semibold text-red-500">{{ form.errors.date }}</p>

            <button
              type="submit"
              :disabled="form.processing || checking || checkingDays || !form.slot_ids.length || closed || (form.days > 1 && dayChecks.length > 0 && !okDayCount)"
              class="w-full rounded-xl bg-brand-600 px-4 py-3 text-sm font-bold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none"
            >
              {{ checking ? 'Checking…' : form.processing ? 'Booking…' : (isFree ? 'Confirm free booking' : 'Confirm booking') + (form.days > 1 ? ' · ' + okDayCount + ' days' : '') }}
            </button>
          </form>
        </section>
        </div>
        </Teleport>
      </div>

      <!-- ✅ Slot select korle niche bar — "Book now" chaple popup khole, scroll korte hobe na -->
      <div
        v-if="selectedSlotIds.length && !showForm"
        class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-4 py-3 shadow-[0_-8px_24px_rgba(15,23,42,0.12)] backdrop-blur lg:left-64 dark:border-slate-700 dark:bg-slate-900/95"
        style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))"
      >
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="truncate text-xs font-bold text-slate-800 dark:text-white">
              {{ selectedSlotIds.length }} slot{{ selectedSlotIds.length > 1 ? 's' : '' }} · {{ fmt12(rangeStart.start_time) }} – {{ fmt12(rangeEnd.end_time) }}
              <span v-if="selectedGroundName" class="font-semibold text-slate-500"> · {{ selectedGroundName }}</span>
            </p>
            <p class="text-base font-extrabold text-brand-600 dark:text-brand-400">৳{{ isFree ? 0 : grandTotal }}</p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <button type="button" @click="clearSelection" class="rounded-xl px-2.5 py-2.5 text-sm font-semibold text-slate-500 hover:bg-slate-100 sm:px-3 dark:text-slate-300 dark:hover:bg-slate-800">Clear</button>
            <button type="button" @click="openForm" class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 active:scale-95 sm:px-6">Book now</button>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>