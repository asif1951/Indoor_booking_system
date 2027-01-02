<script setup>
import { notify } from '@/toast'
import { computed, reactive, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import { shrinkImage } from '@/utils/shrinkImage'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import GatewaySettings from '@/Components/GatewaySettings.vue'

const props = defineProps({
  gateways: { type: Object, default: () => ({ config: {}, problems: [] }) },
  settings: { type: Array, default: () => [] },
  siteName: { type: String, default: '' },
  logoOnly: { type: Object, default: () => ({}) },
})

/* ---------- Helpers ---------- */
const RESERVED = [
  'site_name', 'hide_name', 'contact_phone', 'contact_phones', 'contact_email', 'address', 'map_embed',
  'working_hours', 'hours_mode', 'payment_methods', 'social_links', 'logo', 'browser_icon', 'hero_image',
  'mission', 'vision', 'about_image', 'featured_venue_image', 'default_players',
  'advance_mode', 'advance_value',
  'hero_badge', 'hero_title', 'hero_highlight', 'hero_lines', 'hero_text', 'theme_color',
]

// Website er rong (App\\Support\\Theme er sathe mil)
const THEMES = { blue: '#0b6bf0', indigo: '#4f46e5', purple: '#7e22ce', pink: '#be185d', red: '#b91c1c', orange: '#c2410c', green: '#15803d', teal: '#0f766e' } // App\Support\Theme er moto

const saved = Object.fromEntries(props.settings.map((s) => [s.key, s.value ?? '']))

// save er age-i dekhano: backend er motoi ujjolota fixed, shudhu rong bodlay
const themeHex = computed(() => THEMES[form.theme_color] || form.theme_color)
const ownColor = computed(() => !THEMES[form.theme_color])
const shade = (l, c = 1) => `oklch(from ${themeHex.value} ${l} calc(min(c, 0.25) * ${c}) h)`

const parseJson = (v, fallback) => {
  try {
    const p = JSON.parse(v)
    return p ?? fallback
  } catch (e) {
    return fallback
  }
}
const parseArray = (v) => {
  const p = parseJson(v, [])
  return Array.isArray(p) ? p : []
}

const uid = () => Math.random().toString(36).slice(2, 9)

/* ---------- Toast ---------- */
const toast = ref({ show: false, message: '', type: 'success' })
let toastTimeout = null

const showToast = (message, type = 'success') => (type === 'error' ? notify.error(message) : notify.success(message))

/* ---------- Time helpers ---------- */
const pad = (n) => String(n).padStart(2, '0')

const fmt = (t) => {
  if (!t) return ''
  const [h, m] = t.split(':').map(Number)
  const hh = h % 12 === 0 ? 12 : h % 12
  let s = `${hh}:${pad(m)} ${h >= 12 ? 'PM' : 'AM'}`
  if (h === 0 && m === 0) s += ' (Midnight)'
  if (h === 12 && m === 0) s += ' (Noon)'
  return s
}

const timeOptions = Array.from({ length: 48 }, (_, i) => {
  const v = `${pad(Math.floor(i / 2))}:${i % 2 ? '30' : '00'}`
  return { value: v, label: fmt(v) }
})
const optionsFor = (v) =>
  timeOptions.some((o) => o.value === v) ? timeOptions : [...timeOptions, { value: v, label: fmt(v) }]

const closesNextDay = (open, close) => close !== '00:00' && close <= open
const rangeText = (o, c, all) => (all ? 'Open 24 hours' : `${fmt(o)} – ${fmt(c)}`)

/* ---------- Working hours ---------- */
const DAYS = [
  { day: 'sat', label: 'Saturday', short: 'Sat' },
  { day: 'sun', label: 'Sunday', short: 'Sun' },
  { day: 'mon', label: 'Monday', short: 'Mon' },
  { day: 'tue', label: 'Tuesday', short: 'Tue' },
  { day: 'wed', label: 'Wednesday', short: 'Wed' },
  { day: 'thu', label: 'Thursday', short: 'Thu' },
  { day: 'fri', label: 'Friday', short: 'Fri' },
]

const HOUR_PRESETS = [
  { label: '9 AM – 12 AM', open: '09:00', close: '00:00', allDay: false },
  { label: '10 AM – 10 PM', open: '10:00', close: '22:00', allDay: false },
  { label: '8 AM – 11 PM', open: '08:00', close: '23:00', allDay: false },
  { label: '24 Hours', open: '00:00', close: '00:00', allDay: true },
]

/* ---------- Players presets ---------- */
const PLAYER_PRESETS = ['5 v 5', '6 v 6', '7 v 7', '8 v 8', '11 v 11']

const savedHours = parseArray(saved.working_hours)
const firstOpen = savedHours.find((h) => !h.closed)

const initialSame = {
  open: firstOpen?.open || '09:00',
  close: firstOpen?.close || '00:00',
  allDay: !!firstOpen?.all_day,
}

const initialDays = DAYS.map((d) => {
  const s = savedHours.find((h) => h.day === d.day)
  return {
    day: d.day,
    label: d.label,
    open: s?.open ?? initialSame.open,
    close: s?.close ?? initialSame.close,
    closed: s?.closed ?? false,
    allDay: !!s?.all_day,
  }
})

const detectMode = () => {
  if (['same', 'custom'].includes(saved.hours_mode)) return saved.hours_mode
  if (!savedHours.length) return 'same'
  const open = savedHours.filter((h) => !h.closed)
  const same = open.every(
    (h) => h.open === open[0].open && h.close === open[0].close && !!h.all_day === !!open[0].all_day,
  )
  return same ? 'same' : 'custom'
}

/* ---------- Phones ---------- */
const initialPhones = (() => {
  const list = parseArray(saved.contact_phones).map((p) => ({
    id: p.id || uid(),
    label: p.label || '',
    number: p.number || '',
  }))
  if (list.length) return list
  return [
    { id: uid(), label: 'Primary', number: saved.contact_phone || '' },
    { id: uid(), label: 'Secondary', number: '' },
  ]
})()

/* ---------- Social links ---------- */
const PLATFORMS = {
  facebook: { name: 'Facebook', color: '#1877F2', abbr: 'f', placeholder: 'https://facebook.com/yourpage' },
  instagram: { name: 'Instagram', color: '#E4405F', abbr: 'ig', placeholder: 'https://instagram.com/yourhandle' },
  youtube: { name: 'YouTube', color: '#FF0000', abbr: '▶', placeholder: 'https://youtube.com/@yourchannel' },
  tiktok: { name: 'TikTok', color: '#111827', abbr: 'tt', placeholder: 'https://tiktok.com/@yourhandle' },
  whatsapp: { name: 'WhatsApp', color: '#25D366', abbr: 'wa', placeholder: 'https://wa.me/8801XXXXXXXXX' },
  x: { name: 'X (Twitter)', color: '#0f172a', abbr: 'X', placeholder: 'https://x.com/yourhandle' },
  linkedin: { name: 'LinkedIn', color: '#0A66C2', abbr: 'in', placeholder: 'https://linkedin.com/company/yourpage' },
  custom: { name: 'Other link', color: '#2563eb', abbr: '↗', placeholder: 'https://...' },
}

const initialSocials = parseArray(saved.social_links).map((s) => ({
  id: s.id || uid(),
  platform: PLATFORMS[s.platform] ? s.platform : 'custom',
  label: s.label || '',
  url: s.url || '',
}))

const normalizeUrl = (u) => {
  const s = (u || '').trim()
  if (!s) return ''
  return /^https?:\/\//i.test(s) ? s : 'https://' + s.replace(/^\/+/, '')
}
const isValidUrl = (u) => {
  try {
    const x = new URL(normalizeUrl(u))
    return ['http:', 'https:'].includes(x.protocol) && x.hostname.includes('.')
  } catch (e) {
    return false
  }
}

/* ---------- Payment methods ---------- */
const PRESETS = {
  bkash: { name: 'bKash', color: '#E2136E' },
  nagad: { name: 'Nagad', color: '#F6921E' },
  rocket: { name: 'Rocket', color: '#8C3494' },
  custom: { name: '', color: '#2563eb' },
}

const initialMethods = parseArray(saved.payment_methods).map((m) => ({
  id: m.id || uid(),
  provider: m.provider || 'custom',
  name: m.name || '',
  type: m.type || 'Personal',
  number: m.number || '',
  instructions: m.instructions || '',
  color: m.color || '#2563eb',
  enabled: m.enabled !== false,
  logo: m.logo || '',
  remove_logo: false,
}))

/* ---------- Logo r pashe nam kothay dekhabe ---------- */
const NAME_PLACES = [
  { id: 'navbar', label: 'Top menu' },
  { id: 'footer', label: 'Footer' },
  { id: 'reports', label: 'Reports and vouchers' },
]

/* ---------- Form ---------- */
const form = useForm({
  site_name: props.siteName,
  show_name: NAME_PLACES.map((p) => p.id).filter((id) => !props.logoOnly[id]),
  default_players: saved.default_players || '5 v 5',
  advance_mode: saved.advance_mode === 'fixed' ? 'fixed' : 'percent',
  advance_value: saved.advance_value !== undefined && saved.advance_value !== '' ? saved.advance_value : 100,
  contact_email: saved.contact_email || '',
  hero_badge: saved.hero_badge || '',
  // ager 2 line er title thakle setai ek line hoye ashe
  hero_lines: saved.hero_lines || (saved.hero_title || saved.hero_highlight ? `${saved.hero_title || 'Book Your'} ${saved.hero_highlight || 'Game Time'}` : ''),
  hero_text: saved.hero_text || '',
  theme_color: saved.theme_color || 'blue',
  contact_phones: initialPhones,
  social_links: initialSocials,
  address: saved.address || '',
  mission: saved.mission || '',
  vision: saved.vision || '',
  map_embed: saved.map_embed || '',
  logo: null,
  browser_icon: null,
  hero_image: null,
  about_image: null,
  featured_venue_image: null,
  remove_logo: false,
  remove_browser_icon: false,
  remove_hero_image: false,
  remove_about_image: false,
  remove_featured_venue_image: false,
  hours_mode: detectMode(),
  hours_same: initialSame,
  closed_days: savedHours.filter((h) => h.closed).map((h) => h.day),
  working_hours: initialDays,
  payment_methods: initialMethods,
  extra: props.settings
    .filter((s) => !RESERVED.includes(s.key))
    .map((s) => ({ key: s.key, value: s.value ?? '' })),
})

/* ---------- Hours actions ---------- */
function applyPreset(p) {
  Object.assign(form.hours_same, { open: p.open, close: p.close, allDay: p.allDay })
}
const isPresetActive = (p) =>
  form.hours_same.open === p.open &&
  form.hours_same.close === p.close &&
  form.hours_same.allDay === p.allDay

function toggleClosedDay(day) {
  const i = form.closed_days.indexOf(day)
  if (i === -1) form.closed_days.push(day)
  else form.closed_days.splice(i, 1)
}

function copyFirstDay() {
  const first = form.working_hours[0]
  form.working_hours.forEach((h) => {
    h.open = first.open
    h.close = first.close
    h.closed = first.closed
    h.allDay = first.allDay
  })
}

const expandHours = (data) =>
  DAYS.map((d, i) => {
    if (data.hours_mode === 'same') {
      const s = data.hours_same
      return {
        day: d.day,
        label: d.label,
        open: s.allDay ? '00:00' : s.open,
        close: s.allDay ? '00:00' : s.close,
        closed: data.closed_days.includes(d.day),
        all_day: !!s.allDay,
      }
    }
    const h = data.working_hours[i]
    return {
      day: h.day,
      label: h.label,
      open: h.allDay ? '00:00' : h.open,
      close: h.allDay ? '00:00' : h.close,
      closed: !!h.closed,
      all_day: !!h.allDay,
    }
  })

const hoursPreview = computed(() => {
  if (form.hours_mode === 'same') {
    const s = form.hours_same
    const text = rangeText(s.open, s.close, s.allDay)
    const closed = DAYS.filter((d) => form.closed_days.includes(d.day))
    const open = DAYS.filter((d) => !form.closed_days.includes(d.day))
    if (!closed.length) return [{ label: 'Every day', text }]
    if (!open.length) return [{ label: 'All days', text: 'Closed', closed: true }]
    return [
      { label: open.map((d) => d.short).join(', '), text },
      { label: closed.map((d) => d.short).join(', '), text: 'Closed', closed: true },
    ]
  }
  return form.working_hours.map((h) => ({
    label: h.label,
    text: h.closed ? 'Closed' : rangeText(h.open, h.close, h.allDay),
    closed: h.closed,
  }))
})

/* ---------- Phone actions ---------- */
const MAX_PHONES = 5
const addPhone = () => {
  if (form.contact_phones.length < MAX_PHONES) form.contact_phones.push({ id: uid(), label: '', number: '' })
}
const removePhone = (idx) => form.contact_phones.splice(idx, 1)

/* ---------- Social actions ---------- */
const hasPlatform = (key) => form.social_links.some((s) => s.platform === key)
const addSocial = (key) => form.social_links.push({ id: uid(), platform: key, label: '', url: '' })
const removeSocial = (idx) => form.social_links.splice(idx, 1)

/* ---------- Map ---------- */
// embed code, Google Maps link, "lat,lng" ba jaygar naam: shob theke embed URL banay
const embedFor = (q) => 'https://maps.google.com/maps?q=' + encodeURIComponent(q).replace(/'/g, '%27') + '&z=17&output=embed'
const mapSrc = computed(() => {
  const v = (form.map_embed || '').trim()
  if (!v) return ''
  const m = v.match(/src=["']([^"']+)["']/i)
  const url = m ? m[1] : v
  const isGoogle = /^https:\/\/(www\.google\.com\/maps|maps\.google\.com)\//.test(url)
  if (isGoogle && /\/maps\/embed|output=embed/.test(url)) return url
  const at = url.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/) || url.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/) || url.match(/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/)
  if (at) return embedFor(at[1] + ',' + at[2])
  if (isGoogle) return url
  return /^(https?:|<)/i.test(v) ? '' : embedFor(v)
})
const locating = ref(false)
const locateError = ref('')
const useMyLocation = () => {
  locateError.value = ''
  if (!navigator.geolocation) return (locateError.value = 'This browser cannot read your location.')
  locating.value = true
  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      form.map_embed = coords.latitude.toFixed(6) + ',' + coords.longitude.toFixed(6)
      locating.value = false
    },
    (e) => {
      locating.value = false
      locateError.value = e.code === 1 ? 'Location permission is blocked. Allow it in the browser and try again.' : 'Could not get your location. Turn on GPS and try again.'
    },
    { enableHighAccuracy: true, timeout: 15000 },
  )
}
const mapInvalid = computed(() => !!(form.map_embed || '').trim() && !mapSrc.value)

