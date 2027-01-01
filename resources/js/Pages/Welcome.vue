<script setup>
import { lockScroll } from '@/scrollLock'
import { ref, shallowRef, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { Link, Head, router, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PublicFooter from '@/Layouts/PublicFooter.vue'
import VisitorCounter from '@/Components/VisitorCounter.vue'

const props = defineProps({
  visitorStats: { type: Object, default: () => ({ today: 0, week: 0, month: 0, year: 0, total: 0 }) },
  countVisit: { type: Boolean, default: false },
  hasLateSlots: { type: Boolean, default: false },
  today:          { type: String,  default: '' },
  selectedDate:   { type: String,  default: '' },
  closed:         { type: Boolean, default: false },
  closedReason:   { type: String,  default: '' },
  closures:       { type: Array,   default: () => [] },
  gateways:       { type: Array,   default: () => [] }, // online payment chalu provider
  closedHours:    { type: Array,   default: () => [] }, // shudhu kichu somoy bondho
  slots:          { type: Array,   default: () => [] },
  availableCount: { type: Number,  default: 0 },
  galleryImages:  { type: Array,   default: () => [] },
  // booking drawer e optional category select er jonno
  sports:         { type: Array,   default: () => [] },
  // GROUND: active ground list
  grounds:        { type: Array,   default: () => [] },
  // LOCATION: backend theke distinct location list + selected location
  locations:        { type: Array,  default: () => [] },
  selectedLocation: { type: String, default: '' },
  // PLAYERS / FUTSAL SIZE + STARTING PRICE: backend theke (location select korle oi ground er)
  playersLabel:   { type: String,            default: '' },
  startingPrice:  { type: [Number, String],  default: null },
  offers:         { type: Array,   default: () => [] },
  // server er (Asia/Dhaka) ajker date + ekhon koyta minute (shomoy chole gele slot remove korar jonno)
  serverToday:    { type: String,  default: '' },
  nowMinutes:     { type: Number,  default: 0 },
  // ⏳ server er unix time (second) — hold er absolute expiry (held_until) er sathe milanor jonno
  serverTime:     { type: Number,  default: 0 },
  // 💰 advance payment rule (admin backend theke): { mode: 'percent'|'fixed', value }
  advance:        { type: Object,  default: () => ({ mode: 'percent', value: 100 }) },
})

// ---------- LOGO / FAVICON ----------
const page = usePage()
const settings = computed(() => {
  const p = page.props || {}
  return p.settings || p.siteSettings || p.site || p.websiteSettings || {}
})

const parseJson = (val, fallback) => {
  if (val === null || val === undefined || val === '') return fallback
  if (typeof val !== 'string') return val
  try { const parsed = JSON.parse(val); return parsed ?? fallback } catch { return fallback }
}

const logoUrl = computed(() => {
  const raw = settings.value.logo || settings.value.site_logo || settings.value.logo_url || ''
  if (!raw) return ''
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
})

const siteName = computed(
  () => settings.value.site_name || settings.value.app_name || settings.value.name || 'Indoor Booking'
)

// Location: backend (settings.address), na thakle ager default text
const locationText = computed(() => {
  const raw = String(settings.value.address || '').trim()
  if (!raw) return ''
  return raw.replace(/\s*[\r\n]+\s*/g, ', ')
})

const faviconType = computed(() => {
  const ext = (logoUrl.value.split('?')[0].split('.').pop() || '').toLowerCase()
  if (ext === 'svg') return 'image/svg+xml'
  if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
  if (ext === 'webp') return 'image/webp'
  if (ext === 'ico') return 'image/x-icon'
  return 'image/png'
})

// ⚡ chhoto size (faster load)
const defaultHeroImage = 'https://images.unsplash.com/photo-1522778119026-d647f0596c20?q=65&w=1400&auto=format&fit=crop'
const heroFailed = ref(false)
const heroImage = computed(() => {
  const raw = settings.value.hero_image || settings.value.hero_bg || settings.value.hero_background || ''
  if (!raw || heroFailed.value) return defaultHeroImage
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
})

// Featured Venue image: backend (settings.featured_venue_image), na thakle ba fail hole Unsplash fallback
const arenaFallback = 'https://images.unsplash.com/photo-1522778119026-d647f0596c20?q=65&w=1000&auto=format&fit=crop'
const arenaFailed = ref(false)
const arenaImage = computed(() => {
  const raw = settings.value.featured_venue_image || ''
  if (!raw || arenaFailed.value) return arenaFallback
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
})

// ⚡ default (Unsplash) image e mobile er jonno chhoto version — kom data, fast load
const heroSrcset = computed(() =>
  heroImage.value === defaultHeroImage
    ? `${defaultHeroImage.replace('w=1400', 'w=800')} 800w, ${defaultHeroImage} 1400w`
    : undefined
)
const arenaSrcset = computed(() =>
  arenaImage.value === arenaFallback
    ? `${arenaFallback.replace('w=1000', 'w=600')} 600w, ${arenaFallback} 1000w`
    : undefined
)

const galleryTrackItems = computed(() => {
  const list = props.galleryImages || []
  if (!list.length) return []
  if (list.length === 1) return list.map((image, i) => ({ image, key: `single-${image.id}-${i}` }))
  const minItems = 8
  const repeat = Math.max(1, Math.ceil(minItems / list.length))
  const out = []
  for (let r = 0; r < repeat * 2; r++) {
    list.forEach((image, i) => out.push({ image, key: `r${r}-i${i}-${image.id}` }))
  }
  return out
})

// -------- SCROLL REVEAL --------
let revealObserver = null
const getRevealObserver = () => {
  if (revealObserver || typeof IntersectionObserver === 'undefined') return revealObserver
  revealObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('cf-in')
          revealObserver.unobserve(entry.target)
        }
      })
    },
    { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
  )
  return revealObserver
}

