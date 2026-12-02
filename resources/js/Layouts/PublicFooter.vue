<script setup>
import { computed, nextTick } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { navLinks } from '@/navLinks'

const page = usePage()
const footer = computed(() => page.props.footer || {})

const phones = computed(() => footer.value.phones || [])
const socials = computed(() => (footer.value.social_links || []).filter(s => s && s.url))
const payments = computed(() =>
  (footer.value.payment_methods || []).filter(p => p && p.enabled !== false && p.active !== false)
)

// Section heading style (emerald dot shoho)
const h3Class =
  "flex items-center gap-2 text-xs font-bold uppercase tracking-[0.22em] text-white before:h-1.5 before:w-1.5 before:rounded-full before:bg-emerald-400 before:content-[''] sm:text-[13px]"

// ---------- Quick links (navbar er moto) ----------
const quickLinks = computed(() =>
  navLinks.map(l => ({
    ...l,
    href: route(l.routeName) + (l.hash ? `#${l.hash}` : ''),
  }))
)

const isActive = (l) => {
  if (l.hash) return false
  const url = String(page.url || '/').split('?')[0].split('#')[0]
  return l.startsWith ? url.startsWith(l.startsWith) : url === '/'
}

const isHomePage = () => {
  const path = String(page.url || '/').split('?')[0].split('#')[0]
  return path === '/'
}

const scrollToId = (id, tries = 0) => {
  const el = document.getElementById(id)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    return
  }
  if (tries < 30) {
    requestAnimationFrame(() => scrollToId(id, tries + 1))
  }
}

// hash thaka link (jemon Booking Slots) -> section e scroll, onno page hole age home e jabe
const goToHash = (l) => {
  if (isHomePage()) {
    scrollToId(l.hash)
    return
  }
  router.visit(route(l.routeName), {
    onSuccess: () => nextTick(() => scrollToId(l.hash)),
  })
}

// Top banner er "Book a Slot" button (navbar er moto)
const bookSlot = () => goToHash({ routeName: 'home', hash: 'slots' })

const backToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' })

// ---------- Social icons ----------
const ICONS = {
  facebook: 'M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z',
  instagram: 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z',
  x: 'M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z',
  youtube: 'M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z',
  linkedin: 'M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z',
  whatsapp: 'M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z',
  telegram: 'M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z',
  tiktok: 'M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z',
  website: 'M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm9.95 11H17.9a19.5 19.5 0 0 0-1.4-6.4A10.02 10.02 0 0 1 21.95 11zM12 2.1c.9 1.1 2.2 3.5 2.6 8.9H9.4C9.8 5.6 11.1 3.2 12 2.1zM9.5 4.6A19.5 19.5 0 0 0 8.1 11H2.05A10.02 10.02 0 0 1 9.5 4.6zM2.05 13H8.1a19.5 19.5 0 0 0 1.4 6.4A10.02 10.02 0 0 1 2.05 13zM12 21.9c-.9-1.1-2.2-3.5-2.6-8.9h5.2c-.4 5.4-1.7 7.8-2.6 8.9zm2.5-2.5a19.5 19.5 0 0 0 1.4-6.4h6.05a10.02 10.02 0 0 1-7.45 6.4z',
}

// platform name / url theke icon key ber kore
const ALIASES = [
  ['facebook', ['facebook', 'fb']],
  ['instagram', ['instagram', 'insta']],
  ['x', ['twitter', 'x.com', 'x']],
  ['youtube', ['youtube', 'youtu.be']],
  ['linkedin', ['linkedin']],
  ['whatsapp', ['whatsapp', 'wa.me']],
  ['telegram', ['telegram', 't.me']],
  ['tiktok', ['tiktok']],
]

const socialKey = (s) => {
  const name = String(s.platform || s.name || s.label || '').toLowerCase().trim()
  const url = String(s.url || '').toLowerCase()

  for (const [key, words] of ALIASES) {
    if (words.some(w => (w === 'x' ? name === 'x' : name.includes(w)))) return key
  }
  for (const [key, words] of ALIASES) {
    if (words.some(w => w !== 'x' && url.includes(w))) return key
  }
  if (url.includes('x.com') || url.includes('twitter.com')) return 'x'
  return 'website'
}