/* ---------- Images ---------- */
const logoPreview = ref(saved.logo ? `/storage/${saved.logo}` : null)
const iconPreview = ref(saved.browser_icon ? `/storage/${saved.browser_icon}` : null)
const heroPreview = ref(saved.hero_image ? `/storage/${saved.hero_image}` : null)
const aboutPreview = ref(saved.about_image ? `/storage/${saved.about_image}` : null)
const venuePreview = ref(saved.featured_venue_image ? `/storage/${saved.featured_venue_image}` : null)

const FILE_FIELDS = {
  logo: 'logo',
  icon: 'browser_icon',
  hero: 'hero_image',
  about: 'about_image',
  venue: 'featured_venue_image',
}
const PREVIEWS = {
  logo: logoPreview,
  icon: iconPreview,
  hero: heroPreview,
  about: aboutPreview,
  venue: venuePreview,
}

// browser e chhoto korar kaj; Save chaple shesh howa porjonto opekkha kore
const MAX_SIDE = { logo: 480, icon: 512, hero: 1600, about: 1100, venue: 1100 }
const shrinking = new Set()
const preparing = ref(false)
function track(job) {
  shrinking.add(job)
  job.finally(() => shrinking.delete(job))
}

function pickFile(kind, file) {
  if (!file || !file.type.startsWith('image/')) return
  const field = FILE_FIELDS[kind]
  if (!field) return
  form[field] = file
  form['remove_' + field] = false
  PREVIEWS[kind].value = URL.createObjectURL(file)
  track(shrinkImage(file, MAX_SIDE[kind], kind === 'logo' || kind === 'icon' ? 0.95 : 0.86).then((small) => {
    if (form[field] === file) form[field] = small
  }))
}
const onInput = (kind, e) => pickFile(kind, e.target.files?.[0])
const onDrop = (kind, e) => pickFile(kind, e.dataTransfer?.files?.[0])

function clearFile(kind) {
  const field = FILE_FIELDS[kind]
  if (!field) return
  form[field] = null
  form['remove_' + field] = true
  PREVIEWS[kind].value = null
}

/* ---------- Payment actions ---------- */
function addMethod(provider) {
  const p = PRESETS[provider]
  form.payment_methods.push({
    id: uid(),
    provider,
    name: p.name,
    type: 'Personal',
    number: '',
    instructions: '',
    color: p.color,
    enabled: true,
    logo: '',
    remove_logo: false,
  })
}