const vReveal = {
  mounted(el, binding) {
    if (typeof window === 'undefined') return
    const obs = getRevealObserver()
    if (!obs || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    el.classList.add('cf-reveal')
    if (binding.arg) el.classList.add('cf-reveal-' + binding.arg)
    if (binding.value) el.style.animationDelay = `${binding.value}ms`
    obs.observe(el)
  },
  unmounted(el) {
    if (revealObserver) revealObserver.unobserve(el)
  },
}

// ⚡ Progress bar — Vue re-render chhara direct DOM e set kori (scroll smooth hoy)
const progressEl = ref(null)
let scrollTicking = false
const updateProgress = () => {
  scrollTicking = false
  if (!progressEl.value) return
  const max = document.documentElement.scrollHeight - window.innerHeight
  const p = max > 0 ? Math.min(1, window.scrollY / max) : 0
  progressEl.value.style.transform = `scaleX(${p})`
}
const onScroll = () => {
  if (scrollTicking) return
  scrollTicking = true
  requestAnimationFrame(updateProgress)
}

const fmt12 = (t) => {
  if (!t) return ''
  const str = String(t).trim()
  if (/am|pm/i.test(str)) return str.toUpperCase()
  const m = str.match(/^(\d{1,2}):(\d{2})/)
  if (!m) return str
  let h = parseInt(m[1], 10)
  const min = m[2]
  const ap = h >= 12 ? 'PM' : 'AM'
  h = h % 12 || 12
  return `${h}:${min} ${ap}`
}

const slotState = (slot) => {
  if (slot.is_past) return { key: 'past', label: 'Past' }
  if (slot.booking_status === 'confirmed') return { key: 'booked',    label: 'Booked',    badge: 'cf-st-booked' }
  if (slot.booking_status === 'pending')   return { key: 'pending',   label: 'Pending',   badge: 'cf-st-pen' }
  // 🔒 onno keu ei slot e booking korche (hold) — click kora jabe na
  if (slot.is_held) return { key: 'held', label: 'On hold', badge: 'cf-st-pen' }
  if (slot.booking_status === 'cancelled') return { key: 'available', label: 'Available', badge: 'cf-st-ok'  }
  if (slot.is_booked || slot.available === false) return { key: 'booked', label: 'Booked', badge: 'cf-st-booked' }
  return { key: 'available', label: 'Available', badge: 'cf-st-ok' }
}

// Booked / Pending / Past onujayi tile, dot ar status label er class
const slotTileClass = (slot) => {
  const k = slotState(slot).key
  if (k === 'available') return 'cf-tile-on'
  if (k === 'booked') return 'cf-tile-booked'
  if (k === 'pending' || k === 'held') return 'cf-tile-pending'
  return 'cf-tile-off'
}
const slotDotClass = (slot) => {
  const k = slotState(slot).key
  if (k === 'available') return 'cf-dot-ok'
  if (k === 'booked') return 'cf-dot-booked'
  if (k === 'pending' || k === 'held') return 'cf-dot-pen'
  return 'cf-dot-off'
}
const slotStatusClass = (slot) => {
  const k = slotState(slot).key
  if (k === 'booked') return 'cf-st-booked'
  if (k === 'pending' || k === 'held') return 'cf-st-pen'
  return 'cf-st-off'
}

const bookedByName = (slot) => slot?.booked_by_name || ''

// -------- DATE SELECTOR --------
// local (device) date — UTC noy, tai Bangladesh e raat/bhor e date bhul hobe na
const todayIso = (() => {
  const d = new Date()
  const mm = String(d.getMonth() + 1).padStart(2, '0')
  const dd = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${mm}-${dd}`
})()
const currentDate   = ref(props.selectedDate || todayIso)
const currentLocation = ref(props.selectedLocation || '') // LOCATION: selected location (backend filter)
const loadingSlots  = ref(false)
const localSlots    = shallowRef(props.slots || []) // ⚡ shallow — boro list e reactivity kom lage
const localClosed   = ref(props.closed)
const localClosedReason = ref(props.closedReason)
const localClosures = ref(props.closures || [])
const localClosedHours = ref(props.closedHours || [])
const localCount    = ref(props.availableCount || 0)
const displayLabel  = ref(props.today)

// ---------- 🔒 SLOT HOLD (token + headers) ----------
// Prottek browser tab er ekta unique token. Server ei token diye bujhe kon hold ta "amar", kon ta "onno er".
const genToken = () =>
  (typeof crypto !== 'undefined' && crypto.randomUUID)
    ? crypto.randomUUID()
    : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)
const holdToken = genToken()
const HOLD_URL = '/slots/hold'
const RELEASE_URL = '/slots/release'

// ⚡ Background slot list refresh er interval (ager 5s chhilo — server er chap kombe)
const POLL_INTERVAL_MS = 20000

const xsrfToken = () => {
  if (typeof document === 'undefined') return ''
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return m ? decodeURIComponent(m[1]) : ''
}
const holdHeaders = () => ({
  Accept: 'application/json',
  'Content-Type': 'application/json',
  'X-Requested-With': 'XMLHttpRequest',
  'X-XSRF-TOKEN': xsrfToken(),
  'X-Hold-Token': holdToken,
})
// ---------- /SLOT HOLD (token + headers) ----------

// LOCATION: dropdown er list — backend theke, na ashle ground list theke
const locationOptions = computed(() => {
  if (props.locations && props.locations.length) return props.locations
  const set = new Set()
  ;(props.grounds || []).forEach((g) => {
    const l = String(g.location || '').trim()
    if (l) set.add(l)
  })
  return [...set].sort()
})

// LOCATION: hero / field chip e dekhanor location (select kora thakle seta, na hole settings address)
const activeLocationText = computed(() => currentLocation.value || locationText.value)

// ---------- PLAYERS / FUTSAL SIZE (backend) ----------
// Backend theke ashe: location select na thakle settings er default_players, select korle oi ground er players
// Jemon "6 v 6" ba "6 v 6 / 7 v 7"
const playersList = computed(() => {
  const raw = String(props.playersLabel || settings.value.default_players || '').trim()
  const list = raw.split('/').map((s) => s.trim()).filter(Boolean)
  return list.length ? list : ['5 v 5']
})
// "6 v 6" → "6v6" (badge / chip er jonno)
const playersCompact = computed(() => playersList.value.map((p) => p.replace(/\s+/g, '')).join(' / '))

// ---------- STARTING FROM PRICE (backend) ----------
const hasStartingPrice = computed(() => {
  const v = props.startingPrice
  return v !== null && v !== undefined && v !== '' && !Number.isNaN(Number(v))
})
const startingPriceText = computed(() => {
  const n = Number(props.startingPrice)
  return Number.isInteger(n) ? String(n) : n.toFixed(2)
})

// ---------- ⏳ HOLD COUNTDOWN (onno keu hold korle koto khon w8 korte hobe) ----------
// Backend slot e held_until (absolute unix timestamp) pathay + response e serverTime.
// Client server er sathe clock offset hishab kore, tai bar bar slot list na tanleo countdown thik cholbe.
// (held_until na ashle purono held_seconds + slotsAt diye fallback)
const slotsAt  = ref(Date.now())
const heldTick = ref(Date.now())
const serverOffsetMs = ref(0) // server time - device time (ms)
let heldTimer = null
let lastExpiryFetch = 0

// server er unix time (second) theke device er sathe offset set kori
const setServerTime = (sec) => {
  const n = Number(sec)
  if (!n) return
  serverOffsetMs.value = n * 1000 - Date.now()
}

const heldRemaining = (slot) => {
  if (!slot || !slot.is_held) return 0
  // ✅ absolute expiry: hold shesh howar server timestamp - ekhon er server time
  if (slot.held_until) {
    const serverNowSec = (heldTick.value + serverOffsetMs.value) / 1000
    return Math.max(0, Math.ceil(Number(slot.held_until) - serverNowSec))
  }
  // fallback (purono behaviour)
  const passed = Math.floor((heldTick.value - slotsAt.value) / 1000)
  return Math.max(0, Number(slot.held_seconds || 0) - passed)
}
// 272 → "4:32"
const fmtWait = (sec) => {
  const s = Math.max(0, Number(sec) || 0)
  const m = Math.floor(s / 60)
  const r = String(s % 60).padStart(2, '0')
  return `${m}:${r}`
}
// slot er niche status text: "On hold · 4:32"
const statusText = (slot) => {
  const st = slotState(slot)
  if (st.key === 'past') return 'Passed'
  if (st.key === 'held') return `${st.label} · ${fmtWait(heldRemaining(slot))}`
  return st.label
}

const hasHeld = computed(() => (localSlots.value || []).some((s) => s && s.is_held))
const stopHeldTimer = () => {
  if (heldTimer) { clearInterval(heldTimer); heldTimer = null }
}

// ⏳ kono held slot er countdown 0 hole ekbar-i quietly list refresh (slot ta abar "Available" hobe)
// (3 second er gap — hold renew hole bar bar fetch na hoy)
const checkHeldExpiry = () => {
  if (typeof document === 'undefined' || document.hidden) return
  const expired = (localSlots.value || []).some((s) => s && s.is_held && s.held_until && heldRemaining(s) <= 0)
  if (!expired) return
  const t = Date.now()
  if (t - lastExpiryFetch < 3000) return
  lastExpiryFetch = t
  if (loadingSlots.value || submitting.value) return
  fetchSlots(currentDate.value, true)
}

// kono slot hold e thakle tokhon-i timer chole (onno shomoy kono extra render nai)
watch(
  hasHeld,
  (v) => {
    stopHeldTimer()
    if (v && typeof window !== 'undefined') {
      heldTick.value = Date.now()
      heldTimer = setInterval(() => {
        heldTick.value = Date.now()
        checkHeldExpiry()
      }, 1000)
    }
  },
  { immediate: true }
)
// ---------- /HOLD COUNTDOWN ----------

watch(() => props.slots, (val) => { localSlots.value = val || []; slotsAt.value = Date.now() })
watch(() => props.serverTime, (val) => setServerTime(val), { immediate: true })
watch(() => props.closed, (val) => { localClosed.value = !!val })
watch(() => props.closedReason, (val) => { localClosedReason.value = val || '' })
watch(() => props.closures, (val) => { localClosures.value = val || [] })
watch(() => props.closedHours, (val) => { localClosedHours.value = val || [] })
watch(() => props.availableCount, (val) => { localCount.value = Number(val) || 0 })
watch(() => props.selectedDate, (val) => { if (val) currentDate.value = val })
watch(() => props.selectedLocation, (val) => { currentLocation.value = val || '' })
watch(() => props.today, (val) => { if (val) displayLabel.value = val })

// ---------- TIME PASSED: shomoy chole gele slot remove ----------
// Booked na hole: start time chole gele remove.
// Booked hole: booking er end time (jemon 4-5pm hole 5pm) pore remove.
const serverToday = ref(props.serverToday || '')
const clockBase   = ref(Number(props.nowMinutes) || 0)
const clockAt     = ref(Date.now())
const calcNowMin  = () => clockBase.value + Math.floor((Date.now() - clockAt.value) / 60000)
const nowMin      = ref(calcNowMin())
let clockTimer = null

const setServerClock = (dateStr, minutes) => {
  if (!dateStr) return
  serverToday.value = dateStr
  clockBase.value   = Number(minutes) || 0
  clockAt.value     = Date.now()
  nowMin.value      = calcNowMin()
}
watch(() => [props.serverToday, props.nowMinutes], ([d, m]) => setServerClock(d, m))

const isSlotGone = (slot) => {
  if (!serverToday.value || currentDate.value !== serverToday.value) return false
  const key   = slotState(slot).key
  const start = toMinutes(slot.start_time)
  const end   = slotEndMin(slot)
  if (start === null || end === null) return false
  return key === 'booked' || key === 'pending' ? end <= nowMin.value : start <= nowMin.value
}

// ✅ active slot check (backend theke asa flag)
const isSlotActive = (slot) => {
  if (slot.is_active === false) return false
  if (slot.active === false) return false
  if (slot.status === 'inactive') return false
  return true
}

// category wise group nai, shob active slot ek sathe
// shomoy chole gelo je slot, segulo ar dekhabe na
const activeSlots = computed(() => localSlots.value.filter((s) => isSlotActive(s) && !isSlotGone(s)))

// hero card er "X slots available" — shomoy cholar sathe sathe update hoy
const availableNow = computed(() => activeSlots.value.filter((s) => slotState(s).key === 'available').length)

// ---------- GROUND WISE SECTIONS ----------
// slot gulo ground onujayi group kore (ground list er order onujayi)
const groundGroups = computed(() => {
  const map = new Map()
  activeSlots.value.forEach((s) => {
    const key = s.ground_id ?? 0
    if (!map.has(key)) map.set(key, [])
    map.get(key).push(s)
  })

  const groups = []
  ;(props.grounds || []).forEach((g) => {
    if (map.has(g.id)) {
      groups.push({ id: g.id, name: g.name, location: g.location || '', slots: map.get(g.id) })
      map.delete(g.id)
    }
  })
  map.forEach((slots, key) => {
    groups.push({ id: key, name: slots[0]?.ground_name || 'Ground', location: slots[0]?.ground_location || '', slots })
  })
  // 🔒 bondho court gulo (name + reason shoho) — slot na thakleo section dekhabe
  const have = new Set(groups.map((g) => g.id))
  ;(localClosures.value || []).forEach((c) => {
    if (have.has(c.id)) return
    groups.push({ id: c.id, name: c.name, location: c.location || '', slots: [], closedReason: c.reason || '', isClosed: true })
  })
  return groups
})

// 2 ba tar beshi ground e slot thakle ground er name diye alada section dekhabe
const showGroundGroups = computed(() => groundGroups.value.length > 1 || (localClosures.value || []).length > 0)

const slotSections = computed(() => {
  if (!showGroundGroups.value) {
    // single ground: heading nei, tai shudhu location line dekhabo
    const loc = groundGroups.value[0]?.location || activeSlots.value[0]?.ground_location || ''
    return [{ id: 'all', name: '', location: loc, availableCount: 0, slots: activeSlots.value }]
  }
  return groundGroups.value.map((g) => ({
    ...g,
    availableCount: g.slots.filter((s) => slotState(s).key === 'available').length,
  }))
})
// ---------- /GROUND WISE SECTIONS ----------

const formatLabel = (dateStr) => {
  if (!dateStr) return ''
  try {
    const d = new Date(dateStr + 'T00:00:00')
    return d.toLocaleDateString('en-US', {
      weekday: 'short', month: 'short', day: '2-digit', year: 'numeric',
    })
  } catch { return dateStr }
}

// quiet = true hole "Loading slots…" dekhay na (background polling er jonno)
const fetchSlots = async (dateStr, quiet = false) => {
  if (!quiet) loadingSlots.value = true
  try {
    const locQuery = currentLocation.value ? `&location=${encodeURIComponent(currentLocation.value)}` : ''
    const res = await fetch(`/slots?date=${encodeURIComponent(dateStr)}${locQuery}`, {
      headers: { Accept: 'application/json', 'X-Hold-Token': holdToken },
    })
    if (!res.ok) throw new Error('HTTP ' + res.status)
    const data = await res.json()
    localSlots.value  = data.slots || []
    slotsAt.value     = Date.now()   // ⏳ hold countdown er base time
    setServerTime(data.serverTime)   // ⏳ server clock offset (held_until er jonno)
    localClosed.value = !!data.closed
    localClosedReason.value = data.closedReason || ''
    localClosures.value = data.closures || []
    localClosedHours.value = data.closedHours || []
    localCount.value  = Number(data.availableCount) || 0
    displayLabel.value = data.label || formatLabel(dateStr)
    setServerClock(data.serverToday, data.nowMinutes)
  } catch (e) {
    console.error('Slot fetch failed', e)
  } finally {
    if (!quiet) loadingSlots.value = false
  }
}

// Date / location change e backend theke je props gulo refresh hobe (partial reload)
const REFRESH_PROPS = [
  'slots', 'closed', 'closedReason', 'closures', 'closedHours', 'selectedDate', 'selectedLocation', 'today', 'availableCount',
  'offers', 'playersLabel', 'startingPrice', // players / futsal size + starting price (location onujayi)
  'serverToday', 'nowMinutes', 'serverTime',
]

// ---------- RELOAD: always ajker date e fire jabe ----------
// Date select korle URL e ?date=... boshe jay, tai reload korle backend sei date dekhay.
// Page load e URL e ?date= thakle seta muche ajker date er slot load kore.
const resetToCurrentDate = () => {
  if (typeof window === 'undefined') return
  let hasDateQuery = false
  try { hasDateQuery = new URLSearchParams(window.location.search).has('date') } catch (e) { hasDateQuery = false }
  if (!hasDateQuery) return

  currentDate.value  = todayIso
  displayLabel.value = formatLabel(todayIso)

  router.get(
    route('home'),
    { location: currentLocation.value || undefined },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: REFRESH_PROPS,
      headers: { 'X-Hold-Token': holdToken },
      onStart:  () => { loadingSlots.value = true },
      onFinish: () => { loadingSlots.value = false },
    }
  )
}
// ---------- /RELOAD ----------

// 🌙 Late-night slot (12 AM – 6 AM) porer din er tarikhe thake — next day select korar hint
const nextDateIso = computed(() => {
  const [y, m, d] = String(currentDate.value || '').split('-').map(Number)
  if (!y || !m || !d) return ''
  const dt = new Date(y, m - 1, d + 1)
  return dt.getFullYear() + '-' + String(dt.getMonth() + 1).padStart(2, '0') + '-' + String(dt.getDate()).padStart(2, '0')
})
const nextDateLabel = computed(() => (nextDateIso.value ? formatLabel(nextDateIso.value) : ''))

const changeDate = (dateStr) => {
  if (!dateStr) return
  currentDate.value  = dateStr
  displayLabel.value = formatLabel(dateStr)

  router.get(
    route('home'),
    { date: dateStr, location: currentLocation.value || undefined },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: REFRESH_PROPS,
      headers: { 'X-Hold-Token': holdToken },
      onStart:  () => { loadingSlots.value = true },
      onFinish: () => { loadingSlots.value = false },
    }
  )
}

const onDateInput = (e) => changeDate(e.target.value)
// date ghor er jekono jaygay click korle calendar khule
const openDatePicker = (e) => {
  try { e.currentTarget.showPicker() } catch { /* purono browser: nijer icon diye khule */ }
}

// ---------- LOCATION FILTER (backend) ----------
const changeLocation = (loc) => {
  currentLocation.value = loc || ''

  router.get(
    route('home'),
    { date: currentDate.value, location: currentLocation.value || undefined },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: REFRESH_PROPS,
      headers: { 'X-Hold-Token': holdToken },
      onStart:  () => { loadingSlots.value = true },
      onFinish: () => { loadingSlots.value = false },
    }
  )
}

const onLocationChange = (e) => changeLocation(e.target.value)
// ---------- /LOCATION FILTER ----------

const goToSlots = () => {
  const el = document.getElementById('slots')
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// -------- PAYMENT METHODS --------
const paymentMethodList = computed(() => {
  const list = parseJson(settings.value.payment_methods, [])
  return (Array.isArray(list) ? list : [])
    .filter((m) => m && m.enabled !== false && (m.name || m.number))
    .map((m, i) => ({
      id: String(m.id || `pm-${i}`),
      provider: m.provider || 'custom',
      name: String(m.name || 'Payment'),
      type: m.type || 'Personal',
      number: String(m.number || ''),
      instructions: m.instructions || '',
      color: m.color || '#2563eb',
    }))
})

const typeAction = (type) => {
  const t = String(type || '').toLowerCase()
  if (t === 'agent') return 'Cash Out'
  if (t === 'merchant') return 'Payment'
  return 'Send Money'
}

// -------- BOOKING DRAWER --------
const bookingEndpoint = '/booking/quick'
const drawerOpen     = ref(false)
const selectedSlots  = ref([])          // ek ba ekadhik continuous slot (kono limit nai)
const paymentMethod  = ref('')
const copied         = ref(false)
const submitting     = ref(false)
const bookingDone    = ref(false)
const voucherCode    = ref('')   // 🧾 booking er por voucher page er jonno
const errors         = ref({})
const screenshotFile = ref(null)
const form = ref({ name: '', phone: '', transaction_id: '' })

// optional category (default: kisu select kora na)
const selectedSportId = ref('')
const selectedSportName = computed(() => {
  if (!selectedSportId.value) return ''
  const s = (props.sports || []).find((x) => String(x.id) === String(selectedSportId.value))
  return s ? s.name : ''
})
const selectSport = (id) => {
  selectedSportId.value = String(selectedSportId.value) === String(id) ? '' : String(id)
}

const selectedMethod = computed(
  () => paymentMethodList.value.find((m) => m.id === paymentMethod.value) || null
)
const paymentLabel = computed(() => selectedMethod.value?.name || '')
const paymentNumber = computed(() => selectedMethod.value?.number || '')
const paymentColor = computed(() => selectedMethod.value?.color || '#888888')
const paymentType = computed(() => selectedMethod.value?.type || '')

const toMinutes = (t) => {
  if (!t) return null
  const str = String(t).trim()
  const m = str.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(am|pm)?$/i)
  if (!m) return null
  let h = parseInt(m[1], 10)
  const min = parseInt(m[2], 10)
  const ap = m[3] ? m[3].toLowerCase() : null
  if (ap === 'pm' && h < 12) h += 12
  if (ap === 'am' && h === 12) h = 0
  return h * 60 + min
}

const minutesLabel = (diff) => {
  const h = Math.floor(diff / 60)
  const m = diff % 60
  if (h && m) return `${h} hr ${m} min`
  if (h) return `${h} hour${h > 1 ? 's' : ''}`
  return `${m} min`
}

const durationLabel = (slot) => {
  if (!slot) return ''
  const s = toMinutes(slot.start_time)
  const e = toMinutes(slot.end_time)
  if (s === null || e === null) return ''
  let diff = e - s
  if (diff <= 0) diff += 24 * 60
  return minutesLabel(diff)
}

// ---------- 🔒 SLOT HOLD (request / notice / heartbeat) ----------
const holdNotice = ref('')
const holding = ref(false)
let holdNoticeTimer = null
let holdBeat = null
let pollTimer = null

const showHoldNotice = (msg) => {
  holdNotice.value = msg
  if (holdNoticeTimer) clearTimeout(holdNoticeTimer)
  holdNoticeTimer = setTimeout(() => { holdNotice.value = '' }, 6000)
}

// Server e hold / release request. { ok, message } ferot dey.
// Network blip hole auto-retry (2 bar), 12s timeout — slow mobile net e o error kom dekhabe
const holdRequest = async (url, ids = [], keepalive = false) => {
  const body = JSON.stringify({ date: currentDate.value, token: holdToken, slot_ids: ids })
  const attempts = keepalive ? 1 : 3
  for (let i = 0; i < attempts; i++) {
    const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null
    const t = ctrl ? setTimeout(() => ctrl.abort(), 12000) : null
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: holdHeaders(),
        credentials: 'same-origin',
        keepalive,
        signal: ctrl ? ctrl.signal : undefined,
        body,
      })
      if (t) clearTimeout(t)
      let data = {}
      try { data = await res.json() } catch (e) { data = {} }
      if (res.ok && data.ok !== false) return { ok: true, message: '' }
      // server temporary error (5xx) hole o retry
      if (res.status >= 500 && i < attempts - 1) { await new Promise((r) => setTimeout(r, 600 * (i + 1))); continue }
      return { ok: false, message: data.message || 'Could not reserve this slot. Please try again.' }
    } catch (e) {
      if (t) clearTimeout(t)
      if (i < attempts - 1) { await new Promise((r) => setTimeout(r, 600 * (i + 1))); continue }
      return { ok: false, network: true, message: 'Network problem. Please check your connection and try again.' }
    }
  }
}

const releaseHold = async (keepalive = false) => {
  await holdRequest(RELEASE_URL, [], keepalive)
  if (!keepalive) fetchSlots(currentDate.value, true)
}

// Drawer khola thakle 30 second por por hold renew
const startHeartbeat = () => {
  stopHeartbeat()
  holdBeat = setInterval(async () => {
    if (!drawerOpen.value || bookingDone.value || !selectedSlots.value.length) return
    const r = await holdRequest(HOLD_URL, selectedSlots.value.map((s) => s.id))
    // shudhu net blip hole chup thako (hold 5 min thake, porer beat e renew hobe)
    if (!r.ok && !r.network) errors.value = { ...errors.value, slot_id: r.message }
  }, 30000)
}
const stopHeartbeat = () => {
  if (holdBeat) { clearInterval(holdBeat); holdBeat = null }
}

// Background e slot list refresh — onno keu hold korle / hold chhere dile dekha jabe
// ⚡ Drawer khola thakle (user booking korche) list refresh dorkar nai, tai skip
const pollSlots = () => {
  if (typeof document === 'undefined' || document.hidden) return
  if (drawerOpen.value) return
  if (loadingSlots.value || submitting.value) return
  fetchSlots(currentDate.value, true)
}

// tab abar visible hole (ba polling beshi por ashle) shathe shathe ekbar refresh
const onVisibilityChange = () => {
  if (typeof document === 'undefined' || document.hidden) return
  pollSlots()
}
// ---------- /SLOT HOLD (request / notice / heartbeat) ----------

// ---------- MULTI-HOUR BOOKING (continuous slots, unlimited) ----------
const slotStartMin = (slot) => toMinutes(slot?.start_time)
// end <= start hole midnight (24:00) dhori — backend er sathe same
const slotEndMin = (slot) => {
  const s = toMinutes(slot?.start_time)
  const e = toMinutes(slot?.end_time)
  if (s === null || e === null) return null
  return e <= s ? 1440 : e
}

const sortedSelected = computed(() =>
  [...selectedSlots.value].sort((a, b) => (slotStartMin(a) ?? 0) - (slotStartMin(b) ?? 0))
)
const rangeStart = computed(() => sortedSelected.value[0]?.start_time || '')
const rangeEnd = computed(() => {
  const arr = sortedSelected.value
  return arr.length ? arr[arr.length - 1].end_time : ''
})
const totalPrice = computed(() =>
  selectedSlots.value.reduce((sum, s) => sum + (Number(s.price) || 0), 0)
)
// offer chhara ager dam (cross kore dekhanor jonno)
const totalOldPrice = computed(() =>
  selectedSlots.value.reduce((sum, s) => sum + (Number(s.old_price ?? s.price) || 0), 0)
)
// ---------- 💰 ADVANCE PAYMENT ----------
const totalHours = computed(() => {
  const arr = sortedSelected.value
  if (!arr.length) return 0
  const s = slotStartMin(arr[0])
  const e = slotEndMin(arr[arr.length - 1])
  return s === null || e === null ? arr.length : Math.max(0, e - s) / 60
})
const requiredAdvance = computed(() => {
  const t = totalPrice.value
  const a = props.advance || { mode: 'percent', value: 100 }
  // fixed = proti ghontay (1h = 100, 2h = 200 ...)
  const need = a.mode === 'fixed' ? Math.ceil((Number(a.value) || 0) * totalHours.value) : Math.ceil((t * (Number(a.value) || 0)) / 100)
  return Math.min(t, Math.max(0, need))
})
const payInput = ref(null) // null = minimum advance (auto-filled)
const payAmount = computed(() => {
  const v = payInput.value === null ? requiredAdvance.value : Number(payInput.value) || 0
  return Math.min(Math.max(0, v), totalPrice.value)
})
const dueAfter = computed(() => Math.max(0, totalPrice.value - payAmount.value))
const setPay = (v) => { payInput.value = v === null ? null : String(v) }
// quick-pick amounts: minimum, then (fixed rule hole) proti ghonta er dhape, shesh e full
const payOptions = computed(() => {
  const t = totalPrice.value
  const min = requiredAdvance.value
  const a = props.advance || {}
  const out = [min]
  if (a.mode === 'fixed' && Number(a.value) > 0) {
    for (let v = min + Number(a.value); v < t && out.length < 4; v += Number(a.value)) out.push(v)
  }
  if (t > min) out.push(t)
  return [...new Set(out)]
})
watch(totalPrice, () => { payInput.value = null })
const totalDurationLabel = computed(() => {
  const arr = sortedSelected.value
  if (!arr.length) return ''
  const s = slotStartMin(arr[0])
  const e = slotEndMin(arr[arr.length - 1])
  if (s === null || e === null) return ''
  return minutesLabel(e - s)
})

// GROUND: selected slot er ground er name (drawer e dekhanor jonno)
const selectedGroundName = computed(() => sortedSelected.value[0]?.ground_name || '')
// LOCATION: selected slot er ground er location (drawer e dekhanor jonno)
const selectedGroundLocation = computed(() => sortedSelected.value[0]?.ground_location || '')

// selected range er thik age/pore er continuous khali slot (GROUND: shudhu same ground er slot)
const nextOptions = computed(() => {
  const arr = sortedSelected.value
  if (!arr.length) return { before: null, after: null }
  const firstStart = slotStartMin(arr[0])
  const lastEnd = slotEndMin(arr[arr.length - 1])
  const chosen = new Set(arr.map((s) => s.id))
  const groundKey = arr[0].ground_id ?? null // GROUND
  const avail = activeSlots.value.filter(
    (s) =>
      !chosen.has(s.id) &&
      (s.ground_id ?? null) === groundKey && // GROUND
      slotState(s).key === 'available'
  )
  return {
    before: avail.find((s) => slotEndMin(s) === firstStart) || null,
    after:  avail.find((s) => slotStartMin(s) === lastEnd) || null,
  }
})

// 🔒 extra slot add korar age server e hold kore nei
const addSlot = async (slot) => {
  if (!slot) return
  if (selectedSlots.value.some((s) => s.id === slot.id)) return

  const ids = [...selectedSlots.value.map((s) => s.id), slot.id]
  const r = await holdRequest(HOLD_URL, ids)
  if (!r.ok) {
    errors.value = { slot_id: r.message }
    fetchSlots(currentDate.value, true)
    return
  }

  selectedSlots.value = [...selectedSlots.value, slot]
  errors.value = {}
}
const canRemove = (slot) => {
  const arr = sortedSelected.value
  return arr.length > 1 && (arr[0].id === slot.id || arr[arr.length - 1].id === slot.id)
}
const removeSlot = (slot) => {
  if (!canRemove(slot)) return
  selectedSlots.value = selectedSlots.value.filter((s) => s.id !== slot.id)
  // 🔒 baki slot gulor hold update (remove kora slot abar available)
  holdRequest(HOLD_URL, selectedSlots.value.map((s) => s.id)).then(() => fetchSlots(currentDate.value, true))
}
// ---------- /MULTI-HOUR BOOKING ----------

const resetForm = () => {
  form.value = { name: '', phone: '', transaction_id: '' }
  payInput.value = null
  screenshotFile.value = null
  errors.value = {}
  paymentMethod.value = ''
  selectedSportId.value = ''
  copied.value = false
  bookingDone.value = false
  voucherCode.value = ''
}

// 🔒 Book e click korle age server e slot hold hobe. Hold na pele drawer khulbe na.
const openBooking = async (slot) => {
  if (holding.value) return
  holding.value = true
  const r = await holdRequest(HOLD_URL, [slot.id])
  holding.value = false

  if (!r.ok) {
    showHoldNotice(r.message)
    fetchSlots(currentDate.value, true)
    return
  }

  selectedSlots.value = [slot]
  resetForm()
  drawerOpen.value = true
}

const closeDrawer = () => {
  if (submitting.value) return
  drawerOpen.value = false
  // 🔓 hold chere dao — slot abar available
  releaseHold()
}

watch(drawerOpen, (val) => {
  lockScroll(val)
})

// 🔒 drawer khulle heartbeat shuru, bondho hole bondho
watch(drawerOpen, (val) => {
  if (val) startHeartbeat()
  else stopHeartbeat()
})

const onKeydown = (e) => {
  if (e.key === 'Escape' && drawerOpen.value) closeDrawer()
}

// 🔓 tab / browser bondho korle hold chere dao
const onPageHide = () => {
  if (drawerOpen.value && !bookingDone.value) releaseHold(true)
}

// 👥 visitor counter: page screen e 2 second khola thakle ekbar janai
let visitTimer = null
const countVisitLater = () => {
  clearTimeout(visitTimer)
  if (document.visibilityState !== 'visible') return
  visitTimer = setTimeout(() => {
    document.removeEventListener('visibilitychange', countVisitLater)
    window.axios.post('/visit').catch(() => {})
  }, 2000)
}

onMounted(() => {
  if (props.countVisit && !navigator.webdriver) {
    document.addEventListener('visibilitychange', countVisitLater)
    countVisitLater()
  }
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('pagehide', onPageHide)
  document.addEventListener('visibilitychange', onVisibilityChange)
  onScroll()
  // reload korle ajker date e fire jabe
  resetToCurrentDate()
  // prottek 15 second e shomoy check — page khola thakleo shomoy chole gele slot remove hobe
  clockTimer = setInterval(() => { nowMin.value = calcNowMin() }, 15000)
  // 🔒 prottek 20 second e slot list quietly refresh (onno keu hold korle "On hold" dekhabe)
  // drawer khola thakle pollSlots nijei skip kore
  pollTimer = setInterval(pollSlots, POLL_INTERVAL_MS)
})
onBeforeUnmount(() => {
  clearTimeout(visitTimer)
  document.removeEventListener('visibilitychange', countVisitLater)
  if (clockTimer) clearInterval(clockTimer)
  if (pollTimer) clearInterval(pollTimer)
  if (holdNoticeTimer) clearTimeout(holdNoticeTimer)
  stopHeldTimer()
  stopHeartbeat()
  if (drawerOpen.value && !bookingDone.value) releaseHold(true)
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('scroll', onScroll)
  window.removeEventListener('pagehide', onPageHide)
  document.removeEventListener('visibilitychange', onVisibilityChange)
  lockScroll(false)
})

const selectPayment = (id) => {
  paymentMethod.value = paymentMethod.value === id ? '' : id
  copied.value = false
}

const copyNumber = async () => {
  try {
    await navigator.clipboard.writeText(paymentNumber.value)
    copied.value = true
    setTimeout(() => { copied.value = false }, 1800)
  } catch (e) {
    console.error('Copy failed', e)
  }
}

const onScreenshot = (e) => {
  const file = e.target.files && e.target.files[0]
  screenshotFile.value = file || null
  // browser e chhoto kore, tai booking submit fast (code ta shudhu dorkar hole load hoy)
  if (file) {
    import('@/utils/shrinkImage')
      .then(({ shrinkImage }) => shrinkImage(file, 1280))
      .then((small) => { if (screenshotFile.value === file) screenshotFile.value = small })
      .catch(() => {})
  }
}

// bKash / Nagad gateway chalu thakle Transaction ID lage na
const online = computed(() => props.gateways.includes(selectedMethod.value?.provider))

const payOnline = async (data) => {
  submitting.value = true
  try {
    const res = await window.axios.post('/pay/start', data, { headers: { Accept: 'application/json' } })
    window.location.href = res.data.url
  } catch (e) {
    const errs = e.response?.data?.errors
    errors.value = errs
      ? Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]))
      : { message: e.response?.status === 429 ? 'Too many tries. Please wait a minute.' : 'Could not start the payment. Please try again.' }
    submitting.value = false
    fetchSlots(currentDate.value)
  }
}

const validate = () => {
  const err = {}
  if (!form.value.name.trim()) err.name = 'Please enter your name'
  if (!/^01[3-9]\d{8}$/.test(form.value.phone.trim())) err.phone = 'Please enter a valid 11-digit mobile number (01XXXXXXXXX)'
  if (payAmount.value + 0.001 < requiredAdvance.value) err.amount = 'Minimum advance payment is ৳' + requiredAdvance.value
  if (!paymentMethod.value) err.payment = 'Please select a payment method and complete the payment first'
  if (!online.value && (!form.value.transaction_id.trim() || form.value.transaction_id.trim().length < 6)) err.transaction_id = 'Please enter your Transaction ID'
  errors.value = err
  return Object.keys(err).length === 0
}

const submitBooking = () => {
  if (!selectedSlots.value.length) return

  // shob selected slot ekhono available kina check
  for (const sel of selectedSlots.value) {
    const fresh = localSlots.value.find((s) => s.id === sel.id)
    if (fresh && slotState(fresh).key !== 'available') {
      errors.value = {
        slot_id: `The ${fmt12(sel.start_time)} slot is now ${slotState(fresh).label.toLowerCase()}. Please pick another time.`,
      }
      fetchSlots(currentDate.value)
      return
    }
  }

  if (!validate()) return

  const method = selectedMethod.value
  const methodKey =
    method && method.provider !== 'custom'
      ? method.provider
      : String(method?.name || '').trim().toLowerCase()

  const ids = sortedSelected.value.map((s) => s.id)

  const data = new FormData()
  data.append('slot_id', ids[0])                          // ager moto (backward compatible)
  ids.forEach((id) => data.append('slot_ids[]', id))      // shob slot
  data.append('date', currentDate.value)
  data.append('name', form.value.name.trim())
  data.append('phone', form.value.phone.trim())
  data.append('payment_method', methodKey)
  data.append('payment_type', paymentType.value)
  data.append('transaction_id', form.value.transaction_id.trim())
  data.append('amount', payAmount.value)
  data.append('hold_token', holdToken)                    // 🔒 hold verify + success hole release
  // category optional, select korle tobei pathai
  if (selectedSportId.value) data.append('sport_id', selectedSportId.value)
  if (screenshotFile.value) data.append('screenshot', screenshotFile.value)

  if (online.value) return payOnline(data)

  submitting.value = true
  router.post(bookingEndpoint, data, {
    forceFormData: true,
    preserveScroll: true,
    preserveState: true,
    onSuccess: (pg) => {
      voucherCode.value = String(pg?.props?.voucher || '')
      bookingDone.value = true
      fetchSlots(currentDate.value)
    },
    onError: (errs) => {
      errors.value = { ...errs }
      if (errs && (errs.slot_id || errs.slot_ids || errs.message)) fetchSlots(currentDate.value)
    },
    onFinish: () => { submitting.value = false },
  })
}
</script>

<template>
  <PublicLayout :title="`${siteName} — Home`">
    <!-- Fonts (preconnect + display=swap) + browser tab icon (favicon) = settings table er logo -->
    <Head>
      <!-- ⚡ Hero image age theke load shuru (LCP fast) -->
           <!-- ⚡ Hero image age theke load shuru (LCP fast) -->
      <link
        v-if="heroSrcset"
        head-key="preload-hero"
        rel="preload"
        as="image"
        :href="heroImage"
        :imagesrcset="heroSrcset"
        imagesizes="100vw"
        fetchpriority="high"
      />
      <link
        v-else
        head-key="preload-hero"
        rel="preload"
        as="image"
        :href="heroImage"
        fetchpriority="high"
      />
      <template v-if="logoUrl">
      </template>
    </Head>

    <div class="cf-root cf-page">
      <div ref="progressEl" class="cf-progress"></div>

      <!-- 🔒 Slot hold notice (onno keu booking korle) -->
      <Transition name="cf-fade">
        <div
          v-if="holdNotice"
          role="alert"
          class="fixed left-1/2 top-4 z-[120] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 rounded-lg bg-[#0B1634] px-4 py-3 text-center text-sm font-bold text-white shadow-2xl ring-2 ring-brand"
        >
          {{ holdNotice }}
        </div>
      </Transition>

      <!-- ================= HERO ================= -->
      <section class="cf-hero relative isolate overflow-hidden text-white">
        <img
          :src="heroImage"
          :srcset="heroSrcset"
          sizes="100vw"
          alt=""
          fetchpriority="high"
          decoding="async"
          class="absolute inset-0 -z-30 h-full w-full object-cover object-center"
          @error="heroFailed = true"
        />
        <div class="cf-hero-tint absolute inset-0 -z-20"></div>

        <div class="cf-blob cf-blob-a pointer-events-none absolute -left-24 top-1/3 -z-10 h-72 w-72 rounded-full"></div>
        <div class="cf-blob cf-blob-b pointer-events-none absolute -right-20 bottom-10 -z-10 h-80 w-80 rounded-full"></div>

        <!-- ball: card er bam pashe, card er niche dhake na -->
        <div class="cf-ball pointer-events-none absolute right-[8%] top-10 -z-10 lg:right-[calc(45%+2.5rem)] lg:top-[20%]">
          <svg class="h-12 w-12 drop-shadow-lg md:h-14 md:w-14 xl:h-16 xl:w-16" viewBox="0 0 100 100">
            <circle cx="50" cy="50" r="46" fill="#ffffff" stroke="#0B1634" stroke-width="4" />
            <polygon points="50,30 68,43 61,64 39,64 32,43" fill="#0B1634" />
            <path d="M50 30V8M68 43l22-8M61 64l14 18M39 64L25 82M32 43L10 35" stroke="#0B1634" stroke-width="4" fill="none" stroke-linecap="round" />
          </svg>
        </div>

        <svg
          class="cf-draw pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/20"
          viewBox="0 0 1200 700" preserveAspectRatio="xMidYMid slice"
          fill="none" stroke="currentColor" stroke-width="3"
        >
          <rect pathLength="1" x="40" y="40" width="1120" height="620" rx="4" />
          <line pathLength="1" x1="600" y1="40" x2="600" y2="660" />
          <circle pathLength="1" cx="600" cy="350" r="110" />
          <circle cx="600" cy="350" r="6" fill="currentColor" />
          <path pathLength="1" d="M40 220 H190 a130 130 0 0 1 0 260 H40" />
          <path pathLength="1" d="M1160 220 H1010 a130 130 0 0 0 0 260 H1160" />
        </svg>

        <div class="mx-auto grid w-full max-w-[1600px] items-center gap-4 px-4 pb-10 pt-4 sm:gap-8 sm:px-6 sm:pb-16 sm:pt-10 lg:min-h-[min(calc(100svh-6rem),50rem)] lg:grid-cols-[1.1fr_0.9fr] lg:gap-12 lg:px-[50px] lg:py-6">
          <div class="contents min-w-0 lg:block">
            <div class="order-1 min-w-0">
            <div class="cf-rise cf-d1 inline-flex items-center gap-2 rounded-full border border-white/40 px-3 py-1 text-[11px] sm:py-1.5 font-semibold min-[425px]:px-3.5 min-[425px]:text-xs sm:text-[13px]">
              <span class="relative flex h-2 w-2">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand opacity-80"></span>
                <span class="relative inline-flex h-2 w-2 rounded-full bg-brand"></span>
              </span>
              {{ settings.hero_badge || 'Indoor Football Facility' }}
            </div>

            <h1 class="cf-rise cf-d2 cf-display mt-2.5 text-[2.1rem] font-black uppercase leading-none min-[375px]:text-[2.35rem] sm:mt-6 sm:leading-[inherit] sm:text-6xl xl:text-7xl 2xl:text-8xl">
              {{ settings.hero_title || 'Book Your' }}<br />
              <span class="cf-or-hero cf-shimmer">{{ settings.hero_highlight || 'Game Time' }}</span>
            </h1>
            </div>

            <div class="order-3 min-w-0">
            <p class="cf-rise cf-d3 mt-2 max-w-lg text-sm leading-relaxed text-white/80 min-[425px]:text-[15px] sm:text-base lg:mt-6">
              {{ settings.hero_text || 'Play with your friends, family or team. Book indoor football fields easily and enjoy the game, rain or shine!' }}
            </p>

            <div class="cf-rise cf-d4 mt-7 flex flex-col gap-3 min-[480px]:flex-row min-[480px]:flex-wrap min-[480px]:items-center sm:mt-9 sm:gap-4">
              <!-- Book Now → Available Time Slots section e scroll -->
              <a
                href="#slots"
                @click.prevent="goToSlots"
                class="cf-btn cf-btn-or cf-pulse inline-flex w-full items-center justify-center gap-2 rounded-full px-7 py-3 text-sm min-[480px]:w-auto sm:px-8 sm:py-3.5 sm:text-[15px]"
              >
                Book Now
                <svg class="cf-nudge h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                </svg>
              </a>
              <a
                href="#slots"
                class="cf-btn cf-btn-white inline-flex w-full items-center justify-center rounded-full px-7 py-3 text-sm min-[480px]:w-auto sm:px-8 sm:py-3.5 sm:text-[15px]"
              >
                See Time Slots
              </a>
            </div>

            <div class="cf-rise cf-d5 mt-8 flex flex-wrap gap-x-5 gap-y-4 min-[425px]:mt-10 sm:mt-12 sm:gap-x-8 sm:gap-y-5">
              <div class="flex items-center gap-2.5 sm:gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 border-white/50 sm:h-11 sm:w-11">
                  <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                  </svg>
                </div>
                <span class="text-xs font-semibold leading-snug text-white/90 sm:text-[13px]">Clean & Safe<br />Facilities</span>
              </div>
              <div class="flex items-center gap-2.5 sm:gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 border-white/50 sm:h-11 sm:w-11">
                  <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                </div>
                <span class="text-xs font-semibold leading-snug text-white/90 sm:text-[13px]">Flexible<br />Time Slots</span>
              </div>
              <div class="flex items-center gap-2.5 sm:gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 border-white/50 sm:h-11 sm:w-11">
                  <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                  </svg>
                </div>
                <span class="text-xs font-semibold leading-snug text-white/90 sm:text-[13px]">Easy<br />Booking</span>
              </div>
            </div>
            </div>
          </div>

          <div class="cf-rise cf-delay relative order-2 mx-auto w-full min-w-0 max-w-xl md:max-w-2xl lg:max-w-none">
            <div class="cf-panel relative rounded-xl p-4 sm:p-6">
              <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <h2 class="cf-display cf-t text-xl font-extrabold min-[375px]:text-2xl sm:text-[1.75rem]">Find & Book a Field</h2>
                <p class="cf-t-60 mt-1 hidden text-sm leading-snug sm:block">
                  Select your preferred location, date and time to book your game.
                </p>
              </div>

              <div v-if="activeLocationText" class="cf-chip cf-t-80 inline-flex max-w-[45%] shrink-0 items-center gap-2 rounded px-3 py-1.5 text-xs font-semibold">
                <svg class="cf-or h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span class="min-w-0 truncate">{{ activeLocationText }}</span>
              </div>
              </div>

              <div class="mt-3 space-y-2.5 sm:mt-4 sm:space-y-3">
                <!-- Puro ghor tai click kora jay: select / input ta icon ar tir er upor bichano (.cf-hit) -->
                <div class="cf-field cf-pick rounded-lg">
                  <label for="find-location" class="cf-t-60 cf-pick-label cf-hit-icon">Location</label>
                  <div class="flex h-full items-center">
                    <svg class="cf-or h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    <svg class="cf-t-40 ml-auto h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                  </div>
                  <!-- LOCATION: backend theke ashe, select korle backend filter kore -->
                  <select id="find-location" :value="currentLocation" @change="onLocationChange" class="cf-hit cf-hit-icon cf-t truncate text-sm font-bold">
                    <option value="" :selected="currentLocation === ''">All locations</option>
                    <option v-for="loc in locationOptions" :key="loc" :value="loc" :selected="currentLocation === loc">{{ loc }}</option>
                  </select>
                </div>

                <div class="grid grid-cols-[1.25fr_1fr] gap-2.5 sm:grid-cols-2 sm:gap-3">
                  <div class="cf-field cf-pick min-w-0 rounded-lg">
                    <label for="find-date" class="cf-t-60 cf-pick-label">Date</label>
                    <div class="flex h-full items-center">
                      <svg class="cf-or hidden h-5 w-5 shrink-0 min-[425px]:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                      <svg class="cf-t-40 ml-auto h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                    </div>
                    <input id="find-date" type="date" :value="currentDate" :min="todayIso" @change="onDateInput" @click="openDatePicker" class="cf-hit cf-t text-sm font-bold" />
                  </div>

                  <div class="cf-field cf-pick min-w-0 rounded-lg">
                    <label for="find-players" class="cf-t-60 cf-pick-label">Players</label>
                    <div class="flex h-full items-center">
                      <svg class="cf-or hidden h-5 w-5 shrink-0 min-[425px]:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                      <!-- ekta matro size thakle bachar kichu nei, tai tir dekhabo na -->
                      <span v-if="playersList.length < 2" class="cf-hit cf-hit-static cf-t truncate text-base sm:text-sm font-bold">{{ playersList[0] }}</span>
                      <template v-else><svg class="cf-t-40 ml-auto h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg></template>
                    </div>
                    <!-- PLAYERS: backend theke (location select korle oi ground er players) -->
                    <select v-if="playersList.length > 1" id="find-players" class="cf-hit cf-t text-sm font-bold">
                      <option v-for="p in playersList" :key="p">{{ p }}</option>
                    </select>
                  </div>
                </div>
              </div>

              <div
                v-if="!loadingSlots && !localClosed && availableNow > 0"
                key="note-ok"
                class="cf-pop cf-note cf-note-ok mt-3 rounded-lg px-3.5 py-2.5 sm:mt-4"
              >
                <p class="cf-t flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[13px] font-bold sm:text-sm">
                  <svg class="cf-ok h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  {{ availableNow }} slot{{ availableNow > 1 ? 's' : '' }} available
                  <span class="cf-t-60 font-normal">on {{ displayLabel }}</span>
                </p>
              </div>

              <div
                v-else-if="!loadingSlots && !localClosed && availableNow === 0"
                key="note-none"
                class="cf-pop cf-note cf-note-warn mt-3 rounded-lg px-3.5 py-2.5 sm:mt-4"
              >
                <p class="cf-t flex items-center gap-2 text-[13px] font-bold sm:text-sm">
                  <svg class="cf-or h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  No slots available on {{ displayLabel }}
                </p>
                <p class="cf-t-60 mt-1 text-xs">Try another date or check below for the full list.</p>
              </div>

              <div
                v-else-if="!loadingSlots && localClosed"
                key="note-closed"
                class="cf-pop cf-note cf-note-warn mt-3 rounded-lg px-3.5 py-2.5 sm:mt-4"
              >
                <p class="cf-t flex items-center gap-2 text-[13px] font-bold sm:text-sm">
                  <svg class="cf-or h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  Booking is closed on {{ displayLabel }}
                </p>
                <p v-if="localClosedReason" class="cf-t-60 mt-1 text-xs">Reason: {{ localClosedReason }}</p>
                <ul v-if="localClosures.length" class="cf-t-60 mt-1 space-y-0.5 text-xs">
                  <li v-for="c in localClosures" :key="c.id"><b>{{ c.name }}</b> closed<span v-if="c.reason"> — {{ c.reason }}</span></li>
                </ul>
              </div>

              <div
                v-else-if="loadingSlots"
                key="note-loading"
                class="cf-note cf-note-neutral cf-loading mt-3 rounded-lg px-3.5 py-2.5 text-sm sm:mt-4"
              >
                <span class="cf-t-70">Checking availability…</span>
              </div>

              <button
                type="button"
                @click="goToSlots"
                class="cf-btn cf-btn-ink mt-3 flex w-full items-center justify-center gap-2 rounded-lg px-5 py-3 text-sm sm:mt-4 sm:px-6 sm:text-[15px]"
              >
                <svg class="cf-bob h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 14l-7 7m0 0l-7-7m7 7V3" />
                </svg>
                See Available Time Slots
              </button>
            </div>
          </div>
        </div>
        <div class="cf-bar h-2 bg-brand"></div>
      </section>

      <!-- ================= FIELD DETAILS ================= -->
      <section class="cf-defer relative overflow-hidden pb-8 pt-12 sm:pb-10 sm:pt-20 md:pb-12 md:pt-28">
        <div class="relative mx-auto w-full px-4 sm:px-6 lg:px-[50px]">
          <div class="grid items-stretch gap-8 min-[425px]:gap-10 lg:grid-cols-2 lg:gap-14">
            <div v-reveal:left class="relative">
              <div class="cf-float-y absolute -bottom-3 -left-3 h-20 w-20 bg-[#0F2352] sm:-bottom-4 sm:-left-4 sm:h-32 sm:w-32"></div>
              <div class="relative h-60 overflow-hidden rounded-md min-[425px]:h-72 sm:h-96 lg:h-full lg:min-h-[28rem]">
                <img
                  :src="arenaImage"
                  :srcset="arenaSrcset"
                  sizes="(min-width: 1024px) 50vw, 100vw"
                  alt="Indoor field"
                  loading="lazy"
                  decoding="async"
                  class="cf-kenburns h-full w-full object-cover object-center"
                  @error="arenaFailed = true"
                />
                <div class="absolute inset-0 bg-gradient-to-t from-[#0B1634]/75 via-transparent to-transparent"></div>

                <div class="absolute bottom-0 left-0 right-0 flex flex-wrap items-end justify-between gap-2 p-3 min-[425px]:gap-3 min-[425px]:p-4 sm:p-5">
                  <!-- STARTING FROM: backend theke (shobcheye kom per-hour price, location select korle oi location er) -->
                  <div v-if="hasStartingPrice" class="cf-float-y rounded bg-brand px-3 py-2 text-white min-[425px]:px-4 min-[425px]:py-3">
                    <p class="text-[11px] font-semibold text-white/85 min-[425px]:text-xs">Starting From</p>
                    <p class="cf-display text-xl font-extrabold leading-none min-[425px]:text-2xl sm:text-3xl">
                      ৳ {{ startingPriceText }} <span class="text-xs font-semibold">/ hour</span>
                    </p>
                  </div>
                  <!-- FUTSAL SIZE: backend theke -->
                  <span class="rounded-full bg-white px-3 py-1.5 text-[11px] font-extrabold text-[#0B1634] min-[425px]:px-4 min-[425px]:py-2 min-[425px]:text-xs">Futsal ({{ playersCompact }})</span>
                </div>
              </div>
            </div>

            <div v-reveal:right class="flex flex-col justify-center">
              <p class="cf-or text-xs font-extrabold sm:text-[13px]">Indoor Field</p>
              <h2 class="cf-display cf-t mt-2 break-words text-3xl font-black uppercase min-[425px]:mt-3 min-[425px]:text-4xl sm:text-5xl xl:text-6xl">
                {{ siteName }}
              </h2>

              <div class="cf-t-75 mt-5 flex flex-wrap items-center gap-2 text-xs min-[425px]:mt-6 min-[425px]:gap-2.5 sm:gap-3 sm:text-[13px]">
                <div v-if="activeLocationText" class="cf-chip flex max-w-full items-center gap-1.5 rounded px-3 py-1.5 font-semibold min-[425px]:px-3.5 min-[425px]:py-2">
                  <svg class="cf-or h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                  </svg>
                  <span class="min-w-0 break-words">{{ activeLocationText }}</span>
                </div>
                <div class="cf-chip flex items-center gap-1.5 rounded px-3 py-1.5 font-semibold min-[425px]:px-3.5 min-[425px]:py-2">
                  <svg class="cf-or cf-twinkle h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                  </svg>
                  4.8 (120+ reviews)
                </div>
                <div class="cf-chip flex items-center gap-1.5 rounded px-3 py-1.5 font-semibold min-[425px]:px-3.5 min-[425px]:py-2">
                  <svg class="cf-t-50 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                  </svg>
                  Futsal Size ({{ playersCompact }})
                </div>
              </div>

              <p class="cf-t-70 mt-5 max-w-lg text-sm leading-relaxed min-[425px]:mt-6 sm:mt-7 sm:text-[15px]">
                Our indoor football arena offers a premium playing experience with high-quality turf, proper lighting and a safe environment.
              </p>

              <div class="mt-6 grid grid-cols-1 gap-x-6 min-[420px]:grid-cols-2 sm:mt-8">
                <div v-reveal="100" class="cf-amen cf-line-t flex items-center gap-3 py-3 min-[425px]:py-4">
                  <div class="cf-icon flex h-9 w-9 shrink-0 items-center justify-center rounded min-[425px]:h-10 min-[425px]:w-10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                  </div>
                  <span class="cf-t text-sm font-bold">Air Conditioned</span>
                </div>
                <div v-reveal="200" class="cf-amen cf-line-t flex items-center gap-3 py-3 min-[425px]:py-4">
                  <div class="cf-icon flex h-9 w-9 shrink-0 items-center justify-center rounded min-[425px]:h-10 min-[425px]:w-10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                  </div>
                  <span class="cf-t text-sm font-bold">Clean & Safe</span>
                </div>
                <div v-reveal="300" class="cf-amen cf-line-t flex items-center gap-3 py-3 min-[425px]:py-4">
                  <div class="cf-icon flex h-9 w-9 shrink-0 items-center justify-center rounded min-[425px]:h-10 min-[425px]:w-10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                  </div>
                  <span class="cf-t text-sm font-bold">Changing Room</span>
                </div>
                <div v-reveal="400" class="cf-amen cf-line-t flex items-center gap-3 py-3 min-[425px]:py-4">
                  <div class="cf-icon flex h-9 w-9 shrink-0 items-center justify-center rounded min-[425px]:h-10 min-[425px]:w-10">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                  </div>
                  <span class="cf-t text-sm font-bold">Parking Available</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= AVAILABLE TIME SLOTS ================= -->
      <section id="slots" class="cf-court relative isolate scroll-mt-16 overflow-hidden pb-12 pt-3 text-white sm:pb-20 sm:pt-4 md:pb-28 md:pt-5">
        <div class="cf-slots-glow pointer-events-none absolute inset-0 -z-10"></div>
        <svg
          class="cf-breathe pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/10"
          viewBox="0 0 1200 700" preserveAspectRatio="xMidYMid slice"
          fill="none" stroke="currentColor" stroke-width="3"
        >
          <line x1="600" y1="0" x2="600" y2="700" />
          <circle class="cf-ring-spin" cx="600" cy="350" r="140" />
          <circle cx="600" cy="350" r="6" fill="currentColor" />
        </svg>

        <div class="mx-auto w-full px-4 sm:px-6 lg:px-[50px]">
          <!-- Single ground (ba ground nai): age er moto header -->
          <div v-if="!showGroundGroups" v-reveal class="mb-3 flex flex-col gap-3 border-b border-white/15 pb-4 min-[425px]:mb-4 min-[425px]:pb-5 sm:mb-5 md:flex-row md:items-end md:justify-between md:gap-5">
            <div class="flex items-center gap-3 min-[425px]:gap-4 sm:gap-5">
              <div class="cf-wiggle flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand text-white shadow-[0_14px_30px_-12px_rgb(var(--brand)/0.8)] min-[425px]:h-12 min-[425px]:w-12 sm:h-14 sm:w-14">
                <svg class="h-6 w-6 min-[425px]:h-7 min-[425px]:w-7 sm:h-8 sm:w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
              </div>
              <div class="min-w-0">
                <h2 class="cf-display text-xl font-extrabold uppercase tracking-wide min-[425px]:text-2xl sm:text-3xl xl:text-4xl">Available Time Slots</h2>
                <p class="mt-1.5 text-[13px] leading-relaxed text-white/70 sm:text-sm">Pick a time and book instantly. Want to play longer? Add extra hours while booking.</p>
              </div>
            </div>

            <div class="inline-flex items-center gap-2 self-start rounded-full bg-white px-4 py-2 text-xs font-extrabold text-[#0B1634] shadow-[0_12px_28px_-14px_rgba(0,0,0,0.6)] min-[425px]:gap-2.5 min-[425px]:px-5 min-[425px]:py-2.5 sm:text-[13px] md:self-auto">
              <svg class="h-4 w-4 shrink-0 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
              </svg>
              {{ displayLabel || today || 'Today' }}
            </div>
          </div>

          <!-- GROUND: Multiple ground hole shudhu date pill, ground er name niche prottek section e -->
          <div v-else v-reveal class="mb-3 flex flex-col items-start gap-2.5 border-b border-white/15 pb-3 min-[425px]:mb-4 sm:mb-5 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:pb-4">
            <p class="text-[13px] leading-relaxed text-white/70 sm:text-sm">Pick a time and book instantly. Want to play longer? Add extra hours while booking.</p>
            <div class="inline-flex shrink-0 items-center gap-2 rounded-full bg-white px-4 py-2 text-xs font-extrabold text-[#0B1634] shadow-[0_12px_28px_-14px_rgba(0,0,0,0.6)] min-[425px]:gap-2.5 min-[425px]:px-5 min-[425px]:py-2.5 sm:text-[13px]">
              <svg class="h-4 w-4 shrink-0 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
              </svg>
              {{ displayLabel || today || 'Today' }}
            </div>
          </div>

          <!-- 🏷️ Offers (admin theke dewa) — nichu, ek line er card; click korle oi date er slot -->
          <div v-if="offers.length" class="mb-3 grid gap-2.5 sm:mb-5 sm:gap-4" :class="offers.length > 1 ? 'xl:grid-cols-2' : ''">
            <button
              v-for="o in offers"
              :key="o.id"
              type="button"
              @click="changeDate(o.go)"
              class="group flex min-w-0 overflow-hidden rounded-xl bg-white text-left text-[#0B1634] shadow-[0_14px_30px_-18px_rgba(0,0,0,0.75)] transition hover:-translate-y-0.5"
            >
              <span class="flex w-20 shrink-0 flex-col items-center justify-center bg-gradient-to-br from-brand-600 to-brand-800 leading-none text-white sm:w-24">
                <b class="cf-display text-[1.7rem] font-black sm:text-3xl">{{ o.percent }}%</b>
                <span class="mt-1 text-[11px] font-extrabold uppercase tracking-[0.25em]">Off</span>
              </span>
              <span class="flex min-w-0 flex-1 items-center justify-between gap-3 px-3 py-2.5 sm:px-5 sm:py-3">
                <span class="min-w-0">
                  <b class="cf-display block break-words text-lg font-black uppercase leading-tight sm:text-2xl">{{ o.title || 'Special Offer' }}</b>
                  <span class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs font-semibold text-slate-600 sm:text-sm">
                    <span>📅 {{ o.dates }}</span>
                    <span>🕒 {{ o.hours || 'Full day' }}</span>
                    <span class="break-all">📍 {{ o.ground }}</span>
                  </span>
                </span>
                <span class="hidden shrink-0 rounded-full bg-brand px-5 py-2 text-sm font-extrabold text-white transition group-hover:bg-brand-hover sm:inline-block">Book now →</span>
                <span class="shrink-0 text-lg font-black text-brand sm:hidden" aria-hidden="true">→</span>
              </span>
            </button>
          </div>

          <!-- 🌙 Late-night slot note -->
          <div
            v-if="hasLateSlots && nextDateIso"
            class="mb-3 flex flex-col gap-2.5 rounded-lg border-l-4 border-brand bg-white/10 p-3 text-white sm:mb-5 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:p-4"
            role="note"
          >
            <div class="flex min-w-0 items-start gap-3">
              <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-md border-2 border-brand text-brand-light">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
              </span>
              <p class="min-w-0 text-[13px] leading-relaxed text-white/90 sm:text-sm">
                <strong class="font-extrabold text-white">রাত ১২টা – ১টা বা রাত ১টা – ২টার স্লট বুক করতে চান?</strong>
                মাঝরাতের স্লটগুলো <strong class="font-bold text-brand-light">পরের দিনের তারিখে</strong> থাকে।
                যেমন, {{ displayLabel || today }} তারিখে সন্ধ্যায় খেলার পর রাত ১২টা – ১টায় খেলতে চাইলে
                <strong class="font-bold text-white">{{ nextDateLabel }}</strong> তারিখটি সিলেক্ট করুন।
              </p>
            </div>
            <button
              type="button"
              @click="changeDate(nextDateIso)"
              class="cf-btn cf-btn-or inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-full px-5 py-2.5 text-[13px] sm:self-auto"
            >
              Select {{ nextDateLabel }}
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
            </button>
          </div>

          <div v-if="!localClosed && localClosedHours.length" class="cf-state cf-state-warn mb-6 rounded-2xl p-4 text-center text-sm">
            <p class="font-bold">Closed for some hours on this date</p>
            <ul class="mt-1 space-y-0.5">
              <li v-for="(h, i) in localClosedHours" :key="i"><b>{{ h.name }}</b>: {{ h.time }}<span v-if="h.reason"> — {{ h.reason }}</span></li>
            </ul>
          </div>

          <div v-if="loadingSlots" class="cf-state cf-loading rounded-2xl p-6 text-center text-sm text-white/80 min-[425px]:p-8 sm:p-10">
            Loading slots…
          </div>

          <div v-else-if="localClosed" class="cf-pop cf-state cf-state-warn rounded-2xl p-6 text-center text-sm min-[425px]:p-8 sm:p-10">
            <p class="font-bold">Booking is closed on this date. Please select another date.</p>
            <p v-if="localClosedReason" class="mt-2">Reason: {{ localClosedReason }}</p>
            <ul v-if="localClosures.length" class="mt-2 space-y-1">
              <li v-for="c in localClosures" :key="c.id"><b>{{ c.name }}</b> is closed<span v-if="c.reason"> — {{ c.reason }}</span></li>
            </ul>
          </div>

          <div v-else-if="!activeSlots.length && !localClosures.length" class="cf-pop cf-state rounded-2xl p-6 text-center text-sm text-white/80 min-[425px]:p-8 sm:p-10">
            No slots available on this date.
          </div>

          <!-- GROUND: ground wise section (single hole ekta-i section, heading thakbe na) -->
          <div v-else class="space-y-10 sm:space-y-14">
            <div v-for="section in slotSections" :key="section.id">
              <!-- Ground er name + location (shudhu multiple ground hole) -->
              <div
                v-if="showGroundGroups"
                v-reveal
                class="mb-4 flex flex-wrap items-center justify-between gap-3 min-[425px]:mb-5 sm:mb-6"
              >
                <div class="flex min-w-0 items-center gap-3 sm:gap-4">
                  <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand text-white shadow-[0_12px_26px_-12px_rgb(var(--brand)/0.8)] min-[425px]:h-11 min-[425px]:w-11 sm:h-12 sm:w-12">
                    <svg class="h-5 w-5 min-[425px]:h-6 min-[425px]:w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                  </span>
                  <div class="min-w-0">
                    <h2 class="cf-display min-w-0 break-words text-2xl font-black uppercase min-[425px]:text-3xl sm:text-4xl">{{ section.name }}</h2>
                    <p v-if="section.location" class="mt-1 truncate text-xs font-semibold text-white/70 sm:text-[13px]">{{ section.location }}</p>
                  </div>
                </div>
                <span v-if="section.isClosed" class="rounded-full border border-brand-light/60 bg-brand/40 px-3 py-1 text-[11px] font-bold text-white min-[425px]:px-3.5 min-[425px]:py-1.5 min-[425px]:text-xs">Closed</span>
                <span v-else class="rounded-full border border-white/25 px-3 py-1 text-[11px] font-bold text-white/85 min-[425px]:px-3.5 min-[425px]:py-1.5 min-[425px]:text-xs">
                  {{ section.availableCount }} available
                </span>
              </div>

              <!-- Single ground: location line -->
              <p
                v-if="!showGroundGroups && section.location"
                class="mb-4 flex min-w-0 items-center gap-2 text-sm font-semibold text-white/80 min-[425px]:mb-5 sm:mb-6"
              >
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span class="min-w-0 break-words">{{ section.location }}</span>
              </p>

              <div v-if="section.isClosed" class="cf-pop cf-state cf-state-warn rounded-2xl p-5 text-sm sm:p-6">
                <p class="font-bold">{{ section.name }} is closed on {{ displayLabel }}</p>
                <p v-if="section.closedReason" class="mt-1">Reason: {{ section.closedReason }}</p>
              </div>

              <!-- shob slot ek grid e (category wise group nai) — mobile e 2ta kore -->
              <div class="grid grid-cols-2 gap-2.5 min-[425px]:gap-3 sm:gap-5 md:grid-cols-3 md:gap-5 xl:grid-cols-4 xl:gap-6">
                <div
                  v-for="(slot, i) in section.slots"
                  :key="slot.id"
                  v-reveal:zoom="(i % 4) * 90"
                  class="cf-tile flex min-w-0 flex-col"
                  :class="slotTileClass(slot)"
                >
                  <div class="cf-tile-top p-3 min-[425px]:p-3.5 sm:p-5 lg:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-1.5 sm:flex-nowrap sm:gap-2">
                      <span
                        class="inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-[10px] font-bold sm:px-3 sm:text-xs"
                        :class="slotState(slot).badge"
                      >
                        <span
                          class="h-1.5 w-1.5 rounded-full"
                          :class="slotDotClass(slot)"
                        ></span>
                        {{ slotState(slot).label }}
                      </span>

                      <span v-if="durationLabel(slot)" class="cf-dur inline-flex items-center gap-1 text-[10px] font-bold sm:text-xs">
                        <svg class="h-3 w-3 sm:h-3.5 sm:w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        {{ durationLabel(slot) }}
                      </span>
                    </div>

                    <!-- ⏳ Onno keu hold kore rakhle koto khon w8 korte hobe -->
                    <div
                      v-if="slotState(slot).key === 'held'"
                      class="cf-wait mt-2.5 flex flex-col gap-0.5 text-[11px] font-bold leading-snug sm:mt-3 sm:text-xs"
                    >
                      <span>👥 Someone is booking this now</span>
                      <span class="font-semibold opacity-90">⏳ Available again in ~{{ fmtWait(heldRemaining(slot)) }} if not booked</span>
                    </div>

                    <p
                      v-if="bookedByName(slot)"
                      class="cf-who mt-2.5 text-xs font-extrabold sm:mt-3 sm:text-sm"
                      :title="bookedByName(slot)"
                    >
                      <span class="min-w-0 truncate">👤 {{ bookedByName(slot) }}</span>
                    </p>

                    <div class="cf-track mt-4 sm:mt-6">
                      <span class="cf-track-dot"></span>
                      <span class="cf-track-line"></span>
                      <span class="cf-track-dot"></span>
                    </div>

                    <div class="mt-2.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 sm:mt-3">
                      <p class="cf-display cf-t text-[0.95rem] font-extrabold leading-none min-[375px]:text-base min-[425px]:text-[1.05rem] sm:text-xl lg:text-[1.35rem]">{{ fmt12(slot.start_time) }}</p>
                      <p class="cf-display cf-t-60 text-[0.95rem] font-bold leading-none min-[375px]:text-base min-[425px]:text-[1.05rem] sm:text-xl lg:text-[1.35rem]">{{ fmt12(slot.end_time) }}</p>
                    </div>
                  </div>

                  <div class="relative">
                    <span class="cf-notch cf-notch-l"></span>
                    <span class="cf-notch cf-notch-r"></span>
                    <div class="cf-dash mx-3 border-t-2 border-dashed sm:mx-5 lg:mx-6"></div>
                  </div>

                  <div class="flex flex-wrap items-center justify-between gap-2 p-3 min-[425px]:p-3.5 sm:gap-3 sm:p-5 lg:p-6">
                    <div class="min-w-0">
                      <p v-if="slot.old_price" class="mb-1.5 flex flex-wrap items-center gap-1.5">
                        <s class="cf-t-50 text-sm font-bold sm:text-base">৳{{ slot.old_price }}</s>
                        <span class="rounded-full bg-brand px-2 py-0.5 text-[10px] font-extrabold text-white sm:text-[11px]">{{ slot.offer_percent }}% OFF</span>
                      </p>
                      <p class="cf-display cf-price text-[1.3rem] font-extrabold leading-none min-[425px]:text-[1.4rem] sm:text-2xl lg:text-3xl">৳{{ slot.price }}</p>
                    </div>

                    <button
                      v-if="slotState(slot).key === 'available'"
                      type="button"
                      :disabled="holding"
                      @click="openBooking(slot)"
                      class="cf-btn cf-btn-or cf-book inline-flex items-center justify-center gap-1 rounded-full px-3.5 py-2 text-xs max-[374px]:w-full sm:gap-1.5 sm:px-5 sm:py-2.5"
                    >
                      Book
                      <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                      </svg>
                    </button>
                    <span
                      v-else
                      class="inline-flex items-center justify-center rounded-full px-2.5 py-1.5 text-[10px] font-bold tabular-nums max-[374px]:w-full sm:px-4 sm:py-2 sm:text-xs"
                      :class="slotStatusClass(slot)"
                    >
                      {{ statusText(slot) }}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= WHY CHOOSE ================= -->
      <section class="cf-defer relative overflow-hidden pb-10 pt-5 sm:pb-14 sm:pt-7 md:pb-16 md:pt-8">
        <div class="relative mx-auto w-full px-4 sm:px-6 lg:px-[50px]">
          <h2 v-reveal class="cf-display cf-t break-words text-2xl font-black uppercase min-[425px]:text-3xl sm:text-4xl xl:text-[2.6rem]">
            Why Choose
            <span class="cf-or">{{ siteName }}?</span>
          </h2>

          <div class="cf-line-t mt-5 grid grid-cols-1 min-[520px]:grid-cols-2 min-[425px]:mt-6 sm:mt-8 lg:grid-cols-4">
            <div v-reveal="0" class="cf-why py-6 sm:px-7 sm:py-7">
              <div class="cf-icon flex h-12 w-12 items-center justify-center rounded sm:h-14 sm:w-14">
                <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z" />
                </svg>
              </div>
              <h3 class="cf-display cf-t mt-4 text-xl font-extrabold sm:mt-5 sm:text-2xl">Premium Facility</h3>
              <p class="cf-t-65 mt-2 text-[13px] leading-relaxed sm:text-sm">
                Well-maintained indoor play arena with quality equipment.
              </p>
            </div>

            <div v-reveal="120" class="cf-why py-6 sm:px-7 sm:py-7">
              <div class="cf-icon flex h-12 w-12 items-center justify-center rounded sm:h-14 sm:w-14">
                <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
              </div>
              <h3 class="cf-display cf-t mt-4 text-xl font-extrabold sm:mt-5 sm:text-2xl">Easy Booking</h3>
              <p class="cf-t-65 mt-2 text-[13px] leading-relaxed sm:text-sm">
                Book your preferred slot online in just a few clicks.
              </p>
            </div>

            <div v-reveal="240" class="cf-why py-6 sm:px-7 sm:py-7">
              <div class="cf-icon flex h-12 w-12 items-center justify-center rounded sm:h-14 sm:w-14">
                <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
              </div>
              <h3 class="cf-display cf-t mt-4 text-xl font-extrabold sm:mt-5 sm:text-2xl">Best Price</h3>
              <p class="cf-t-65 mt-2 text-[13px] leading-relaxed sm:text-sm">
                Affordable pricing suitable for everyone.
              </p>
            </div>

            <div v-reveal="360" class="cf-why py-6 sm:px-7 sm:py-7">
              <div class="cf-icon flex h-12 w-12 items-center justify-center rounded sm:h-14 sm:w-14">
                <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                </svg>
              </div>
              <h3 class="cf-display cf-t mt-4 text-xl font-extrabold sm:mt-5 sm:text-2xl">24/7 Support</h3>
              <p class="cf-t-65 mt-2 text-[13px] leading-relaxed sm:text-sm">
                Dedicated support whenever you need assistance.
              </p>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= GALLERY (Marquee, plan e thakle) ================= -->
      <section v-if="($page.props.features || []).includes('gallery')" class="cf-bg2 cf-defer relative overflow-hidden pb-10 pt-5 sm:pb-14 sm:pt-7 md:pb-16 md:pt-8">
        <div class="mx-auto w-full px-4 sm:px-6 lg:px-[50px]">
          <div class="flex items-end justify-between gap-3">
            <h2 v-reveal class="cf-display cf-t min-w-0 break-words text-2xl font-black uppercase min-[425px]:text-3xl sm:text-4xl xl:text-[2.6rem]">
              {{ siteName }}
              <span class="cf-or">Gallery</span>
            </h2>

            <Link
              v-if="galleryImages.length"
              :href="route('gallery')"
              class="mb-1 inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap text-xs font-bold uppercase tracking-[0.12em] text-brand-600 dark:text-brand-300 transition hover:gap-2.5 sm:mb-2 sm:text-sm sm:tracking-[0.14em]"
            >
              View all
              <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
            </Link>
          </div>

          <p v-if="!galleryImages.length" class="cf-t-50 mt-5 text-sm sm:mt-8">
            No gallery images available yet.
          </p>

          <div
            v-else
            class="cf-gallery-marquee mt-5 min-[425px]:mt-6 sm:mt-8"
            :class="{ 'cf-gallery-static': galleryTrackItems.length <= 1 }"
          >
            <div class="cf-gallery-fade cf-gallery-fade-l"></div>
            <div class="cf-gallery-fade cf-gallery-fade-r"></div>

            <div class="cf-gallery-track">
              <div
                v-for="item in galleryTrackItems"
                :key="item.key"
                class="cf-gallery-item"
              >
                <img
                  :src="item.image.thumb_url || item.image.url"
                  alt=""
                  loading="lazy"
                  decoding="async"
                  class="cf-gallery-img"
                />
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= CTA ================= -->
      <section class="cf-defer relative isolate overflow-hidden bg-[#0B1634] px-4 py-14 text-center text-white sm:px-6 sm:py-24 md:py-32">
        <svg
          class="cf-breathe pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/10"
          viewBox="0 0 800 400"
          preserveAspectRatio="xMidYMid slice"
          fill="none"
          stroke="currentColor"
          stroke-width="2.5"
        >
          <line x1="400" y1="0" x2="400" y2="400" />
          <circle class="cf-ring-spin" cx="400" cy="200" r="90" />
          <rect x="0" y="110" width="110" height="180" />
          <rect x="690" y="110" width="110" height="180" />
        </svg>

        <div class="relative mx-auto max-w-4xl">
          <p class="cf-float-y inline-block max-w-full rounded-full border border-white/40 px-3.5 py-1.5 text-xs font-bold min-[425px]:px-4 sm:text-[13px]">
            {{ siteName }}
          </p>

          <h2 v-reveal:zoom class="cf-display mt-5 text-3xl font-black uppercase min-[375px]:text-[2.1rem] min-[425px]:mt-6 min-[425px]:text-4xl sm:mt-7 sm:text-5xl md:text-6xl xl:text-7xl">
            Ready to Book Your<br class="hidden md:block" />
            <span>Indoor Slot?</span>
          </h2>

          <p v-reveal="150" class="mx-auto mt-4 max-w-2xl text-[13px] font-medium leading-relaxed text-white/80 min-[425px]:mt-5 min-[425px]:text-sm sm:mt-6 sm:text-[15px] md:text-base">
            Experience a premium indoor sports environment with hassle-free online booking.
            Reserve your preferred slot in just a few clicks and enjoy playing
            with your friends.
          </p>

          <div v-reveal="300" class="mt-8 flex flex-col items-center justify-center gap-3 min-[425px]:mt-9 sm:mt-11 sm:flex-row sm:gap-4">
            <!-- Book Now → Available Time Slots section e scroll -->
            <a
              href="#slots"
              @click.prevent="goToSlots"
              class="cf-btn cf-pulse-dark inline-flex w-full items-center justify-center rounded-full bg-brand px-8 py-3 text-sm text-white hover:bg-brand-hover sm:w-auto sm:px-10 sm:py-3.5 sm:text-[15px]"
            >
              Book Now
            </a>

            <a
              href="/contact"
              class="cf-btn inline-flex w-full items-center justify-center rounded-full border-2 border-white/60 px-8 py-3 text-sm text-white hover:bg-white hover:text-[#0B1634] sm:w-auto sm:px-10 sm:py-3.5 sm:text-[15px]"
            >
              Contact
            </a>
          </div>
        </div>
      </section>

      <!-- ================= VISITOR COUNTER ================= -->
      <VisitorCounter :stats="visitorStats" />

      <!-- ================= FOOTER ================= -->
      <PublicFooter />
    </div>

    <!-- ================= BOOKING DRAWER ================= -->
    <Teleport to="body">
      <Transition name="cf-fade">
        <div
          v-if="drawerOpen"
          class="fixed inset-0 z-[100] bg-[#0B1634]/75"
          @click="closeDrawer"
        ></div>
      </Transition>

      <Transition name="cf-slide">
        <aside
          v-if="drawerOpen"
          class="cf-root cf-page cf-drawer fixed right-0 top-0 z-[101] flex h-full w-full max-w-md flex-col shadow-2xl"
        >
          <div class="cf-court flex items-center justify-between gap-3 border-b-4 border-brand px-4 py-3.5 text-white min-[425px]:px-5 min-[425px]:py-4 sm:px-6">
            <div class="min-w-0">
              <h3 class="cf-display text-xl font-extrabold uppercase min-[425px]:text-2xl">Booking Summary</h3>
              <p class="text-[11px] text-white/70 min-[425px]:text-xs">Review the details and complete your payment</p>
            </div>
            <button
              type="button"
              @click="closeDrawer"
              class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 border-white/50 text-white transition duration-300 hover:rotate-90 hover:bg-white hover:text-[#0B1634]"
              aria-label="Close"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <div v-if="bookingDone" class="flex min-h-0 flex-1 flex-col items-center overflow-y-auto overscroll-contain px-5 py-6 text-center [&>:first-child]:mt-auto [&>:last-child]:mb-auto sm:px-6">
            <div class="cf-success flex h-16 w-16 items-center justify-center rounded-full bg-brand text-white">
              <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path class="cf-check" pathLength="1" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </div>
            <h4 class="cf-pop cf-display cf-t mt-5 text-2xl font-extrabold uppercase min-[425px]:text-3xl">Booking Request Submitted!</h4>
            <p class="cf-pop cf-t-70 mt-2 text-sm leading-relaxed">
              Your booking will be confirmed after your payment is verified.
            </p>
            <!-- 🧾 Voucher: print / PDF download -->
            <div v-if="voucherCode" class="cf-pop mt-5 w-full max-w-sm rounded-md border border-dashed border-current/30 p-4">
              <p class="cf-t-60 text-xs font-semibold uppercase tracking-wider">Booking code</p>
              <p class="cf-t mt-1 font-mono text-lg font-extrabold tracking-widest">{{ voucherCode }}</p>
              <div class="mt-4 grid grid-cols-2 gap-2">
                <a
                  :href="'/voucher/' + voucherCode + '?print=1'"
                  target="_blank"
                  rel="noopener"
                  class="cf-btn cf-btn-ink rounded-full px-3 py-2.5 text-center text-sm"
                >
                  Print Voucher
                </a>
                <a
                  :href="'/voucher/' + voucherCode + '?download=1'"
                  target="_blank"
                  rel="noopener"
                  class="cf-btn cf-btn-ink rounded-full px-3 py-2.5 text-center text-sm"
                >
                  Download PDF
                </a>
              </div>
              <p class="cf-t-60 mt-3 text-[11px] leading-snug">Keep your booking code. Open the voucher link anytime to see your booking status.</p>
            </div>
            <button
              type="button"
              @click="closeDrawer"
              class="cf-btn cf-btn-ink mt-6 rounded-full px-8 py-3 text-sm"
            >
              Close
            </button>
          </div>

          <div v-else class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 min-[425px]:px-5 sm:px-6">
            <div class="cf-pop cf-receipt rounded-md p-3">
              <div class="grid grid-cols-2 gap-x-3 gap-y-2 text-[12.5px]">
                <div v-if="showGroundGroups && selectedGroundName" class="min-w-0">
                  <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Ground</span>
                  <span class="cf-t block truncate font-bold">{{ selectedGroundName }}</span>
                </div>
                <div v-if="selectedGroundLocation" class="min-w-0">
                  <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Location</span>
                  <span class="cf-t block truncate font-bold">{{ selectedGroundLocation }}</span>
                </div>
                <div class="min-w-0">
                  <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Date</span>
                  <span class="cf-t block font-bold">{{ formatLabel(currentDate) }}</span>
                </div>
                <div class="min-w-0">
                  <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Category</span>
                  <span class="cf-t block truncate font-bold">{{ selectedSportName || 'Any (Open)' }}</span>
                </div>
                <div class="col-span-2 flex items-center justify-between gap-3">
                  <div>
                    <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Time · {{ totalDurationLabel || '—' }}</span>
                    <span class="cf-t block font-bold">{{ fmt12(rangeStart) }} – {{ fmt12(rangeEnd) }}</span>
                  </div>
                  <div class="text-right">
                    <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Total</span>
                    <s v-if="totalOldPrice > totalPrice" class="cf-t-50 mr-1.5 text-sm font-bold">৳{{ totalOldPrice }}</s>
                    <span class="cf-display cf-price text-xl font-extrabold leading-none">৳{{ totalPrice }}</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Play Time: continuous extra ghonta add/remove (kono limit nai) -->
            <div class="mt-3">
              <p class="cf-t mb-1.5 text-[13px] font-bold">
                Play Time
                <span class="cf-t-60 text-[11px] font-semibold">(add more hours if you like)</span>
              </p>
              <div class="flex flex-wrap items-center gap-2">
                <button
                  v-if="nextOptions.before"
                  type="button"
                  class="cf-add"
                  @click="addSlot(nextOptions.before)"
                >
                  + {{ fmt12(nextOptions.before.start_time) }} – {{ fmt12(nextOptions.before.end_time) }} · ৳{{ nextOptions.before.price }}
                </button>

                <span v-for="s in sortedSelected" :key="s.id" class="cf-sel">
                  {{ fmt12(s.start_time) }} – {{ fmt12(s.end_time) }}
                  <button
                    v-if="canRemove(s)"
                    type="button"
                    class="cf-sel-x"
                    :aria-label="`Remove ${fmt12(s.start_time)} slot`"
                    @click="removeSlot(s)"
                  >×</button>
                </span>

                <button
                  v-if="nextOptions.after"
                  type="button"
                  class="cf-add"
                  @click="addSlot(nextOptions.after)"
                >
                  + {{ fmt12(nextOptions.after.start_time) }} – {{ fmt12(nextOptions.after.end_time) }} · ৳{{ nextOptions.after.price }}
                </button>
              </div>
              <p v-if="!nextOptions.before && !nextOptions.after" class="cf-t-60 mt-2 text-xs leading-relaxed">
                No more continuous slot is free right before or after this time.
              </p>
            </div>

            <!-- Category select (optional) -->
            <div v-if="sports.length" class="mt-3">
              <p class="cf-t mb-1.5 text-[13px] font-bold">
                Category
                <span class="cf-t-60 text-[11px] font-semibold">(Optional — play any game you like)</span>
              </p>
              <div class="flex flex-wrap gap-2">
                <button
                  type="button"
                  class="cf-cat"
                  :class="{ 'cf-cat-on': !selectedSportId }"
                  @click="selectedSportId = ''"
                >
                  Any / Not sure
                </button>
                <button
                  v-for="s in sports"
                  :key="s.id"
                  type="button"
                  class="cf-cat"
                  :class="{ 'cf-cat-on': String(selectedSportId) === String(s.id) }"
                  @click="selectSport(s.id)"
                >
                  {{ s.name }}
                </button>
              </div>
              <p v-if="errors.sport_id" class="cf-pop mt-1 px-2 text-xs text-red-500">{{ errors.sport_id }}</p>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-2">
              <div class="min-w-0">
                <div class="cf-field rounded-lg px-3 py-2 transition">
                  <label class="cf-t-60 mb-0.5 block text-[11px] font-semibold">Name</label>
                  <input
                    v-model="form.name"
                    type="text"
                    placeholder="Your name"
                    class="cf-t w-full bg-transparent text-sm font-bold outline-none"
                  />
                </div>
                <p v-if="errors.name" class="cf-pop mt-1 px-1 text-[11px] text-red-500">{{ errors.name }}</p>
              </div>

              <div class="min-w-0">
                <div class="cf-field rounded-lg px-3 py-2 transition">
                  <label class="cf-t-60 mb-0.5 block text-[11px] font-semibold">Mobile Number</label>
                  <input
                    v-model="form.phone"
                    type="tel"
                    inputmode="numeric"
                    maxlength="11"
                    placeholder="01XXXXXXXXX"
                    class="cf-t w-full bg-transparent text-sm font-bold outline-none"
                  />
                </div>
                <p v-if="errors.phone" class="cf-pop mt-1 px-1 text-[11px] text-red-500">{{ errors.phone }}</p>
              </div>
            </div>

            <!-- ===== Payment Method (backend settings theke) ===== -->
            <div class="mt-4">
              <p class="cf-t mb-1.5 text-[13px] font-bold">Payment Method</p>

              <p v-if="!paymentMethodList.length" class="cf-t-60 rounded-lg px-4 py-3 text-xs cf-field">
                No payment method available right now. Please contact us.
              </p>

              <div v-else class="grid grid-cols-2 gap-2.5 min-[425px]:gap-3">
                <button
                  v-for="m in paymentMethodList"
                  :key="m.id"
                  type="button"
                  @click="selectPayment(m.id)"
                  class="flex min-w-0 items-center justify-between rounded-lg px-3 py-2 text-left text-white transition hover:-translate-y-0.5"
                  :class="paymentMethod === m.id ? 'ring-2 ring-brand ring-offset-2' : (paymentMethod ? 'opacity-60' : '')"
                  :style="{ background: m.color }"
                >
                  <span class="flex min-w-0 items-center gap-2 min-[425px]:gap-2.5">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white/20 text-sm font-extrabold min-[425px]:h-8 min-[425px]:w-8">{{ m.name.charAt(0).toUpperCase() }}</span>
                    <span class="min-w-0">
                      <span class="block truncate text-[13px] font-bold">{{ m.name }}</span>
                      <span class="block truncate text-[10px] font-semibold uppercase tracking-wide text-white/80">{{ m.type }}</span>
                    </span>
                  </span>
                  <svg v-if="paymentMethod === m.id" class="cf-pop ml-1 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                  </svg>
                </button>
              </div>
              <p v-if="errors.payment" class="cf-pop mt-1 px-2 text-xs text-red-500">{{ errors.payment }}</p>

              <!-- 💰 Pay now / Due -->
              <div class="cf-receipt mt-2.5 rounded-md p-3">
                <div class="flex items-center justify-between gap-3 text-[12.5px]">
                  <span class="cf-t-60">
                    Minimum advance
                    <template v-if="advance.mode === 'percent' && advance.value < 100">({{ advance.value }}%)</template>
                    <template v-if="advance.mode === 'fixed'">(৳{{ advance.value }}/hour)</template>
                  </span>
                  <span class="cf-t font-bold">৳{{ requiredAdvance }}</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                  <button v-for="o in payOptions" :key="o" type="button" @click="setPay(o === requiredAdvance ? null : o)"
                    class="rounded-full px-2.5 py-1 text-[11.5px] font-bold transition active:scale-95"
                    :class="payAmount === o ? 'bg-brand text-white' : 'cf-field cf-t'">{{ o === totalPrice ? 'Full' : 'Pay' }} ৳{{ o }}</button>
                </div>
                <div v-if="requiredAdvance < totalPrice" class="cf-field mt-2 rounded-lg px-3 py-1.5">
                  <label class="cf-t-60 block text-[11px] font-semibold">Amount to pay (৳{{ requiredAdvance }} – ৳{{ totalPrice }})</label>
                  <input :value="payInput === null ? payAmount : payInput" @input="payInput = $event.target.value" type="number" inputmode="numeric" :min="requiredAdvance" :max="totalPrice" step="1"
                    class="cf-t w-full bg-transparent text-sm font-bold outline-none" />
                </div>
                <div class="cf-dash mt-2.5 border-t border-dashed"></div>
                <div class="mt-2 grid grid-cols-2 gap-3">
                  <div>
                    <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">You pay now</span>
                    <span class="cf-display cf-price text-lg font-extrabold leading-tight">৳{{ payAmount }}</span>
                  </div>
                  <div class="text-right">
                    <span class="cf-t-60 block text-[10px] font-semibold uppercase tracking-wide">Due at venue</span>
                    <span class="cf-t text-lg font-extrabold leading-tight">৳{{ dueAfter }}</span>
                  </div>
                </div>
                <p v-if="errors.amount" class="cf-pop mt-1.5 text-[11px] text-red-500">{{ errors.amount }}</p>
              </div>

              <div v-if="selectedMethod && online" class="cf-pop cf-receipt mt-2.5 rounded-md p-3">
                <p class="cf-t-70 text-xs leading-relaxed">
                  You will pay <b class="cf-or">৳{{ payAmount }}</b> on the secure <b class="cf-t">{{ selectedMethod.name }}</b> page. Your booking confirms automatically.
                </p>
              </div>

              <div v-else-if="selectedMethod" :key="paymentMethod" class="cf-pop cf-receipt mt-2.5 rounded-md p-3">
                <p class="cf-t-70 text-xs leading-relaxed">
                  Please <b class="cf-t">{{ typeAction(paymentType) }}</b> to this {{ paymentLabel }}
                  <b class="cf-t">{{ paymentType }}</b> number:
                </p>
                <div
                  class="mt-2 flex items-center justify-between gap-2 rounded-md px-3 py-2.5 min-[425px]:gap-3 min-[425px]:px-4 min-[425px]:py-3"
                  :style="{ background: paymentColor + '1A', border: '1px solid ' + paymentColor + '4D' }"
                >
                  <span class="cf-display cf-t min-w-0 break-all text-lg font-extrabold tracking-wide min-[425px]:text-xl">{{ paymentNumber || '—' }}</span>
                  <button
                    v-if="paymentNumber"
                    type="button"
                    @click="copyNumber"
                    class="shrink-0 rounded-full px-3 py-1.5 text-xs font-bold text-white transition active:scale-90"
                    :style="{ background: paymentColor }"
                  >
                    {{ copied ? 'Copied ✓' : 'Copy' }}
                  </button>
                </div>
                <p class="cf-t-70 mt-2 text-[11.5px] leading-snug">
                  Send <b class="cf-or">৳{{ payAmount }}</b>, then enter the <b class="cf-t">Transaction ID</b> below.
                </p>
                <p v-if="selectedMethod.instructions" class="cf-t-60 mt-1.5 text-[11px] leading-snug">
                  {{ selectedMethod.instructions }}
                </p>
              </div>
            </div>

            <div v-if="!online" class="mt-3 space-y-2">
              <div>
                <div class="cf-field rounded-lg px-3 py-2 transition">
                  <label class="cf-t-60 mb-0.5 block text-[11px] font-semibold">Transaction ID</label>
                  <input
                    v-model="form.transaction_id"
                    type="text"
                    placeholder="e.g. 9A7B6C5D4E"
                    class="cf-t w-full bg-transparent text-sm font-bold uppercase outline-none"
                  />
                </div>
                <p v-if="errors.transaction_id" class="cf-pop mt-1 px-2 text-xs text-red-500">{{ errors.transaction_id }}</p>
              </div>

              <div>
                <label class="cf-field flex cursor-pointer items-center justify-between gap-3 rounded-lg px-3 py-2 transition">
                  <span class="min-w-0">
                    <span class="cf-t-60 block text-[11px] font-semibold">Payment Screenshot (Optional)</span>
                    <span class="cf-t block truncate text-[13px] font-bold">
                      {{ screenshotFile ? screenshotFile.name : 'Choose image…' }}
                    </span>
                  </span>
                  <svg class="cf-or h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4-4a3 3 0 014 0l4 4m-2-2l1-1a3 3 0 014 0l2 2M4 20h16a2 2 0 002-2V6a2 2 0 00-2-2H4a2 2 0 00-2 2v12a2 2 0 002 2z" />
                  </svg>
                  <input type="file" accept="image/*" class="hidden" @change="onScreenshot" />
                </label>
                <p v-if="errors.screenshot" class="cf-pop mt-1 px-2 text-xs text-red-500">{{ errors.screenshot }}</p>
              </div>
            </div>

            <p v-if="errors.slot_id || errors.slot_ids || errors.date || errors.message" class="cf-pop mt-3 px-2 rounded bg-red-50 py-2 text-xs font-semibold text-red-600">
              {{ errors.slot_id || errors.slot_ids || errors.date || errors.message }}
            </p>
          </div>

          <div v-if="!bookingDone" class="cf-line-t px-4 py-3 min-[425px]:px-5 min-[425px]:py-4 sm:px-6">
            <button
              type="button"
              @click="submitBooking"
              :disabled="submitting"
              class="cf-btn cf-btn-or flex w-full items-center justify-center gap-2 rounded-lg px-6 py-3 text-sm min-[425px]:py-3.5 sm:text-[15px] disabled:cursor-not-allowed disabled:opacity-60"
            >
              {{ submitting ? (online ? 'Opening payment…' : 'Submitting…') : online ? `Pay ৳${payAmount} with ${selectedMethod.name}` : 'Confirm Booking' }}
            </button>
          </div>
        </aside>
      </Transition>
    </Teleport>
  </PublicLayout>
</template>

<style>
:root {
  color-scheme: light;
  --cf-bg: 245 247 250;
  --cf-bg2: 222 229 244;
  --cf-court: 15 35 82;
  --cf-t: 11 22 52;
  --cf-card: 255 255 255;
  --cf-line: 11 22 52;
  --cf-or: var(--brand);
  --cf-or-text: var(--brand-text);
  --cf-ok: 21 128 61;
  --cf-field: 11 22 52;
  --cf-field-a: 0.05;
  /* Booked (red) / Pending (amber) slot colors */
  --cf-bk: 254 226 226;
  --cf-bk-st: 185 28 28;
  --cf-pn: 254 243 199;
  --cf-pn-st: 180 83 9;
}

:root.dark {
  color-scheme: dark;
  --cf-bg: 9 16 38;
  --cf-bg2: 13 24 56;
  --cf-court: 15 30 70;
  --cf-t: 236 241 255;
  --cf-card: 18 31 72;
  --cf-line: 236 241 255;
  --cf-or: var(--brand);
  --cf-or-text: var(--brand-light);
  --cf-ok: 74 222 128;
  --cf-field: 236 241 255;
  --cf-field-a: 0.07;
  --cf-bk: 76 24 36;
  --cf-bk-st: 252 165 165;
  --cf-pn: 70 48 12;
  --cf-pn-st: 252 211 77;
}

@media (prefers-color-scheme: dark) {
  :root:not(.light) {
    color-scheme: dark;
    --cf-bg: 9 16 38;
    --cf-bg2: 13 24 56;
    --cf-court: 15 30 70;
    --cf-t: 236 241 255;
    --cf-card: 18 31 72;
    --cf-line: 236 241 255;
    --cf-or: var(--brand);
    --cf-or-text: var(--brand-light);
    --cf-ok: 74 222 128;
    --cf-field: 236 241 255;
    --cf-field-a: 0.07;
    --cf-bk: 76 24 36;
    --cf-bk-st: 252 165 165;
    --cf-pn: 70 48 12;
    --cf-pn-st: 252 211 77;
  }
}

.cf-root { font-family: 'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif; overflow-x: clip; -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
.cf-display { font-family: 'Big Shoulders Display', 'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif; line-height: 0.95; letter-spacing: 0.005em; }
.cf-page { background: rgb(var(--cf-bg)); color: rgb(var(--cf-t)); transition: background-color 0.3s ease, color 0.3s ease; }
.cf-bg2 { background: rgb(var(--cf-bg2)); }
.cf-court { background: rgb(var(--cf-court)); }

/* 🌙 Dropdown (select) option — light + dark duitate lekha dekha jabe */
.cf-root select option {
  background: rgb(var(--cf-card));
  color: rgb(var(--cf-t));
}

/* ⚡ Screen er bahire thaka section gulo render skip kore — page onek halka hoy */
.cf-defer { content-visibility: auto; contain-intrinsic-size: auto 700px; }

.cf-t { color: rgb(var(--cf-t)); }
.cf-t-80 { color: rgb(var(--cf-t) / 0.8); }
.cf-t-75 { color: rgb(var(--cf-t) / 0.75); }
.cf-t-70 { color: rgb(var(--cf-t) / 0.7); }
.cf-t-65 { color: rgb(var(--cf-t) / 0.65); }
.cf-t-60 { color: rgb(var(--cf-t) / 0.6); }
.cf-t-50 { color: rgb(var(--cf-t) / 0.5); }
.cf-t-40 { color: rgb(var(--cf-t) / 0.4); }
.cf-or { color: rgb(var(--cf-or-text)); }
.cf-ok { color: rgb(var(--cf-ok)); }
.cf-or-hero { color: rgb(var(--cf-or)); }
.cf-price { color: rgb(var(--cf-or-text)); }

.cf-hero { background: rgb(15 35 82); }
/* Hero image ekhon clear dekha jay — overlay halka kora hoyeche (left e text er jonno ektu beshi, right e ekdom halka) */
.cf-hero-tint { background: linear-gradient(100deg, rgb(10 28 68 / 0.62) 0%, rgb(15 35 82 / 0.34) 55%, rgb(15 35 82 / 0.16) 100%); }
:root.dark .cf-hero-tint { background: linear-gradient(100deg, rgb(9 20 56 / 0.7) 0%, rgb(14 34 92 / 0.42) 55%, rgb(14 34 92 / 0.22) 100%); }

.cf-panel {
  background: rgb(var(--cf-card));
  color: rgb(var(--cf-t));
  border-top: 6px solid rgb(var(--cf-or));
  box-shadow: 0 0 0 1px rgb(var(--cf-line) / 0.12);
}
.cf-chip { background: transparent; border: 1px solid rgb(var(--cf-line) / 0.22); }
.cf-field { background: rgb(var(--cf-field) / var(--cf-field-a)); border: 1px solid rgb(var(--cf-line) / 0.15); }
.cf-field input,
.cf-field select,
.cf-field input:focus,
.cf-field select:focus { border: 0; padding: 0; background-color: transparent; background-image: none; box-shadow: none; }
/* Find & Book: puro ghor click kora jay */
.cf-pick { position: relative; height: 3rem; padding: 0 0.75rem; transition: border-color 0.2s ease, box-shadow 0.2s ease; }
.cf-pick:hover { border-color: rgb(var(--cf-or) / 0.6); }
.cf-pick-label { position: absolute; top: 0.375rem; left: 0; padding-left: 0.75rem; font-size: 11px; line-height: 0.875rem; font-weight: 600; }
.cf-pick .cf-hit, .cf-pick .cf-hit:focus {
  position: absolute; inset: 0; width: 100%; height: 100%; min-width: 0; margin: 0; cursor: pointer; outline: none;
  -webkit-appearance: none; appearance: none; border-radius: inherit;
  padding: 1.25rem 2rem 0.3125rem 0.75rem; line-height: 1.25rem;
}
.cf-pick .cf-hit-static { cursor: default; padding-right: 0.75rem; line-height: 1.25rem; }
.cf-pick .cf-hit-icon, .cf-pick .cf-hit-icon:focus { padding-left: 2.625rem; }
.cf-pick input::-webkit-date-and-time-value { text-align: left; }
.cf-pick input::-webkit-calendar-picker-indicator { display: none; }
@media (min-width: 425px) {
  .cf-pick .cf-hit, .cf-pick .cf-hit:focus, .cf-pick-label { padding-left: 2.625rem; }
}
.cf-field select option { background: rgb(var(--cf-card)); color: rgb(var(--cf-t)); }
.cf-field:focus-within { border-color: rgb(var(--cf-or)); box-shadow: 0 0 0 2px rgb(var(--cf-or) / 0.35); }
.cf-receipt { background: rgb(var(--cf-card)); border: 1px solid rgb(var(--cf-line) / 0.15); }
.cf-line-t { border-top: 1px solid rgb(var(--cf-line) / 0.18); }
.cf-dash { border-color: rgb(var(--cf-line) / 0.25); }
.cf-icon { color: rgb(var(--cf-or-text)); border: 2px solid rgb(var(--cf-or)); transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), background-color 0.25s ease, color 0.25s ease; }

.cf-why { border-bottom: 1px solid rgb(var(--cf-line) / 0.18); }
@media (min-width: 1024px) {
  .cf-why { border-bottom: 0; border-left: 1px solid rgb(var(--cf-line) / 0.18); }
  .cf-why:first-child { border-left: 0; padding-left: 0; }
}

.cf-note { border-left: 4px solid; }
.cf-note-ok { background: rgb(var(--cf-ok) / 0.12); border-color: rgb(var(--cf-ok)); }
.cf-note-warn { background: rgb(var(--cf-or) / 0.12); border-color: rgb(var(--cf-or)); }
.cf-note-neutral { background: rgb(var(--cf-t) / 0.06); border-color: rgb(var(--cf-t) / 0.3); }

.cf-btn { font-weight: 800; transition: transform 0.15s ease, background-color 0.2s ease, color 0.2s ease; }
.cf-btn:hover { transform: translateY(-2px); }
.cf-btn:active { transform: translateY(0); }
.cf-btn:focus-visible { outline: 3px solid rgb(var(--cf-or)); outline-offset: 3px; }
.cf-btn-or { background: rgb(var(--cf-or)); color: #fff; }
.cf-btn-or:hover { background: rgb(var(--brand-hover)); }
/* 🪟 Glass effect — background halka transparent + blur, pichoner image halka dekha jay */
.cf-btn-white {
  border: 2px solid rgb(255 255 255 / 0.55);
  color: #fff;
  background: rgb(255 255 255 / 0.12);
  -webkit-backdrop-filter: blur(10px) saturate(140%);
  backdrop-filter: blur(10px) saturate(140%);
  box-shadow: 0 8px 24px -12px rgb(0 0 0 / 0.35), inset 0 1px 0 rgb(255 255 255 / 0.25);
}
.cf-btn-white:hover { background: #fff; color: #0B1634; }
.cf-btn-ink { background: rgb(var(--cf-t)); color: rgb(var(--cf-bg)); }
.cf-btn-ink:hover { background: rgb(var(--cf-or)); color: #fff; }

.cf-slots-glow { background: radial-gradient(60% 55% at 50% 0%, rgb(255 255 255 / 0.14), transparent 70%); }
.cf-state { border: 1.5px dashed rgb(255 255 255 / 0.35); background: rgb(255 255 255 / 0.06); }
.cf-state-warn { border-color: rgb(var(--cf-or) / 0.85); background: rgb(var(--cf-or) / 0.14); color: #fff; }

/* ============ CATEGORY CHIPS (booking drawer) ============ */
.cf-cat {
  padding: 0.5rem 1rem;
  border-radius: 9999px;
  font-size: 0.8rem;
  font-weight: 800;
  color: rgb(var(--cf-t));
  background: transparent;
  border: 1.5px solid rgb(var(--cf-line) / 0.25);
  transition: transform 0.15s ease, background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease;
}
.cf-cat:hover { border-color: rgb(var(--cf-or)); transform: translateY(-1px); }
.cf-cat:focus-visible { outline: 3px solid rgb(var(--cf-or)); outline-offset: 2px; }
.cf-cat-on { background: rgb(var(--cf-or)); color: #fff; border-color: rgb(var(--cf-or)); }
/* ============ /CATEGORY CHIPS ============ */

/* ============ MULTI-HOUR (Play Time chips) ============ */
.cf-sel {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.5rem 0.9rem;
  border-radius: 9999px;
  font-size: 0.8rem;
  font-weight: 800;
  background: rgb(var(--cf-or));
  color: #fff;
}
.cf-sel-x {
  display: inline-flex;
  width: 1.2rem;
  height: 1.2rem;
  align-items: center;
  justify-content: center;
  border-radius: 9999px;
  background: rgb(11 22 52 / 0.15);
  font-size: 0.95rem;
  line-height: 1;
  transition: background-color 0.2s ease;
}
.cf-sel-x:hover { background: rgb(11 22 52 / 0.32); }
.cf-sel-x:focus-visible { outline: 2px solid #0B1634; outline-offset: 2px; }
.cf-add {
  padding: 0.5rem 1rem;
  border-radius: 9999px;
  font-size: 0.8rem;
  font-weight: 800;
  color: rgb(var(--cf-or-text));
  background: transparent;
  border: 1.5px dashed rgb(var(--cf-or));
  transition: transform 0.15s ease, background-color 0.2s ease;
}
.cf-add:hover { background: rgb(var(--cf-or) / 0.12); transform: translateY(-1px); }
.cf-add:focus-visible { outline: 3px solid rgb(var(--cf-or)); outline-offset: 2px; }
/* ============ /MULTI-HOUR ============ */

.cf-tile {
  position: relative;
  overflow: hidden;
  border-radius: 18px;
  background: rgb(var(--cf-card));
  color: rgb(var(--cf-t));
  box-shadow: 0 22px 40px -26px rgb(0 0 0 / 0.6);
  transition: transform 0.25s ease, box-shadow 0.25s ease;
}
.cf-tile-on:hover {
  transform: translateY(-4px);
  box-shadow: 0 0 0 2px rgb(var(--cf-or)), 0 28px 46px -24px rgb(var(--cf-or) / 0.6);
}
.cf-tile-on .cf-tile-top { background: linear-gradient(180deg, rgb(var(--cf-or) / 0.1), transparent 75%); }
.cf-tile-off { opacity: 0.6; filter: saturate(0.35); }

/* 🌙 Dark mode: card ar pichoner court er rong prae ek chhilo — card ke ujjol + border */
:root.dark .cf-tile-on, :root.dark .cf-tile-off { background: rgb(36 54 108); box-shadow: 0 0 0 1px rgb(255 255 255 / 0.22), 0 22px 40px -22px rgb(0 0 0 / 0.85); }
:root.dark .cf-tile-on:hover { box-shadow: 0 0 0 2px rgb(var(--brand-light)), 0 28px 46px -24px rgb(0 0 0 / 0.85); }
:root.dark .cf-tile-on .cf-tile-top { background: linear-gradient(180deg, rgb(255 255 255 / 0.07), transparent 75%); }
:root.dark .cf-tile .cf-price { color: rgb(var(--b200)); }

/* ============ BOOKED / PENDING TILE (light + dark e clear) ============ */
.cf-tile-booked {
  background: rgb(var(--cf-bk));
  box-shadow: 0 0 0 2px rgb(var(--cf-bk-st) / 0.75), 0 22px 40px -26px rgb(0 0 0 / 0.6);
}
.cf-tile-booked .cf-tile-top { background: linear-gradient(180deg, rgb(var(--cf-bk-st) / 0.14), transparent 80%); }
.cf-tile-booked .cf-track-dot { background: rgb(var(--cf-bk-st)); box-shadow: 0 0 0 4px rgb(var(--cf-bk-st) / 0.2); }
.cf-tile-booked .cf-track-line { background: linear-gradient(90deg, rgb(var(--cf-bk-st)), rgb(var(--cf-t) / 0.18)); }

.cf-tile-pending {
  background: rgb(var(--cf-pn));
  box-shadow: 0 0 0 2px rgb(var(--cf-pn-st) / 0.75), 0 22px 40px -26px rgb(0 0 0 / 0.6);
}
.cf-tile-pending .cf-tile-top { background: linear-gradient(180deg, rgb(var(--cf-pn-st) / 0.14), transparent 80%); }
.cf-tile-pending .cf-track-dot { background: rgb(var(--cf-pn-st)); box-shadow: 0 0 0 4px rgb(var(--cf-pn-st) / 0.2); }
.cf-tile-pending .cf-track-line { background: linear-gradient(90deg, rgb(var(--cf-pn-st)), rgb(var(--cf-t) / 0.18)); }

/* Booked kora manush er naam — boro, bold, pill e */
.cf-who {
  display: flex;
  align-items: center;
  min-width: 0;
  padding: 0.4rem 0.75rem;
  border-radius: 10px;
  color: rgb(var(--cf-t));
  background: rgb(var(--cf-t) / 0.08);
  border: 1px solid rgb(var(--cf-t) / 0.22);
}
.cf-tile-booked .cf-who { border-color: rgb(var(--cf-bk-st) / 0.55); background: rgb(var(--cf-bk-st) / 0.12); }
.cf-tile-pending .cf-who { border-color: rgb(var(--cf-pn-st) / 0.55); background: rgb(var(--cf-pn-st) / 0.12); }
/* ============ /BOOKED / PENDING TILE ============ */

/* ⏳ Hold countdown text (On hold slot e) */
.cf-wait { color: rgb(var(--cf-pn-st)); font-variant-numeric: tabular-nums; }

.cf-notch {
  position: absolute;
  top: -11px;
  width: 22px;
  height: 22px;
  border-radius: 9999px;
  background: rgb(var(--cf-court));
}
.cf-notch-l { left: -11px; }
.cf-notch-r { right: -11px; }

.cf-track { display: flex; align-items: center; }
.cf-track-dot { flex-shrink: 0; width: 10px; height: 10px; border-radius: 9999px; background: rgb(var(--cf-or)); box-shadow: 0 0 0 4px rgb(var(--cf-or) / 0.18); }
.cf-track-line { flex: 1; height: 2px; margin: 0 6px; background: linear-gradient(90deg, rgb(var(--cf-or)), rgb(var(--cf-t) / 0.18)); border-radius: 2px; }
.cf-tile-off .cf-track-dot { background: rgb(var(--cf-t) / 0.35); box-shadow: none; }
.cf-tile-off .cf-track-line { background: rgb(var(--cf-t) / 0.18); }

.cf-dur { color: rgb(var(--cf-t) / 0.6); }
.cf-book { box-shadow: 0 12px 24px -12px rgb(var(--cf-or) / 0.9); }
.cf-st-ok { color: rgb(var(--cf-ok)); background: rgb(var(--cf-ok) / 0.14); }
.cf-st-off { color: rgb(var(--cf-t) / 0.6); background: rgb(var(--cf-t) / 0.08); }
.cf-st-booked { color: rgb(var(--cf-bk-st)); background: rgb(var(--cf-bk-st) / 0.16); border: 1px solid rgb(var(--cf-bk-st) / 0.55); }
.cf-st-pen { color: rgb(var(--cf-pn-st)); background: rgb(var(--cf-pn-st) / 0.18); border: 1px solid rgb(var(--cf-pn-st) / 0.55); }
/* ⚡ static dot (prottek slot e infinite box-shadow animation chhilo — bondho) */
.cf-dot-ok { background: rgb(var(--cf-ok)); box-shadow: 0 0 0 3px rgb(var(--cf-ok) / 0.2); }
.cf-dot-off { background: rgb(var(--cf-t) / 0.4); }
.cf-dot-booked { background: rgb(var(--cf-bk-st)); box-shadow: 0 0 0 3px rgb(var(--cf-bk-st) / 0.25); }
.cf-dot-pen { background: rgb(var(--cf-pn-st)); box-shadow: 0 0 0 3px rgb(var(--cf-pn-st) / 0.25); }

.cf-photo { border: 6px solid rgb(var(--cf-card)); border-radius: 2px; background: rgb(var(--cf-card)); transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.35s ease; }
.cf-photo:hover { transform: rotate(-1.2deg) scale(1.03); z-index: 5; box-shadow: 0 24px 40px -18px rgb(0 0 0 / 0.55); }

@keyframes cf-rise {
  from { transform: translateY(14px); }
  to { transform: translateY(0); }
}
.cf-rise { animation: cf-rise 0.6s cubic-bezier(0.2, 0.7, 0.2, 1) both; }
.cf-delay { animation-delay: 0.15s; }
.cf-d1 { animation-delay: 0.05s; }
.cf-d2 { animation-delay: 0.18s; }
.cf-d3 { animation-delay: 0.32s; }
.cf-d4 { animation-delay: 0.46s; }
.cf-d5 { animation-delay: 0.6s; }

.cf-fade-enter-active, .cf-fade-leave-active { transition: opacity 0.3s ease; }
.cf-fade-enter-from, .cf-fade-leave-to { opacity: 0; }
.cf-slide-enter-active, .cf-slide-leave-active { transition: transform 0.35s cubic-bezier(0.2, 0.7, 0.2, 1); }
.cf-slide-enter-from, .cf-slide-leave-to { transform: translateX(100%); }

html { scroll-behavior: smooth; }

.cf-progress {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  height: 4px;
  z-index: 90;
  transform: scaleX(0);
  transform-origin: left;
  background: linear-gradient(90deg, rgb(var(--cf-or)), rgb(var(--b200)));
  box-shadow: 0 0 12px rgb(var(--cf-or) / 0.8);
  pointer-events: none;
  will-change: transform;
}

@keyframes cf-reveal-up    { from { opacity: 0; transform: translateY(44px) scale(0.97); } }
@keyframes cf-reveal-left  { from { opacity: 0; transform: translateX(-64px); } }
@keyframes cf-reveal-right { from { opacity: 0; transform: translateX(64px); } }
@keyframes cf-reveal-zoom  { from { opacity: 0; transform: scale(0.8) translateY(30px); } }
.cf-reveal:not(.cf-in) { opacity: 0; }
.cf-reveal.cf-in { animation: cf-reveal-up 0.85s cubic-bezier(0.2, 0.7, 0.2, 1) backwards; }
.cf-reveal-left.cf-in  { animation-name: cf-reveal-left; }
.cf-reveal-right.cf-in { animation-name: cf-reveal-right; }
.cf-reveal-zoom.cf-in  { animation-name: cf-reveal-zoom; animation-timing-function: cubic-bezier(0.34, 1.4, 0.64, 1); }

@keyframes cf-drawline { to { stroke-dashoffset: 0; } }
.cf-draw > * { stroke-dasharray: 1; stroke-dashoffset: 1; animation: cf-drawline 2.6s ease-out 0.3s forwards; }
.cf-draw > circle:not([pathLength]) { stroke-dasharray: none; stroke-dashoffset: 0; animation: none; }

@keyframes cf-drift {
  from { transform: translate(0, 0) scale(1); }
  to   { transform: translate(70px, -50px) scale(1.25); }
}
/* ⚡ filter: blur() remove kora hoyeche (onek heavy) — radial-gradient e already soft */
.cf-blob { background: radial-gradient(circle, rgb(var(--brand) / 0.4), transparent 70%); animation: cf-drift 9s ease-in-out infinite alternate; will-change: transform; }
.cf-blob-b { background: radial-gradient(circle, rgb(var(--b400) / 0.35), transparent 70%); animation-duration: 12s; animation-delay: -4s; }

@keyframes cf-ball-float {
  0%   { transform: translateY(0) rotate(0deg); }
  50%  { transform: translateY(18px) rotate(180deg); }
  100% { transform: translateY(0) rotate(360deg); }
}
.cf-ball { animation: cf-ball-float 6s ease-in-out infinite; opacity: 0.95; will-change: transform; }

@keyframes cf-shine { to { background-position: 200% center; } }
.cf-shimmer {
  background: linear-gradient(90deg, rgb(var(--b300)) 0%, rgb(var(--b50)) 25%, rgb(var(--b300)) 50%, rgb(var(--b50)) 75%, rgb(var(--b300)) 100%);
  background-size: 200% auto;
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
  color: transparent;
  animation: cf-shine 3.5s linear infinite;
}

@keyframes cf-ring {
  0%   { box-shadow: 0 0 0 0 rgb(var(--cf-or) / 0.6); }
  70%  { box-shadow: 0 0 0 16px rgb(var(--cf-or) / 0); }
  100% { box-shadow: 0 0 0 0 rgb(var(--cf-or) / 0); }
}
@keyframes cf-ring-dark {
  0%   { box-shadow: 0 0 0 0 rgb(11 22 52 / 0.5); }
  70%  { box-shadow: 0 0 0 16px rgb(11 22 52 / 0); }
  100% { box-shadow: 0 0 0 0 rgb(11 22 52 / 0); }
}
.cf-pulse { animation: cf-ring 2.2s ease-out infinite; }
.cf-pulse-dark { animation: cf-ring-dark 2.2s ease-out infinite; }

@keyframes cf-nudge { 0%, 100% { transform: translateX(0); } 50% { transform: translateX(5px); } }
@keyframes cf-bob   { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(4px); } }
.cf-nudge { animation: cf-nudge 1.2s ease-in-out infinite; }
.cf-bob { animation: cf-bob 1.2s ease-in-out infinite; }

@keyframes cf-sweep { from { background-position: -30% 0; } to { background-position: 130% 0; } }
.cf-bar {
  background-image: linear-gradient(90deg, transparent, rgb(255 255 255 / 0.6), transparent);
  background-size: 30% 100%;
  background-repeat: no-repeat;
  animation: cf-sweep 2.8s linear infinite;
}

@keyframes cf-pop { from { opacity: 0; transform: scale(0.92) translateY(8px); } }
.cf-pop { animation: cf-pop 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) backwards; }

@keyframes cf-loadpulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.45; } }
.cf-loading { animation: cf-loadpulse 1.2s ease-in-out infinite; }

@keyframes cf-float-y { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-9px); } }
.cf-float-y { animation: cf-float-y 3.4s ease-in-out infinite; }

@keyframes cf-kenburns { from { transform: scale(1); } to { transform: scale(1.12); } }
.cf-kenburns { animation: cf-kenburns 14s ease-in-out infinite alternate; will-change: transform; }

@keyframes cf-twinkle { 0%, 100% { transform: scale(1) rotate(0deg); } 50% { transform: scale(1.3) rotate(18deg); } }
.cf-twinkle { animation: cf-twinkle 2s ease-in-out infinite; }

@keyframes cf-wiggle { 0%, 88%, 100% { transform: rotate(0deg); } 91% { transform: rotate(-10deg); } 94% { transform: rotate(9deg); } 97% { transform: rotate(-5deg); } }
.cf-wiggle { animation: cf-wiggle 4s ease-in-out infinite; }

@keyframes cf-breathe { 0%, 100% { opacity: 0.55; } 50% { opacity: 1; } }
.cf-breathe { animation: cf-breathe 5s ease-in-out infinite; }
@keyframes cf-ring-spin { to { transform: scale(1.12); } }
.cf-ring-spin { transform-box: fill-box; transform-origin: center; animation: cf-ring-spin 4s ease-in-out infinite alternate; }

.cf-amen:hover .cf-icon,
.cf-why:hover .cf-icon {
  background: rgb(var(--cf-or));
  color: #fff;
  transform: rotate(-8deg) scale(1.12);
}

@keyframes cf-success-pop { 0% { transform: scale(0); } 60% { transform: scale(1.2); } 100% { transform: scale(1); } }
@keyframes cf-success-ring { 0% { box-shadow: 0 0 0 0 rgb(var(--cf-or) / 0.6); } 100% { box-shadow: 0 0 0 28px rgb(var(--cf-or) / 0); } }
.cf-success { animation: cf-success-pop 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) both, cf-success-ring 1.4s ease-out 0.5s 2; }
.cf-check { stroke-dasharray: 1; stroke-dashoffset: 1; animation: cf-drawline 0.5s ease-out 0.5s forwards; }

/* ============ GALLERY MARQUEE (right → left infinite scroll) ============ */
.cf-gallery-marquee {
  position: relative;
  overflow: hidden;
  width: 100%;
  padding: 0.5rem 0;
  mask-image: linear-gradient(90deg, transparent 0%, #000 8%, #000 92%, transparent 100%);
  -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 8%, #000 92%, transparent 100%);
}

.cf-gallery-fade {
  position: absolute;
  top: 0;
  bottom: 0;
  width: 4rem;
  z-index: 2;
  pointer-events: none;
}
.cf-gallery-fade-l { left: 0; background: linear-gradient(90deg, rgb(var(--cf-bg2)) 0%, transparent 100%); }
.cf-gallery-fade-r { right: 0; background: linear-gradient(270deg, rgb(var(--cf-bg2)) 0%, transparent 100%); }

.cf-gallery-track {
  display: flex;
  gap: 1rem;
  width: max-content;
  animation: cf-gallery-scroll 90s linear infinite;
  will-change: transform;
}

.cf-gallery-marquee:hover .cf-gallery-track {
  animation-play-state: paused;
}

.cf-gallery-item {
  flex-shrink: 0;
  width: 18rem;
  height: 12rem;
  border-radius: 14px;
  overflow: hidden;
  border: 4px solid rgb(var(--cf-card));
  background: rgb(var(--cf-card));
  box-shadow: 0 14px 30px -18px rgb(0 0 0 / 0.45);
  transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.35s ease;
}

.cf-gallery-item:hover {
  transform: translateY(-6px) scale(1.03);
  box-shadow: 0 24px 44px -20px rgb(0 0 0 / 0.55);
}

.cf-gallery-img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  transition: transform 0.5s ease;
}

.cf-gallery-item:hover .cf-gallery-img {
  transform: scale(1.06);
}

@keyframes cf-gallery-scroll {
  from { transform: translateX(0); }
  to   { transform: translateX(-50%); }
}

/* 1 image hole static — animation off, center align */
.cf-gallery-static .cf-gallery-track {
  animation: none;
  justify-content: center;
  width: 100%;
}
.cf-gallery-static {
  mask-image: none;
  -webkit-mask-image: none;
}
.cf-gallery-static .cf-gallery-fade { display: none; }

@media (min-width: 640px) {
  .cf-gallery-track { gap: 1.25rem; }
  .cf-gallery-item { width: 22rem; height: 14rem; }
}

@media (min-width: 1024px) {
  .cf-gallery-track { gap: 1.5rem; }
  .cf-gallery-item { width: 26rem; height: 16rem; }
}

@media (prefers-reduced-motion: reduce) {
  .cf-gallery-track { animation: none; }
  .cf-gallery-marquee { mask-image: none; -webkit-mask-image: none; overflow-x: auto; }
  .cf-gallery-fade { display: none; }
}
/* ============ /GALLERY MARQUEE ============ */

/* ⚡ Mobile e shobcheye bhari animation gulo bondho — scroll smooth hoy */
@media (max-width: 767px) {
  .cf-blob { display: none; }
  .cf-kenburns { animation: none; }
  .cf-bar { animation: none; }
  .cf-float-y { animation: none; }
  .cf-pulse, .cf-pulse-dark { animation: none; }
}

/* ============ 📱 RESPONSIVE (320 / 375 / 425 / 768 / 1024 / 1440) ============ */

/* Mobile: slot tile compact (2 column er jonno) */
@media (max-width: 639px) {
  .cf-tile { border-radius: 14px; }
  .cf-notch { width: 16px; height: 16px; top: -8px; }
  .cf-notch-l { left: -8px; }
  .cf-notch-r { right: -8px; }
  .cf-track-dot { width: 8px; height: 8px; box-shadow: 0 0 0 3px rgb(var(--cf-or) / 0.18); }
  .cf-track-line { margin: 0 4px; }
  .cf-who { padding: 0.3rem 0.5rem; }

  /* iOS e input focus korle zoom na hoy (16px) */
  .cf-root input,
  .cf-root select { font-size: 16px; }

  /* Drawer chip gulo ektu chhoto */
  .cf-cat, .cf-sel, .cf-add { font-size: 0.75rem; padding-top: 0.4rem; padding-bottom: 0.4rem; }
  .cf-panel { border-top-width: 5px; }
}

/* Mobile S (320px) — ekdom chhoto screen */
@media (max-width: 374px) {
  .cf-tile { border-radius: 12px; }
  .cf-btn { letter-spacing: 0; }
  .cf-gallery-item { width: 13rem; height: 9.5rem; }
  .cf-gallery-fade { width: 2rem; }
  .cf-note { border-left-width: 3px; }
}

/* Mobile M / L (375px - 479px) — gallery card ektu chhoto */
@media (min-width: 375px) and (max-width: 479px) {
  .cf-gallery-item { width: 15rem; height: 10.5rem; }
}

/* Drawer: mobile browser address bar e height thik rakhe */
@supports (height: 100dvh) {
  .cf-drawer { height: 100dvh; }
}

/* Large screen (1440px+) e content ektu beshi breathing room */
@media (min-width: 1440px) {
  .cf-gallery-item { width: 28rem; height: 17rem; }
}
/* ============ /RESPONSIVE ============ */

@media (prefers-reduced-motion: reduce) {
  .cf-rise { animation: none; }
  html { scroll-behavior: auto; }
  .cf-page { transition: none; }
  .cf-btn { transition: none; }
  .cf-cat, .cf-add, .cf-sel-x { transition: none; }
  .cf-fade-enter-active, .cf-fade-leave-active,
  .cf-slide-enter-active, .cf-slide-leave-active { transition: none; }

  .cf-reveal:not(.cf-in) { opacity: 1; }
  .cf-reveal.cf-in,
  .cf-blob, .cf-ball, .cf-shimmer, .cf-pulse, .cf-pulse-dark,
  .cf-nudge, .cf-bob, .cf-bar, .cf-pop, .cf-loading, .cf-float-y,
  .cf-kenburns, .cf-twinkle, .cf-wiggle, .cf-breathe, .cf-ring-spin,
  .cf-success { animation: none; }
  .cf-draw > *, .cf-check { animation: none; stroke-dashoffset: 0; }
  .cf-shimmer { -webkit-text-fill-color: currentColor; background: none; color: rgb(var(--cf-or)); }
}
</style>