const socialIcon = (s) => ICONS[socialKey(s)] || ICONS.website
const socialName = (s) => s.platform || s.name || s.label || socialKey(s)

// ---------- Working hours ----------
// 24h -> 12h
const fmt = (t) => {
  if (!t) return ''
  const [h, m] = t.split(':').map(Number)
  const ampm = h >= 12 ? 'PM' : 'AM'
  return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${ampm}`
}

const hoursList = computed(() => footer.value.working_hours || [])

const isSame = computed(() => footer.value.hours_mode === 'same')

const sameHours = computed(() => {
  const first = hoursList.value.find(h => !h.closed) || hoursList.value[0]
  if (!first) return null
  if (first.open === '00:00' && (first.close === '23:59' || first.close === '24:00' || first.close === '00:00')) {
    return 'Open 24 Hours, Every Day'
  }
  return `${fmt(first.open)} - ${fmt(first.close)}, Every Day`
})

const hourLabel = (h) => {
  if (h.closed) return 'Closed'
  if (h.open === '00:00' && (h.close === '23:59' || h.close === '24:00' || h.close === '00:00')) return '24 Hours'
  return `${fmt(h.open)} - ${fmt(h.close)}`
}

const mapIsIframe = computed(() => (footer.value.map_embed || '').includes('<iframe'))

// Map ache kina (map ekhon alada full-width row e dekhay)
const hasMap = computed(() => !!footer.value.map_embed)

const year = new Date().getFullYear()

// Background grid pattern (decorative)
const gridStyle = {
  backgroundImage:
    'linear-gradient(to right, rgba(255,255,255,0.035) 1px, transparent 1px), linear-gradient(to bottom, rgba(255,255,255,0.035) 1px, transparent 1px)',
  backgroundSize: '44px 44px',
  WebkitMaskImage: 'radial-gradient(ellipse at top, #000 0%, transparent 70%)',
  maskImage: 'radial-gradient(ellipse at top, #000 0%, transparent 70%)',
}
</script>

<template>
  <footer class="relative isolate overflow-hidden bg-slate-950 pb-[env(safe-area-inset-bottom)] text-slate-300">
    <!-- Decorative background -->
    <div class="pointer-events-none absolute inset-0 -z-10" :style="gridStyle"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-400/80 to-transparent"></div>
    <div class="pointer-events-none absolute -left-24 top-24 -z-10 h-64 w-64 rounded-full bg-emerald-500/10 blur-3xl"></div>
    <div class="pointer-events-none absolute -right-24 bottom-10 -z-10 h-72 w-72 rounded-full bg-teal-400/10 blur-3xl"></div>

    <div class="relative mx-auto max-w-7xl px-4 pb-6 pt-12 sm:px-6 sm:pt-16 lg:px-8 min-[1440px]:max-w-[1360px]">

      <!-- Top banner -->
      <div class="rounded-3xl bg-gradient-to-r from-emerald-400/60 via-teal-300/15 to-emerald-400/60 p-px">
        <div class="relative overflow-hidden rounded-[calc(1.5rem-1px)] bg-slate-950/95 px-5 py-7 sm:flex sm:items-center sm:justify-between sm:gap-8 sm:px-8 sm:py-9">
          <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-emerald-400/15 blur-3xl"></div>
          <div class="relative min-w-0">
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-emerald-300">
              <span class="relative flex h-2 w-2">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-70"></span>
                <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span>
              </span>
              Instant slot confirmation
            </span>
            <p class="mt-3 text-2xl font-extrabold leading-tight tracking-tight text-white sm:text-3xl">
              Book your slot <span class="bg-gradient-to-r from-emerald-300 to-teal-200 bg-clip-text text-transparent">&amp; play today</span>
            </p>
            <p class="mt-2 text-sm text-slate-400">Pick a time that suits you and reserve it in seconds.</p>
          </div>
          <button
            type="button"
            class="group relative mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-400 to-teal-300 px-6 py-3.5 text-sm font-extrabold uppercase tracking-[0.12em] text-slate-950 shadow-lg shadow-emerald-500/25 transition hover:-translate-y-0.5 hover:brightness-110 active:scale-95 sm:mt-0 sm:w-auto sm:shrink-0"
            @click="bookSlot"
          >
            Book a Slot
            <svg class="h-4 w-4 transition-transform group-hover:translate-x-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.4" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
            </svg>
          </button>
        </div>
      </div>

      <!-- Main grid -->
      <div class="mt-12 grid grid-cols-1 gap-10 sm:grid-cols-2 sm:gap-x-10 lg:grid-cols-12 lg:gap-x-8 xl:gap-x-12">

        <!-- Brand -->
        <div class="min-w-0 sm:col-span-2 lg:col-span-4">
          <Link href="/" class="inline-flex max-w-full items-center gap-3">
            <img v-if="footer.logo" :src="footer.logo" :alt="footer.site_name" class="h-12 w-auto shrink-0 drop-shadow-[0_0_14px_rgba(52,211,153,0.3)] sm:h-12" />
            <span class="min-w-0 text-xl font-extrabold tracking-tight text-white [overflow-wrap:anywhere] sm:text-2xl">{{ footer.site_name }}</span>
          </Link>

          <div v-if="footer.address" class="mt-5 flex items-start gap-3">
            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-400 ring-1 ring-emerald-500/20">
              <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
              </svg>
            </span>
            <p class="min-w-0 text-sm leading-relaxed text-slate-400 [overflow-wrap:anywhere]">
              {{ footer.address }}
            </p>
          </div>

          <!-- Social icons -->
          <div v-if="socials.length" class="mt-6 flex flex-wrap gap-3">
            <a
              v-for="(s, i) in socials"
              :key="i"
              :href="s.url"
              target="_blank"
              rel="noopener noreferrer"
              :aria-label="socialName(s)"
              :title="socialName(s)"
              class="flex h-11 w-11 items-center justify-center rounded-xl border border-slate-700/80 bg-slate-900/70 text-slate-300 transition duration-200 hover:-translate-y-1 hover:border-transparent hover:bg-gradient-to-br hover:from-emerald-400 hover:to-teal-300 hover:text-slate-950 hover:shadow-lg hover:shadow-emerald-500/30 active:scale-95"
            >
              <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path :d="socialIcon(s)" />
              </svg>
            </a>
          </div>
        </div>

        <!-- Quick Links (navbar er link-gulo) -->
        <div class="min-w-0 lg:col-span-2">
          <h3 :class="h3Class">Quick Links</h3>
          <ul class="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-1 sm:gap-1.5">
            <li v-for="l in quickLinks" :key="l.key">
              <a
                v-if="l.hash"
                :href="l.href"
                class="group flex items-center justify-between gap-2 rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3 text-sm font-medium transition hover:border-emerald-500/50 hover:text-emerald-400 active:scale-[0.98] sm:border-transparent sm:bg-transparent sm:px-3 sm:py-2 sm:hover:bg-slate-900"
                @click.prevent="goToHash(l)"
              >
                <span class="min-w-0">{{ l.label }}</span>
                <svg class="h-4 w-4 shrink-0 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                </svg>
              </a>
              <Link
                v-else
                :href="l.href"
                class="group flex items-center justify-between gap-2 rounded-xl border px-4 py-3 text-sm font-medium transition hover:text-emerald-400 active:scale-[0.98] sm:px-3 sm:py-2"
                :class="isActive(l)
                  ? 'border-emerald-500/50 bg-emerald-500/10 text-emerald-400'
                  : 'border-slate-800 bg-slate-900/60 hover:border-emerald-500/50 sm:border-transparent sm:bg-transparent sm:hover:bg-slate-900'"
              >
                <span class="min-w-0">{{ l.label }}</span>
                <svg class="h-4 w-4 shrink-0 opacity-40 transition group-hover:translate-x-0.5 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                </svg>
              </Link>
            </li>
          </ul>
        </div>

        <!-- Contact -->
        <div class="min-w-0 lg:col-span-3">
          <h3 :class="h3Class">Contact</h3>
          <ul class="mt-5 space-y-3 text-sm">
            <li
              v-for="(p, i) in phones"
              :key="i"
              class="flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-3 transition hover:border-emerald-500/40"
            >
              <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-400 ring-1 ring-emerald-500/20">
                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                </svg>
              </span>
              <div class="min-w-0">
                <span v-if="p.label" class="block text-xs text-slate-500">{{ p.label }}</span>
                <a :href="`tel:${p.number}`" class="font-semibold text-slate-100 hover:text-emerald-400">{{ p.number }}</a>
              </div>
            </li>
            <li
              v-if="footer.email"
              class="flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-3 transition hover:border-emerald-500/40"
            >
              <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-400 ring-1 ring-emerald-500/20">
                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                </svg>
              </span>
              <div class="min-w-0">
                <span class="block text-xs text-slate-500">Email</span>
                <a :href="`mailto:${footer.email}`" class="font-semibold text-slate-100 hover:text-emerald-400 [overflow-wrap:anywhere]">{{ footer.email }}</a>
              </div>
            </li>
          </ul>
        </div>

        <!-- Working hours -->
        <div class="min-w-0 sm:col-span-2 lg:col-span-3">
          <div class="rounded-2xl border border-slate-800 bg-gradient-to-br from-slate-900/90 to-slate-900/30 p-5 shadow-lg shadow-black/20">
            <h3 :class="h3Class">Working Hours</h3>
            <div class="mt-5 text-sm">
              <p
                v-if="isSame && sameHours"
                class="inline-flex items-center gap-2.5 rounded-full bg-emerald-500/10 px-4 py-2 font-semibold text-emerald-300 ring-1 ring-emerald-500/30"
              >
                <span class="relative flex h-2 w-2 shrink-0">
                  <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-70"></span>
                  <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span>
                </span>
                {{ sameHours }}
              </p>
              <ul v-else class="space-y-2.5">
                <li
                  v-for="h in hoursList"
                  :key="h.day"
                  class="flex items-center justify-between gap-3 border-b border-slate-800/70 pb-2.5 last:border-0 last:pb-0"
                >
                  <span class="text-slate-400">{{ h.label }}</span>
                  <span class="text-right font-medium text-slate-100" :class="h.closed ? '!text-red-400' : ''">{{ hourLabel(h) }}</span>
                </li>
              </ul>
            </div>

            <div v-if="payments.length" class="mt-5 border-t border-slate-800/70 pt-5">
              <h3 :class="h3Class">We Accept</h3>
              <div class="mt-4 flex flex-wrap gap-2">
                <span
                  v-for="(p, i) in payments"
                  :key="p.id || i"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800/70 px-3 py-1.5 text-xs font-semibold text-slate-100"
                >
                  <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                  {{ p.name || p.provider }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Map (full-width row) -->
      <div v-if="hasMap" class="mt-12">
        <h3 :class="h3Class">Find Us</h3>
        <div class="mt-5 overflow-hidden rounded-2xl border border-slate-800 shadow-xl shadow-black/30 ring-1 ring-emerald-500/10">
          <div v-if="mapIsIframe" class="aspect-[4/3] w-full sm:aspect-[16/8] lg:aspect-[16/6] [&>iframe]:h-full [&>iframe]:w-full" v-html="footer.map_embed" />
          <iframe v-else :src="footer.map_embed" class="aspect-[4/3] w-full sm:aspect-[16/8] lg:aspect-[16/6]" loading="lazy" />
        </div>
      </div>

      <!-- Bottom bar -->
      <div class="mt-12 flex flex-col items-center gap-4 border-t border-slate-800/80 pt-6 text-center text-xs leading-relaxed text-slate-500 sm:flex-row sm:justify-between sm:text-left">
        <span>&copy; {{ year }} {{ footer.site_name }}. All rights reserved.</span>
        <button
          type="button"
          class="group inline-flex items-center gap-2 rounded-full border border-slate-700 bg-slate-900/60 px-4 py-2 font-medium text-slate-300 transition hover:border-emerald-500/60 hover:text-emerald-400 active:scale-95"
          @click="backToTop"
        >
          Back to top
          <svg class="h-3.5 w-3.5 transition-transform group-hover:-translate-y-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" />
          </svg>
        </button>
      </div>
    </div>
  </footer>
</template>