/* optional payment logo (PNG / SVG / JPG / WEBP, max 1 MB) */
const methodFiles = reactive({})
const methodPreviews = reactive({})
const LOGO_EXT = ['png', 'svg', 'jpg', 'jpeg', 'webp']
function pickMethodLogo(m, e) {
  const f = e.target.files && e.target.files[0]
  e.target.value = ''
  if (!f) return
  const ext = (f.name.split('.').pop() || '').toLowerCase()
  if (!LOGO_EXT.includes(ext)) { showToast('Logo must be PNG, SVG, JPG or WEBP.', 'error'); return }
  if (f.size > 1024 * 1024) { showToast('Logo must be under 1 MB.', 'error'); return }
  if (methodPreviews[m.id]) URL.revokeObjectURL(methodPreviews[m.id])
  methodFiles[m.id] = f
  methodPreviews[m.id] = URL.createObjectURL(f)
  m.remove_logo = false
  track(shrinkImage(f, 480, 0.92).then((small) => {
    if (methodFiles[m.id] === f) methodFiles[m.id] = small
  }))
}
function clearMethodLogo(m) {
  if (methodPreviews[m.id]) URL.revokeObjectURL(methodPreviews[m.id])
  delete methodFiles[m.id]
  delete methodPreviews[m.id]
  if (m.logo) m.remove_logo = true
}
const methodLogoSrc = (m) => methodPreviews[m.id] || (m.logo && !m.remove_logo ? `/storage/${m.logo}` : '')
const removeMethod = (idx) => form.payment_methods.splice(idx, 1)
const moveMethod = (idx, dir) => {
  const to = idx + dir
  if (to < 0 || to >= form.payment_methods.length) return
  const [m] = form.payment_methods.splice(idx, 1)
  form.payment_methods.splice(to, 0, m)
}

/* ---------- Custom rows ---------- */
const addRow = () => form.extra.push({ key: '', value: '' })
const removeRow = (idx) => form.extra.splice(idx, 1)

/* ---------- Submit ---------- */
form.transform((data) => {
  const phones = data.contact_phones
    .map((p) => ({ label: p.label.trim(), number: p.number.trim() }))
    .filter((p) => p.number)

  const socials = data.social_links
    .map((s) => ({ id: s.id, platform: s.platform, label: s.label.trim(), url: normalizeUrl(s.url) }))
    .filter((s) => s.url && isValidUrl(s.url))

  const { hours_same, closed_days, show_name, ...rest } = data

  const out = {
    ...rest,
    hide_name: NAME_PLACES.map((p) => p.id).filter((id) => !show_name.includes(id)).join(','),
    contact_phone: phones[0]?.number || '',
    contact_phones: JSON.stringify(phones),
    social_links: JSON.stringify(socials),
    remove_logo: data.remove_logo ? 1 : 0,
    remove_browser_icon: data.remove_browser_icon ? 1 : 0,
    remove_hero_image: data.remove_hero_image ? 1 : 0,
    remove_about_image: data.remove_about_image ? 1 : 0,
    remove_featured_venue_image: data.remove_featured_venue_image ? 1 : 0,
    map_embed: mapSrc.value,
    working_hours: JSON.stringify(expandHours(data)),
    payment_methods: JSON.stringify(data.payment_methods),
    payment_logos: { ...methodFiles },
    extra: JSON.stringify(data.extra.filter((r) => r.key.trim())),
  }
  if (!out.logo) delete out.logo
  if (!out.browser_icon) delete out.browser_icon
  if (!out.hero_image) delete out.hero_image
  if (!out.about_image) delete out.about_image
  if (!out.featured_venue_image) delete out.featured_venue_image
  return out
})

async function save() {
  if (preparing.value || form.processing) return
  if (shrinking.size) {
    preparing.value = true
    await Promise.all(shrinking)
    preparing.value = false
  }
  form.post(route('admin.settings.update'), {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      // rong pura site er CSS e thake, tai bodlale page ta ekbar notun kore khuli
      if (form.theme_color !== (saved.theme_color || 'blue')) {
        window.location.hash = 'color'
        return window.location.reload()
      }
      // tab er icon page reload chhara-i bodlai
      if (form.logo || form.remove_logo || form.browser_icon || form.remove_browser_icon) {
        document.querySelectorAll('link[rel="icon"]').forEach((l) => {
          l.href = `/brand/icon/${parseInt(l.getAttribute('sizes')) || 48}.png?v=${Date.now()}`
        })
      }
      form.logo = null
      form.browser_icon = null
      form.remove_browser_icon = false
      form.hero_image = null
      form.about_image = null
      form.featured_venue_image = null
      form.remove_logo = false
      form.remove_hero_image = false
      form.remove_about_image = false
      form.remove_featured_venue_image = false
      // notun upload howa logo path gulo server theke niye ashi
      try {
        const row = (usePage().props.settings || []).find((s) => s.key === 'payment_methods')
        const fresh = parseArray(row ? row.value : '[]')
        form.payment_methods.forEach((m) => {
          m.logo = (fresh.find((x) => x.id === m.id) || {}).logo || ''
          m.remove_logo = false
        })
      } catch (e) {}
      Object.keys(methodFiles).forEach((k) => { delete methodFiles[k] })
      Object.keys(methodPreviews).forEach((k) => { URL.revokeObjectURL(methodPreviews[k]); delete methodPreviews[k] })
      form.defaults()
      showToast('Settings saved successfully!')
    },
    onError: (errors) => {
      const msg = Object.values(errors)[0] || 'Failed to save settings.'
      showToast(msg, 'error')
    },
  })
}

/* ---------- Tabs ---------- */
// plan e "Own colors" thakle Color tab
const canTheme = (usePage().props.features || []).includes('theme')
const tab = ref(canTheme && window.location.hash === '#color' ? 'color' : 'general')
const tabs = [
  { id: 'general', label: 'General', icon: 'M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25' },
  ...(canTheme ? [{ id: 'color', label: 'Color', icon: 'M12 3s6.75 6.6 6.75 11.25a6.75 6.75 0 01-13.5 0C5.25 9.6 12 3 12 3z M8.5 14.5a3.5 3.5 0 003.5 3.5' }] : []),
  { id: 'location', label: 'Location & Hours', icon: 'M15 10.5a3 3 0 11-6 0 3 3 0 016 0z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z' },
  { id: 'payments', label: 'Payments', icon: 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z' },
  { id: 'advanced', label: 'Advanced', icon: 'M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75' },
]

const activeMethods = computed(() => form.payment_methods.filter((m) => m.enabled).length)

/* ---------- Classes ---------- */
const inputClass =
  'block w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm ' +
  'placeholder:text-slate-400 transition focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/10 ' +
  'dark:border-slate-700 dark:bg-slate-900/60 dark:text-white dark:placeholder-slate-500 ' +
  'dark:focus:border-brand-400 dark:focus:ring-brand-400/10'
const labelClass =
  'mb-1.5 block text-[11px] font-semibold uppercase tracking-widest text-slate-500 dark:text-slate-400'
const cardClass =
  'rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200/70 sm:p-7 dark:bg-slate-900/60 dark:ring-slate-800'
const errClass = 'mt-1.5 text-xs font-medium text-red-600 dark:text-red-400'
const chipBtn =
  'inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold shadow-sm transition'
</script>

<template>
  <AuthenticatedLayout>
    <!-- Toast -->
    <Transition
      enter-active-class="transition ease-out duration-300"
      enter-from-class="transform opacity-0 -translate-y-2"
      enter-to-class="transform opacity-100 translate-y-0"
      leave-active-class="transition ease-in duration-200"
      leave-from-class="transform opacity-100 translate-y-0"
      leave-to-class="transform opacity-0 -translate-y-2"
    >
      <div
        v-if="toast.show"
        class="fixed inset-x-3 top-4 z-[60] flex items-center gap-3 rounded-2xl border px-4 py-3 text-sm font-medium shadow-xl backdrop-blur sm:inset-x-auto sm:right-5 sm:top-5 sm:max-w-sm"
        :class="toast.type === 'success'
          ? 'border-emerald-200/70 bg-emerald-50/95 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-950/80 dark:text-emerald-300'
          : 'border-red-200/70 bg-red-50/95 text-red-800 dark:border-red-500/30 dark:bg-red-950/80 dark:text-red-300'"
        role="alert"
      >
        <div
          class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-white shadow-sm"
          :class="toast.type === 'success' ? 'bg-emerald-600' : 'bg-red-600'"
        >
          <svg v-if="toast.type === 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
          </svg>
          <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01" />
          </svg>
        </div>
        <span class="min-w-0 break-words">{{ toast.message }}</span>
      </div>
    </Transition>

    <form @submit.prevent="save" class="w-full min-w-0">
      <!-- Page header -->
      <div class="mb-5 flex flex-col gap-1.5 sm:mb-6">
        <div class="inline-flex w-fit items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
          <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span>
          Website settings
        </div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">Customize your website</h1>
        <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">
          Branding, color, contact, location, working hours and payment methods — all in one place.
        </p>
      </div>

      <!-- Tabs -->
      <div class="mb-8 overflow-x-auto pb-1">
        <div class="inline-flex min-w-full gap-1 rounded-2xl bg-slate-100/80 p-1.5 backdrop-blur sm:min-w-0 dark:bg-slate-900/60">
          <button
            v-for="t in tabs"
            :key="t.id"
            type="button"
            @click="tab = t.id"
            class="group flex flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-xl px-4 py-2.5 text-sm font-semibold transition sm:flex-none"
            :class="
              tab === t.id
                ? 'bg-white text-brand-700 shadow-sm ring-1 ring-slate-200/70 dark:bg-slate-800 dark:text-brand-300 dark:ring-slate-700'
                : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
            "
          >
            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
              <path v-for="d in t.icon.split(' M').map((p, i) => (i ? 'M' + p : p))" :key="d" stroke-linecap="round" stroke-linejoin="round" :d="d" />
            </svg>
            {{ t.label }}
            <span
              v-if="t.id === 'payments' && form.payment_methods.length"
              class="rounded-full bg-brand-600 px-1.5 text-[10px] font-bold leading-5 text-white shadow-sm"
            >
              {{ form.payment_methods.length }}
            </span>
          </button>
        </div>
      </div>

      <!-- ================= GENERAL ================= -->
      <div v-show="tab === 'general'" class="space-y-6">
        <!-- Branding -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-white shadow-md shadow-brand-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
              </svg>
            </div>
            <div>
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Branding</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Logo, browser icon and hero section background image.</p>
            </div>
          </div>

          <div class="grid gap-6 lg:grid-cols-3">
            <!-- Logo -->
            <div>
              <label :class="labelClass">Logo</label>
              <div
                class="group relative flex h-44 items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-gradient-to-br from-slate-50 to-slate-100/60 transition hover:border-brand-400 hover:from-brand-50/50 dark:border-slate-700 dark:from-slate-900/40 dark:to-slate-900/20 dark:hover:border-brand-500/50"
                @dragover.prevent
                @drop.prevent="onDrop('logo', $event)"
              >
                <img v-if="logoPreview" :src="logoPreview" alt="Logo preview" class="max-h-32 max-w-[80%] object-contain drop-shadow" />
                <div v-else class="px-4 text-center text-sm text-slate-500 dark:text-slate-400">
                  <svg class="mx-auto mb-2 h-8 w-8 text-slate-400 transition group-hover:text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
                  </svg>
                  Drag &amp; drop or click
                </div>
                <input type="file" accept="image/*" class="absolute inset-0 cursor-pointer opacity-0" @change="onInput('logo', $event)" />
              </div>
              <div class="mt-2.5 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                <span>PNG/JPG/WebP · up to 10 MB (auto-compressed)</span>
                <button v-if="logoPreview" type="button" @click="clearFile('logo')" class="font-semibold text-red-600 hover:underline dark:text-red-400">
                  Remove
                </button>
              </div>
              <p v-if="form.errors.logo" :class="errClass">{{ form.errors.logo }}</p>
            </div>

            <!-- Hero -->
            <div class="lg:col-span-2">
              <label :class="labelClass">Hero background image</label>
              <div
                class="group relative flex h-44 items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-gradient-to-br from-slate-50 to-slate-100/60 transition hover:border-brand-400 hover:from-brand-50/50 dark:border-slate-700 dark:from-slate-900/40 dark:to-slate-900/20 dark:hover:border-brand-500/50"
                @dragover.prevent
                @drop.prevent="onDrop('hero', $event)"
              >
                <template v-if="heroPreview">
                  <img :src="heroPreview" alt="Hero preview" class="absolute inset-0 h-full w-full object-cover" />
                  <div class="absolute inset-0 bg-gradient-to-t from-slate-900/80 via-slate-900/40 to-transparent"></div>
                  <div class="relative z-10 px-4 text-center text-white">
                    <p class="text-xl font-bold drop-shadow-lg">{{ form.site_name }}</p>
                    <p class="mt-0.5 text-[11px] uppercase tracking-widest opacity-80">Hero preview</p>
                  </div>
                </template>
                <div v-else class="px-4 text-center text-sm text-slate-500 dark:text-slate-400">
                  <svg class="mx-auto mb-2 h-8 w-8 text-slate-400 transition group-hover:text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
                  </svg>
                  Drag &amp; drop or click
                </div>
                <input type="file" accept="image/*" class="absolute inset-0 z-20 cursor-pointer opacity-0" @change="onInput('hero', $event)" />
              </div>
              <div class="mt-2.5 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                <span>Recommended 1920×800 · up to 10 MB (auto-compressed)</span>
                <button v-if="heroPreview" type="button" @click="clearFile('hero')" class="font-semibold text-red-600 hover:underline dark:text-red-400">
                  Remove
                </button>
              </div>
              <p v-if="form.errors.hero_image" :class="errClass">{{ form.errors.hero_image }}</p>
            </div>
          </div>

          <!-- Browser icon -->
          <div class="mt-6 border-t border-slate-100 pt-5 dark:border-slate-700/60">
            <p :class="labelClass">Browser icon <span class="font-normal text-slate-500 dark:text-slate-400">(optional)</span></p>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
              <div
                class="group relative flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 transition focus-within:border-brand-500 hover:border-brand-400 dark:border-slate-700 dark:bg-slate-900/40 dark:hover:border-brand-500/50"
                @dragover.prevent
                @drop.prevent="onDrop('icon', $event)"
              >
                <img v-if="iconPreview" :src="iconPreview" alt="Browser icon preview" class="h-16 w-16 object-contain" />
                <span v-else class="px-2 text-center text-xs text-slate-500 dark:text-slate-400">Click to upload</span>
                <input type="file" accept="image/png,image/jpeg,image/webp" aria-label="Upload browser icon" class="absolute inset-0 cursor-pointer opacity-0" @change="onInput('icon', $event)" />
              </div>
              <div class="min-w-0 flex-1 text-xs text-slate-500 dark:text-slate-400">
                <p>The small square picture beside the title in the browser tab. Use only the symbol of your logo, without the name: it is too small to read there. If empty, it is made from the logo.</p>
                <!-- tab e kemon dekhabe -->
                <div class="mt-3 flex flex-wrap gap-2">
                  <span v-for="dark in [false, true]" :key="dark" class="flex h-9 w-52 items-center gap-2 rounded-t-lg border px-3 text-xs" :class="dark ? 'border-slate-600 bg-[#202124] text-slate-100' : 'border-slate-200 bg-white text-slate-800'">
                    <img v-if="iconPreview || logoPreview" :src="iconPreview || logoPreview" alt="" class="h-4 w-4 shrink-0 object-contain" />
                    <span class="truncate">{{ form.site_name }}</span>
                  </span>
                </div>
                <div class="mt-2.5 flex items-center gap-4">
                  <span>Square PNG, JPG or WebP, 512×512 is best</span>
                  <button v-if="iconPreview" type="button" @click="clearFile('icon')" class="font-semibold text-red-600 hover:underline dark:text-red-400">Remove</button>
                </div>
              </div>
            </div>
            <p v-if="form.errors.browser_icon" :class="errClass">{{ form.errors.browser_icon }}</p>
          </div>
        </div>

        <!-- Basic info + phones -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-white shadow-md shadow-emerald-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
              </svg>
            </div>
            <div>
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Basic information</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">This information will appear on the public website.</p>
            </div>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label :class="labelClass" for="site_name">Site name <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span></label>
              <input id="site_name" v-model="form.site_name" type="text" required maxlength="120" :class="inputClass" />
              <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Used in page titles, Google and SMS.</p>
              <p v-if="form.errors.site_name" :class="errClass">{{ form.errors.site_name }}</p>
            </div>
            <div>
              <label :class="labelClass" for="contact_email">Email</label>
              <input id="contact_email" v-model="form.contact_email" type="email" placeholder="contact@example.com" :class="inputClass" />
              <p v-if="form.errors.contact_email" :class="errClass">{{ form.errors.contact_email }}</p>
            </div>
          </div>

          <!-- Logo r pashe nam -->
          <fieldset v-if="logoPreview" class="mt-4">
            <legend :class="labelClass">Show the name beside the logo in</legend>
            <div class="flex flex-wrap gap-x-6 gap-y-1">
              <label v-for="p in NAME_PLACES" :key="p.id" class="inline-flex min-h-10 cursor-pointer items-center gap-2.5 text-sm text-slate-700 dark:text-slate-200">
                <input v-model="form.show_name" type="checkbox" :value="p.id" class="h-[18px] w-[18px] rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-800 dark:checked:bg-brand-600 dark:focus:ring-offset-slate-900" />
                {{ p.label }}
              </label>
            </div>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Is the full name already in your logo? Untick a place to show only the logo there.</p>
            <p v-if="form.errors.hide_name" :class="errClass">{{ form.errors.hide_name }}</p>
          </fieldset>

          <!-- Players per team -->
          <div class="mt-4">
            <label :class="labelClass" for="default_players">Players per team</label>
            <input
              id="default_players"
              v-model="form.default_players"
              type="text"
              list="players-presets"
              placeholder="e.g. 5 v 5"
              :class="inputClass + ' sm:max-w-xs'"
            />
            <datalist id="players-presets">
              <option v-for="p in PLAYER_PRESETS" :key="p" :value="p" />
            </datalist>
            <div class="mt-2.5 flex flex-wrap gap-2">
              <button
                v-for="p in PLAYER_PRESETS"
                :key="p"
                type="button"
                @click="form.default_players = p"
                :class="[
                  chipBtn,
                  form.default_players === p
                    ? 'border-brand-600 bg-brand-600 text-white shadow-brand-500/30'
                    : 'border-slate-200 bg-white text-slate-700 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-brand-500/40',
                ]"
              >
                {{ p }}
              </button>
            </div>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Default for all grounds. You can also set it for each ground.</p>
            <p v-if="form.errors.default_players" :class="errClass">{{ form.errors.default_players }}</p>
          </div>

          <!-- Homepage er lekha + rong -->
          <div class="mt-6">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Homepage text</h3>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
              <div>
                <label :class="labelClass" for="hero_badge">Small label</label>
                <input id="hero_badge" v-model="form.hero_badge" type="text" placeholder="Indoor Football Facility" maxlength="60" :class="inputClass" />
                <p v-if="form.errors.hero_badge" :class="errClass">{{ form.errors.hero_badge }}</p>
              </div>
              <div class="sm:col-span-2">
                <label :class="labelClass" for="hero_lines">Big title</label>
                <textarea id="hero_lines" v-model="form.hero_lines" rows="3" maxlength="460" :placeholder="'মাঠ বুকিং হোক সহজে\nখেলুন মন খুলে!\n{name} আপনার সাথে আছে'" :class="inputClass"></textarea>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">One sentence per line, up to 5. They are typed one after another. Write <b v-text="'{name}'"></b> where your site name should appear.</p>
                <p v-if="form.errors.hero_lines" :class="errClass">{{ form.errors.hero_lines }}</p>
              </div>
              <div class="sm:col-span-3">
                <label :class="labelClass" for="hero_text">Text under the title</label>
                <textarea id="hero_text" v-model="form.hero_text" rows="2" maxlength="250" placeholder="Play with your friends, family or team." :class="inputClass"></textarea>
                <p v-if="form.errors.hero_text" :class="errClass">{{ form.errors.hero_text }}</p>
              </div>
            </div>
          </div>

          <!-- Phones -->
          <div class="mt-6">
            <div class="mb-2 flex items-center justify-between">
              <label :class="labelClass + ' !mb-0'">Phone numbers</label>
              <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ form.contact_phones.length }}/{{ MAX_PHONES }}</span>
            </div>

            <datalist id="phone-labels">
              <option value="Primary" />
              <option value="Secondary" />
              <option value="WhatsApp" />
              <option value="Booking" />
              <option value="Support" />
            </datalist>

            <div class="space-y-3">
              <div v-for="(p, idx) in form.contact_phones" :key="p.id" class="grid grid-cols-12 gap-2 sm:gap-3">
                <div class="col-span-12 sm:col-span-4">
                  <input v-model="p.label" list="phone-labels" type="text" placeholder="Label (e.g. Primary)" :class="inputClass" />
                </div>
                <div class="col-span-10 sm:col-span-7">
                  <input v-model="p.number" type="text" inputmode="tel" placeholder="01XXXXXXXXX" :class="inputClass" />
                </div>
                <div class="col-span-2 flex items-center justify-end sm:col-span-1">
                  <button
                    v-if="form.contact_phones.length > 1"
                    type="button"
                    @click="removePhone(idx)"
                    class="flex h-[42px] w-full items-center justify-center rounded-xl text-xl leading-none text-red-500 transition hover:bg-red-50 dark:hover:bg-red-500/10"
                    aria-label="Remove number"
                  >
                    &times;
                  </button>
                </div>
              </div>
            </div>
            <p v-if="form.errors.contact_phones" :class="errClass">{{ form.errors.contact_phones }}</p>

            <button
              type="button"
              @click="addPhone"
              :disabled="form.contact_phones.length >= MAX_PHONES"
              class="mt-3 inline-flex items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-transparent px-4 py-2 text-sm font-medium text-slate-700 transition hover:border-brand-400 hover:bg-brand-50/40 hover:text-brand-700 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-600 dark:text-slate-200 dark:hover:border-brand-500/50 dark:hover:bg-brand-500/5"
            >
              <span class="text-base leading-none">+</span> Add another number
            </button>
            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">The first number will be used as the primary contact.</p>
          </div>
        </div>

        <!-- Social media -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-rose-500 text-white shadow-md shadow-brand-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
              </svg>
            </div>
            <div>
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Social media</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Add Facebook, Instagram, YouTube or any other link. Empty links will not be saved.</p>
            </div>
          </div>

          <div class="mb-5 flex flex-wrap gap-2">
            <button
              v-for="(p, key) in PLATFORMS"
              :key="key"
              type="button"
              @click="addSocial(key)"
              :disabled="key !== 'custom' && hasPlatform(key)"
              :class="[
                chipBtn,
                'border-slate-200 bg-white text-slate-700 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md disabled:translate-y-0 disabled:cursor-not-allowed disabled:opacity-40 disabled:shadow-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-brand-500/40',
              ]"
            >
              <span class="h-3 w-3 rounded-full" :style="{ background: p.color }"></span>
              <template v-if="key !== 'custom' && hasPlatform(key)">✓ {{ p.name }}</template>
              <template v-else>+ {{ p.name }}</template>
            </button>
          </div>

          <div
            v-if="!form.social_links.length"
            class="rounded-2xl border-2 border-dashed border-slate-200 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400"
          >
            No social links yet. Add one above.
          </div>

          <div class="space-y-3">
            <div
              v-for="(s, idx) in form.social_links"
              :key="s.id"
              class="rounded-2xl border border-slate-200 bg-slate-50/40 p-3.5 transition hover:border-slate-300 sm:p-4 dark:border-slate-700 dark:bg-slate-800/40 dark:hover:border-slate-600"
            >
              <div class="flex items-start gap-3">
                <span
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-sm font-extrabold text-white shadow-md"
                  :style="{ background: PLATFORMS[s.platform].color, boxShadow: '0 4px 14px ' + PLATFORMS[s.platform].color + '40' }"
                >
                  {{ PLATFORMS[s.platform].abbr }}
                </span>

                <div class="min-w-0 flex-1 space-y-2">
                  <input
                    v-if="s.platform === 'custom'"
                    v-model="s.label"
                    type="text"
                    placeholder="Label (e.g. Website)"
                    :class="inputClass"
                  />
                  <p v-else class="text-sm font-semibold text-slate-900 dark:text-white">{{ PLATFORMS[s.platform].name }}</p>

                  <input
                    v-model="s.url"
                    type="text"
                    inputmode="url"
                    :placeholder="PLATFORMS[s.platform].placeholder"
                    :class="inputClass"
                    @blur="s.url = normalizeUrl(s.url)"
                  />
                  <p v-if="s.url && !isValidUrl(s.url)" :class="errClass">Enter a valid link (e.g. https://facebook.com/yourpage)</p>
                </div>

                <button
                  type="button"
                  @click="removeSocial(idx)"
                  class="rounded-xl p-2 text-xl leading-none text-red-500 transition hover:bg-red-50 dark:hover:bg-red-500/10"
                  aria-label="Remove link"
                >
                  &times;
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- About, Mission & Vision + Featured venue -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-white shadow-md shadow-brand-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
              </svg>
            </div>
            <div>
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">About, Mission &amp; Vision</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">About section image, Featured Venue image and Our Mission / Vision text.</p>
            </div>
          </div>

          <div class="grid gap-6 lg:grid-cols-2">
            <!-- About image -->
            <div>
              <label :class="labelClass">About section image</label>
              <div
                class="group relative flex h-44 items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-gradient-to-br from-slate-50 to-slate-100/60 transition hover:border-brand-400 hover:from-brand-50/50 dark:border-slate-700 dark:from-slate-900/40 dark:to-slate-900/20 dark:hover:border-brand-500/50"
                @dragover.prevent
                @drop.prevent="onDrop('about', $event)"
              >
                <img v-if="aboutPreview" :src="aboutPreview" alt="About preview" class="absolute inset-0 h-full w-full object-cover" />
                <div v-else class="px-4 text-center text-sm text-slate-500 dark:text-slate-400">
                  <svg class="mx-auto mb-2 h-8 w-8 text-slate-400 transition group-hover:text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
                  </svg>
                  Drag &amp; drop or click
                </div>
                <input type="file" accept="image/*" class="absolute inset-0 z-20 cursor-pointer opacity-0" @change="onInput('about', $event)" />
              </div>
              <div class="mt-2.5 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                <span>JPG/WebP/PNG · up to 10 MB (auto-compressed)</span>
                <button v-if="aboutPreview" type="button" @click="clearFile('about')" class="font-semibold text-red-600 hover:underline dark:text-red-400">
                  Remove
                </button>
              </div>
              <p v-if="form.errors.about_image" :class="errClass">{{ form.errors.about_image }}</p>
            </div>

            <!-- Featured venue image -->
            <div>
              <label :class="labelClass">Featured venue image</label>
              <div
                class="group relative flex h-44 items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-slate-200 bg-gradient-to-br from-slate-50 to-slate-100/60 transition hover:border-brand-400 hover:from-brand-50/50 dark:border-slate-700 dark:from-slate-900/40 dark:to-slate-900/20 dark:hover:border-brand-500/50"
                @dragover.prevent
                @drop.prevent="onDrop('venue', $event)"
              >
                <img v-if="venuePreview" :src="venuePreview" alt="Featured venue preview" class="absolute inset-0 h-full w-full object-cover" />
                <div v-else class="px-4 text-center text-sm text-slate-500 dark:text-slate-400">
                  <svg class="mx-auto mb-2 h-8 w-8 text-slate-400 transition group-hover:text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.41a2.25 2.25 0 013.182 0l2.909 2.91m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
                  </svg>
                  Drag &amp; drop or click
                </div>
                <input type="file" accept="image/*" class="absolute inset-0 z-20 cursor-pointer opacity-0" @change="onInput('venue', $event)" />
              </div>
              <div class="mt-2.5 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                <span>JPG/WebP/PNG · up to 10 MB (auto-compressed)</span>
                <button v-if="venuePreview" type="button" @click="clearFile('venue')" class="font-semibold text-red-600 hover:underline dark:text-red-400">
                  Remove
                </button>
              </div>
              <p v-if="form.errors.featured_venue_image" :class="errClass">{{ form.errors.featured_venue_image }}</p>
            </div>
          </div>

          <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <div>
              <label :class="labelClass" for="mission">Our Mission</label>
              <textarea id="mission" v-model="form.mission" rows="5" placeholder="Write your mission here..." :class="inputClass"></textarea>
              <div class="mt-1 text-right text-[11px] text-slate-400 dark:text-slate-500">{{ form.mission.length }}/2000</div>
              <p v-if="form.errors.mission" :class="errClass">{{ form.errors.mission }}</p>
            </div>
            <div>
              <label :class="labelClass" for="vision">Our Vision</label>
              <textarea id="vision" v-model="form.vision" rows="5" placeholder="Write your vision here..." :class="inputClass"></textarea>
              <div class="mt-1 text-right text-[11px] text-slate-400 dark:text-slate-500">{{ form.vision.length }}/2000</div>
              <p v-if="form.errors.vision" :class="errClass">{{ form.errors.vision }}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- ================= COLOR ================= -->
      <div v-if="canTheme" v-show="tab === 'color'" :class="cardClass">
        <fieldset>
          <legend class="text-base font-semibold text-slate-900 dark:text-white">Brand color</legend>
          <p class="mb-3 mt-1 text-sm text-slate-500 dark:text-slate-400">Used on every page of your website and this panel, in light and dark mode. Shades are set for you, so text stays easy to read.</p>
          <div class="grid grid-cols-2 gap-2 min-[425px]:grid-cols-3 sm:grid-cols-5">
            <label v-for="(hex, name) in THEMES" :key="name" class="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium capitalize text-slate-700 transition focus-within:ring-2 focus-within:ring-brand-500 dark:text-slate-200" :class="form.theme_color === name ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/10' : 'border-slate-200 hover:border-slate-300 dark:border-slate-700 dark:hover:border-slate-600'">
              <input v-model="form.theme_color" type="radio" name="theme_color" :value="name" class="sr-only" />
              <span class="h-5 w-5 shrink-0 rounded-full" :style="{ background: hex }"></span>{{ name }}
            </label>
            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium text-slate-700 transition focus-within:ring-2 focus-within:ring-brand-500 dark:text-slate-200" :class="ownColor ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/10' : 'border-slate-200 hover:border-slate-300 dark:border-slate-700 dark:hover:border-slate-600'">
              <input type="color" :value="themeHex" aria-label="Pick your own color" class="h-6 w-6 shrink-0 cursor-pointer rounded border-0 bg-transparent p-0" @input="form.theme_color = $event.target.value" />Your own
            </label>
          </div>
          <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-600 dark:text-slate-300" aria-hidden="true">
            Preview
            <span class="rounded-lg px-4 py-2 font-semibold text-white" :style="{ background: shade(0.54) }">Book now</span>
            <span class="rounded-lg px-4 py-2 font-semibold" :style="{ background: shade(0.97, 0.06), color: shade(0.475) }">Selected</span>
            <span class="h-9 w-24 rounded-lg" :style="{ background: `linear-gradient(90deg, ${shade(0.255, 0.42)}, ${shade(0.41, 0.82)})` }"></span>
          </div>
          <p v-if="form.errors.theme_color" :class="errClass">{{ form.errors.theme_color }}</p>
        </fieldset>
      </div>

      <!-- ================= LOCATION & HOURS ================= -->
      <div v-show="tab === 'location'" class="min-w-0 space-y-6">
        <!-- Address -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-white shadow-md shadow-brand-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
              </svg>
            </div>
            <div class="min-w-0">
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Location</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Your indoor stadium's address.</p>
            </div>
          </div>
          <label :class="labelClass" for="address">Full address</label>
          <textarea id="address" v-model="form.address" rows="3" placeholder="House, Road, Area, City" :class="inputClass"></textarea>
          <p v-if="form.errors.address" :class="errClass">{{ form.errors.address }}</p>
        </div>

        <!-- Working hours -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </div>
            <div class="min-w-0">
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Working hours</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Set when you're open and closed.</p>
            </div>
          </div>

          <!-- Mode switch -->
          <div class="mb-6 flex w-full gap-1 rounded-xl bg-slate-100 p-1 sm:inline-flex sm:w-auto dark:bg-slate-900/60">
            <button
              v-for="m in [{ id: 'same', label: 'Every day same' }, { id: 'custom', label: 'Different each day' }]"
              :key="m.id"
              type="button"
              @click="form.hours_mode = m.id"
              class="min-w-0 flex-1 whitespace-nowrap rounded-lg px-2 py-2 text-xs font-semibold transition sm:flex-none sm:px-4 sm:text-sm"
              :class="
                form.hours_mode === m.id
                  ? 'bg-white text-brand-700 shadow-sm ring-1 ring-slate-200/70 dark:bg-slate-800 dark:text-brand-300 dark:ring-slate-700'
                  : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
              "
            >
              {{ m.label }}
            </button>
          </div>

          <!-- SAME -->
          <div v-if="form.hours_mode === 'same'" class="space-y-6">
            <div>
              <label :class="labelClass">Quick presets</label>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="p in HOUR_PRESETS"
                  :key="p.label"
                  type="button"
                  @click="applyPreset(p)"
                  :class="[
                    chipBtn,
                    isPresetActive(p)
                      ? 'border-brand-600 bg-brand-600 text-white shadow-brand-500/30'
                      : 'border-slate-200 bg-white text-slate-700 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-brand-500/40',
                  ]"
                >
                  {{ p.label }}
                </button>
              </div>
            </div>

            <div class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-gradient-to-r from-slate-50 to-slate-100/40 px-4 py-3.5 dark:border-slate-700 dark:from-slate-800/40 dark:to-slate-800/20">
              <div class="min-w-0">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">Open 24 hours</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Open all day and night</p>
              </div>
              <button
                type="button"
                role="switch"
                :aria-checked="form.hours_same.allDay"
                @click="form.hours_same.allDay = !form.hours_same.allDay"
                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                :class="form.hours_same.allDay ? 'bg-emerald-500 shadow-emerald-500/30' : 'bg-slate-300 dark:bg-slate-600'"
              >
                <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="form.hours_same.allDay ? 'translate-x-5' : 'translate-x-0.5'"></span>
              </button>
            </div>

            <div v-if="!form.hours_same.allDay" class="grid gap-4 sm:grid-cols-2">
              <div class="min-w-0">
                <label :class="labelClass">Opens at</label>
                <select v-model="form.hours_same.open" :class="inputClass">
                  <option v-for="o in optionsFor(form.hours_same.open)" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
              </div>
              <div class="min-w-0">
                <label :class="labelClass">Closes at</label>
                <select v-model="form.hours_same.close" :class="inputClass">
                  <option v-for="o in optionsFor(form.hours_same.close)" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
                <p v-if="closesNextDay(form.hours_same.open, form.hours_same.close)" class="mt-1.5 flex items-center gap-1 text-xs font-medium text-amber-600 dark:text-amber-400">
                  ⚠ Closes next day at {{ fmt(form.hours_same.close) }}.
                </p>
              </div>
            </div>

            <div>
              <label :class="labelClass">
                Open days
                <span class="font-normal normal-case tracking-normal text-slate-400">(tap to toggle)</span>
              </label>
              <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-7 sm:gap-2">
                <button
                  v-for="d in DAYS"
                  :key="d.day"
                  type="button"
                  @click="toggleClosedDay(d.day)"
                  class="min-w-0 rounded-xl border px-1 py-2.5 text-center transition active:scale-95"
                  :class="
                    form.closed_days.includes(d.day)
                      ? 'border-red-200 bg-red-50 text-red-600 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-400'
                      : 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-400'
                  "
                >
                  <span class="block text-xs font-bold sm:text-sm">{{ d.short }}</span>
                  <span class="block text-[10px] opacity-80">{{ form.closed_days.includes(d.day) ? 'Closed' : 'Open' }}</span>
                </button>
              </div>
            </div>
          </div>

          <!-- CUSTOM -->
          <div v-else>
            <div class="mb-3 flex sm:justify-end">
              <button
                type="button"
                @click="copyFirstDay"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-brand-50/40 hover:text-brand-700 sm:w-auto dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:border-brand-500/40 dark:hover:bg-brand-500/5"
              >
                Copy Saturday's hours to all
              </button>
            </div>

            <div class="divide-y divide-slate-100 dark:divide-slate-700">
              <div v-for="h in form.working_hours" :key="h.day" class="flex flex-col gap-3 py-3.5 sm:flex-row sm:items-center sm:gap-4">
                <div class="flex items-center justify-between sm:w-44">
                  <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ h.label }}</span>
                  <button
                    type="button"
                    role="switch"
                    :aria-checked="!h.closed"
                    @click="h.closed = !h.closed"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition sm:ml-3"
                    :class="!h.closed ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                  >
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="!h.closed ? 'translate-x-5' : 'translate-x-0.5'"></span>
                  </button>
                </div>

                <div v-if="!h.closed" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                  <template v-if="!h.allDay">
                    <div class="flex min-w-0 basis-full items-center gap-2 sm:flex-1 sm:basis-0">
                      <select v-model="h.open" :class="inputClass + ' min-w-0 flex-1'" aria-label="Opening time">
                        <option v-for="o in optionsFor(h.open)" :key="o.value" :value="o.value">{{ o.label }}</option>
                      </select>
                      <span class="shrink-0 text-sm text-slate-400">to</span>
                      <select v-model="h.close" :class="inputClass + ' min-w-0 flex-1'" aria-label="Closing time">
                        <option v-for="o in optionsFor(h.close)" :key="o.value" :value="o.value">{{ o.label }}</option>
                      </select>
                    </div>
                  </template>
                  <span v-else class="inline-flex rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                    Open 24 hours
                  </span>

                  <label class="ml-auto inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                    <input v-model="h.allDay" type="checkbox" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                    24h
                  </label>
                </div>
                <div v-else class="flex-1">
                  <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-600 dark:bg-red-500/10 dark:text-red-400">Closed</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Preview -->
          <div class="mt-6 rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50/70 to-brand-50/40 p-4 dark:border-brand-500/20 dark:from-brand-500/5 dark:to-brand-500/5">
            <p class="mb-2.5 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-widest text-brand-700 dark:text-brand-300">
              <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span>
              Preview on public site
            </p>
            <ul class="space-y-2 text-sm sm:space-y-1.5">
              <li v-for="l in hoursPreview" :key="l.label" class="flex flex-col gap-0.5 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                <span class="min-w-0 break-words font-medium text-slate-700 dark:text-slate-200">{{ l.label }}</span>
                <span class="min-w-0 break-words sm:text-right" :class="l.closed ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white'">
                  {{ l.text }}
                </span>
              </li>
            </ul>
          </div>
        </div>

        <!-- Map -->
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-rose-500 to-red-600 text-white shadow-md shadow-rose-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
              </svg>
            </div>
            <div class="min-w-0">
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Map</h2>
              <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">
                Stand at your venue and press <strong class="font-semibold">Use my current location</strong>, or type the place name, or paste a Google Maps embed code. Then Save.
              </p>
            </div>
          </div>

          <button type="button" @click="useMyLocation" :disabled="locating" class="mb-3 w-full rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-700 disabled:opacity-60 sm:w-auto">
            📍 {{ locating ? 'Finding your location…' : 'Use my current location' }}
          </button>
          <p v-if="locateError" :class="errClass">{{ locateError }}</p>

          <label :class="labelClass" for="map_embed">Place name, location or embed code</label>
          <textarea
            id="map_embed"
            v-model="form.map_embed"
            rows="3"
            placeholder='<iframe src="https://www.google.com/maps/embed?pb=..." ...></iframe>'
            :class="inputClass + ' font-mono text-xs'"
          ></textarea>
          <p v-if="mapInvalid" :class="errClass">
            ⚠ This link cannot be shown on a map. Type the place name instead. Saving now will clear the map.
          </p>

          <div v-if="mapSrc" class="mt-4 overflow-hidden rounded-2xl ring-1 ring-slate-200 dark:ring-slate-700">
            <iframe :src="mapSrc" class="h-64 w-full max-w-full sm:h-80" style="border: 0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map preview"></iframe>
          </div>
          <div
            v-else
            class="mt-4 flex h-32 items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 px-4 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400"
          >
            Map preview will appear here. If left empty, the website shows a map of your address.
          </div>
        </div>
      </div>

      <!-- ================= PAYMENTS ================= -->
      <div v-show="tab === 'payments'" class="space-y-6">
        <!-- 💰 Advance payment rule -->
        <div :class="cardClass">
          <h2 class="text-base font-semibold text-slate-900 dark:text-white">Advance payment rule</h2>
          <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
            The minimum a customer must pay when booking on the website. They can always pay more, up to the full amount. The rest becomes a due.
          </p>
          <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Type</label>
              <select v-model="form.advance_mode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                <option value="percent">Percent (%) of total</option>
                <option value="fixed">Fixed amount (৳) per hour</option>
              </select>
            </div>
            <div>
              <label class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">{{ form.advance_mode === 'percent' ? 'Percent (0–100)' : 'Amount per hour (৳)' }}</label>
              <input v-model="form.advance_value" type="number" min="0" :max="form.advance_mode === 'percent' ? 100 : undefined" step="1" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white" />
              <p v-if="form.errors.advance_value" class="mt-1 text-xs text-red-500">{{ form.errors.advance_value }}</p>
            </div>
          </div>
          <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
            Now:
            <b v-if="form.advance_mode === 'percent'">{{ form.advance_value }}% of the total<template v-if="Number(form.advance_value) >= 100"> (full payment required)</template></b>
            <b v-else>৳{{ form.advance_value }} per hour (1h = ৳{{ form.advance_value }}, 2h = ৳{{ Number(form.advance_value) * 2 }}, …)</b>
            . Press <b>Save</b> at the bottom of the page to apply.
          </p>
        </div>

        <div :class="cardClass">
          <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
              <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-white shadow-md shadow-brand-500/20">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                </svg>
              </div>
              <div>
                <h2 class="text-base font-semibold text-slate-900 dark:text-white">Payment methods</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                  {{ form.payment_methods.length }} method{{ form.payment_methods.length === 1 ? '' : 's' }}, {{ activeMethods }} active. Shown during customer booking.
                </p>
              </div>
            </div>
          </div>

          <div class="mb-5 flex flex-wrap gap-2">
            <button
              v-for="(p, key) in PRESETS"
              :key="key"
              type="button"
              @click="addMethod(key)"
              :class="[chipBtn, 'border-slate-200 bg-white text-slate-700 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-brand-500/40']"
            >
              <span class="h-3 w-3 rounded-full" :style="{ background: p.color }"></span>
              + {{ key === 'custom' ? 'Custom method' : p.name }}
            </button>
          </div>

          <div
            v-if="!form.payment_methods.length"
            class="rounded-2xl border-2 border-dashed border-slate-200 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400"
          >
            No payment methods yet. Add bKash, Nagad, Rocket or a custom method above.
          </div>

          <div class="space-y-4">
            <div v-if="gateways.problems?.length" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
              <p class="font-semibold">Paid online but not booked. Refund or rebook these:</p>
              <p v-for="p in gateways.problems" :key="p.order_id" class="mt-1 break-all">{{ p.gateway }} · ৳{{ p.amount }} · TrxID {{ p.trx_id }} · booking {{ p.voucher_code }}</p>
            </div>

            <div
              v-for="(m, idx) in form.payment_methods"
              :key="m.id"
              class="overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900/40 dark:hover:border-slate-600"
              :class="m.enabled ? '' : 'opacity-60'"
            >
              <div class="flex items-center gap-3 bg-gradient-to-r from-slate-50 to-white px-4 py-3 dark:from-slate-800/60 dark:to-slate-900/40">
                <span
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-base font-extrabold text-white shadow-md"
                  :style="{ background: m.color, boxShadow: '0 4px 14px ' + m.color + '40' }"
                >
                  {{ (m.name || '?').charAt(0).toUpperCase() }}
                </span>
                <div class="min-w-0 flex-1">
                  <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ m.name || 'Unnamed method' }}</p>
                  <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ m.number || 'No number yet' }}</p>
                </div>

                <div class="flex items-center gap-1">
                  <button type="button" @click="moveMethod(idx, -1)" :disabled="idx === 0" class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-200 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-700 dark:hover:text-slate-200" aria-label="Move up">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                  </button>
                  <button type="button" @click="moveMethod(idx, 1)" :disabled="idx === form.payment_methods.length - 1" class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-200 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-700 dark:hover:text-slate-200" aria-label="Move down">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                  </button>

                  <button
                    type="button"
                    role="switch"
                    :aria-checked="m.enabled"
                    @click="m.enabled = !m.enabled"
                    class="relative mx-2 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                    :class="m.enabled ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                    :title="m.enabled ? 'Active' : 'Hidden'"
                  >
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="m.enabled ? 'translate-x-5' : 'translate-x-0.5'"></span>
                  </button>

                  <button type="button" @click="removeMethod(idx)" class="rounded-lg p-2 text-red-500 transition hover:bg-red-50 dark:hover:bg-red-500/10" aria-label="Remove method">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                      <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 006 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 10.23 1.482l.149-.022.841 10.518A2.75 2.75 0 007.596 19h4.807a2.75 2.75 0 002.742-2.53l.841-10.52.149.023a.75.75 0 00.23-1.482A41.03 41.03 0 0014 4.193V3.75A2.75 2.75 0 0011.25 1h-2.5zM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4zM8.58 7.72a.75.75 0 00-1.5.06l.3 7.5a.75.75 0 101.5-.06l-.3-7.5zm4.34.06a.75.75 0 10-1.5-.06l-.3 7.5a.75.75 0 101.5.06l.3-7.5z" clip-rule="evenodd" />
                    </svg>
                  </button>
                </div>
              </div>

              <div class="grid gap-4 p-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                  <label :class="labelClass">Method name</label>
                  <input v-model="m.name" type="text" placeholder="e.g. bKash" :class="inputClass" />
                </div>
                <div class="sm:col-span-3">
                  <label :class="labelClass">Account type</label>
                  <select v-model="m.type" :class="inputClass">
                    <option>Personal</option>
                    <option>Agent</option>
                    <option>Merchant</option>
                  </select>
                </div>
                <div :class="m.provider === 'custom' ? 'sm:col-span-4' : 'sm:col-span-6'">
                  <label :class="labelClass">Account number</label>
                  <input v-model="m.number" type="text" inputmode="tel" placeholder="01XXXXXXXXX" :class="inputClass" />
                </div>
                <div v-if="m.provider === 'custom'" class="sm:col-span-2">
                  <label :class="labelClass">Brand color</label>
                  <input v-model="m.color" type="color" class="h-[42px] w-full cursor-pointer rounded-xl border border-slate-200 bg-white p-1 dark:border-slate-700 dark:bg-slate-900/60" />
                </div>
                <div class="sm:col-span-6">
                  <label :class="labelClass">Logo (optional) — PNG or SVG</label>
                  <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800">
                      <img v-if="methodLogoSrc(m)" :src="methodLogoSrc(m)" alt="" class="h-full w-full object-contain p-1" />
                      <span v-else class="text-xs text-slate-400">None</span>
                    </span>
                    <label class="inline-flex cursor-pointer items-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                      {{ methodLogoSrc(m) ? 'Change logo' : 'Upload logo' }}
                      <input type="file" accept=".png,.svg,.jpg,.jpeg,.webp,image/png,image/svg+xml,image/jpeg,image/webp" class="hidden" @change="pickMethodLogo(m, $event)" />
                    </label>
                    <button v-if="methodLogoSrc(m)" type="button" @click="clearMethodLogo(m)" class="text-xs font-semibold text-red-500 hover:underline">Remove</button>
                    <span class="text-xs text-slate-500 dark:text-slate-400">Max 1 MB. Shown in the website footer.</span>
                  </div>
                </div>
                <div class="sm:col-span-6">
                  <label :class="labelClass">Instructions (optional)</label>
                  <textarea v-model="m.instructions" rows="2" placeholder="e.g. Send Money and provide Transaction ID during booking." :class="inputClass"></textarea>
                </div>
                <div v-if="gateways.config?.[m.provider] && ($page.props.features || []).includes('gateway')" class="sm:col-span-6">
                  <GatewaySettings :gateway="m.provider" :config="gateways.config[m.provider]" />
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ================= ADVANCED ================= -->
      <div v-show="tab === 'advanced'" class="space-y-6">
        <div :class="cardClass">
          <div class="mb-5 flex items-start gap-3">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-slate-500 to-slate-700 text-white shadow-md shadow-slate-500/20">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
              </svg>
            </div>
            <div>
              <h2 class="text-base font-semibold text-slate-900 dark:text-white">Custom settings</h2>
              <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Add any key/value setting (e.g. footer_note).</p>
            </div>
          </div>

          <div
            v-if="!form.extra.length"
            class="mb-4 rounded-2xl border-2 border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400"
          >
            No custom settings yet.
          </div>

          <div class="space-y-3">
            <div
              v-for="(item, idx) in form.extra"
              :key="idx"
              class="grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-slate-50/40 p-3 md:grid-cols-12 md:items-center md:border-0 md:bg-transparent md:p-0 dark:border-slate-700 dark:bg-slate-900/20 md:dark:bg-transparent"
            >
              <div class="md:col-span-4">
                <input v-model="item.key" type="text" placeholder="key" :class="inputClass" />
              </div>
              <div class="md:col-span-7">
                <input v-model="item.value" type="text" placeholder="value" :class="inputClass" />
              </div>
              <div class="md:col-span-1 md:text-right">
                <button
                  type="button"
                  @click="removeRow(idx)"
                  class="w-full rounded-xl border border-red-200 px-3 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50 md:w-auto md:border-0 dark:border-red-500/30 dark:text-red-400 dark:hover:bg-red-500/10"
                >
                  <span class="md:hidden">Remove</span>
                  <span class="hidden md:inline">&times;</span>
                </button>
              </div>
            </div>
          </div>

          <button
            type="button"
            @click="addRow"
            class="mt-4 inline-flex items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-transparent px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:border-brand-400 hover:bg-brand-50/40 hover:text-brand-700 dark:border-slate-600 dark:text-slate-200 dark:hover:border-brand-500/50 dark:hover:bg-brand-500/5"
          >
            <span class="text-base leading-none">+</span> Add setting
          </button>
        </div>
      </div>

      <!-- Sticky save bar -->
      <div class="sticky bottom-3 z-20 mt-8">
        <div
          class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200/70 bg-white/85 px-4 py-3 shadow-xl shadow-slate-900/5 ring-1 ring-slate-200/60 backdrop-blur-md dark:border-slate-700/60 dark:bg-slate-900/80 dark:ring-slate-800"
        >
          <div class="min-w-0 text-sm">
            <span v-if="form.recentlySuccessful" class="flex items-center gap-1.5 font-semibold text-emerald-600 dark:text-emerald-400">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
              Saved successfully
            </span>
            <span v-else-if="form.hasErrors" class="flex items-center gap-1.5 font-semibold text-red-600 dark:text-red-400">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01" /></svg>
              Some fields have errors
            </span>
            <span v-else-if="form.isDirty" class="flex items-center gap-2 font-medium text-amber-600 dark:text-amber-400">
              <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500"></span> Unsaved changes
            </span>
            <span v-else class="text-slate-500 dark:text-slate-400">All up to date</span>
          </div>

          <button
            type="submit"
            :disabled="form.processing || preparing"
            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-brand-600 to-brand-600 px-6 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-brand-500/50 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60"
          >
            <svg v-if="form.processing || preparing" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
            </svg>
            <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
            {{ form.processing || preparing ? 'Saving...' : 'Save changes' }}
          </button>
        </div>
      </div>
    </form>
  </AuthenticatedLayout>
</template>