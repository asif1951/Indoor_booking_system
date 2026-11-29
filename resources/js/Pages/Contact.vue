<script setup>
import { computed, nextTick } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PublicFooter from '@/Layouts/PublicFooter.vue'

// Controller theke `settings` prop pathale seta use hobe,
// na hole shared Inertia props (HandleInertiaRequests) theke nibe.
const props = defineProps({
  settings: { type: [Object, Array], default: null },
})

const page = usePage()

const settings = computed(() => {
  if (props.settings && !Array.isArray(props.settings)) return props.settings
  const p = page.props || {}
  return p.settings || p.siteSettings || p.site || p.websiteSettings || {}
})

// Settings table e JSON value string hishebe thake, tai parse kore nei
const parseJson = (val, fallback) => {
  if (val === null || val === undefined || val === '') return fallback
  if (typeof val !== 'string') return val
  try {
    const parsed = JSON.parse(val)
    return parsed ?? fallback
  } catch (e) {
    return fallback
  }
}

// ---------- LOGO / FAVICON ----------
const logoUrl = computed(() => {
  const raw = settings.value.logo || settings.value.site_logo || settings.value.logo_url || ''
  if (!raw) return ''
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
})

const faviconType = computed(() => {
  const ext = (logoUrl.value.split('?')[0].split('.').pop() || '').toLowerCase()
  if (ext === 'svg') return 'image/svg+xml'
  if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
  if (ext === 'webp') return 'image/webp'
  if (ext === 'ico') return 'image/x-icon'
  return 'image/png'
})

// ---------- "Book a Slot" → Home page er Available Time Slots section ----------
const slotsHref = computed(() => route('home') + '#slots')

const scrollToSlots = (tries = 0) => {
  const el = document.getElementById('slots')
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    return
  }
  // notun page load hole element ektu pore ashte pare
  if (tries < 30) {
    requestAnimationFrame(() => scrollToSlots(tries + 1))
  }
}

const goToSlots = () => {
  router.visit(route('home'), {
    onSuccess: () => nextTick(() => scrollToSlots()),
  })
}

// ---------- PHONES ----------
const phoneLines = computed(() => {
  const list = parseJson(settings.value.contact_phones, [])
  const lines = (Array.isArray(list) ? list : [])
    .filter((p) => p && p.number)
    .map((p) => (p.label ? `${p.label}: ${p.number}` : String(p.number)))
  if (lines.length) return lines
  return settings.value.contact_phone ? [String(settings.value.contact_phone)] : []
})

// ---------- WORKING HOURS ----------
const fmt12 = (t) => {
  if (!t) return ''
  const m = String(t).trim().match(/^(\d{1,2}):(\d{2})/)
  if (!m) return String(t)
  let h = parseInt(m[1], 10)
  const min = m[2]
  const ap = h % 24 >= 12 ? 'PM' : 'AM'
  h = h % 12 || 12
  return `${h}:${min} ${ap}`
}

const capitalize = (s) => (s ? String(s).charAt(0).toUpperCase() + String(s).slice(1) : '')

const isClosedDay = (d) =>
  d.closed === true || d.is_closed === true || d.is_open === false || d.enabled === false

const hoursInfo = computed(() => {
  const list = parseJson(settings.value.working_hours, [])
  const days = Array.isArray(list) ? list : []
  if (!days.length) return { value: '', lines: [] }

  const range = (d) => (isClosedDay(d) ? 'Closed' : `${fmt12(d.open)} – ${fmt12(d.close)}`)

  if (settings.value.hours_mode === 'same') {
    return { value: 'Every day', lines: [range(days[0])] }
  }

  return {
    value: '',
    lines: days.map((d) => `${d.label || capitalize(d.day)}: ${range(d)}`),
  }
})

// ---------- CONTACT CARDS ----------
const contacts = computed(() => {
  const s = settings.value

  const cards = [
    {
      title: 'Phone',
      value: '',
      lines: phoneLines.value,
      note: 'Call us for quick help',
      paths: [
        'M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z',
      ],
    },
    {
      title: 'Email',
      value: s.contact_email || '',
      lines: [],
      note: 'We reply within 24 hours',
      paths: [
        'M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75',
      ],
    },
    {
      title: 'Address',
      value: s.address || '',
      lines: [],
      note: '',
      paths: [
        'M15 10.5a3 3 0 11-6 0 3 3 0 016 0z',
        'M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z',
      ],
    },
    {
      title: 'Working Hours',
      value: hoursInfo.value.value,
      lines: hoursInfo.value.lines,
      note: '',
      paths: ['M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
    },
  ]

  // Jar value nai, oi card dekhabe na
  return cards.filter((c) => c.value || c.lines.length)
})
</script>

<template>
  <PublicLayout title="Contact — Indoor Booking">
    <!-- Browser tab icon (favicon) = settings table er logo -->
    <Head v-if="logoUrl">
      <link head-key="favicon" rel="icon" :type="faviconType" :href="logoUrl" />
      <link head-key="favicon-shortcut" rel="shortcut icon" :href="logoUrl" />
    </Head>

    <div class="relative overflow-hidden">
      <!-- Ambient background glow -->
      <div class="ct-glow pointer-events-none absolute left-1/2 top-0 h-56 w-72 -translate-x-1/2 rounded-full blur-3xl sm:h-72 sm:w-[36rem]"></div>
      <div class="ct-glow pointer-events-none absolute -right-24 top-96 hidden h-64 w-64 rounded-full blur-3xl lg:block"></div>

      <div class="relative mx-auto max-w-4xl px-4 py-10 min-[425px]:px-5 sm:px-6 sm:py-16 min-[1440px]:max-w-5xl">
        <!-- Page Header -->
        <div class="ct-fade mb-9 text-center sm:mb-14">
          <span class="ct-pill inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-[10px] font-bold uppercase tracking-[0.18em] sm:px-4 sm:text-[11px] sm:tracking-[0.24em]">
            <span class="relative flex h-2 w-2">
              <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-70"></span>
              <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
            </span>
            We're here to help
          </span>

          <h1 class="ct-title mt-4 text-3xl font-extrabold tracking-tight min-[425px]:text-4xl sm:mt-5 sm:text-5xl">
            Contact
            <span class="ct-grad-text">Us</span>
          </h1>

          <div class="ct-rule mx-auto mt-4 h-[3px] w-14 rounded-full sm:mt-5 sm:w-16"></div>

          <p class="ct-text mx-auto mt-4 max-w-xl text-sm leading-relaxed min-[425px]:text-base sm:mt-5 sm:text-lg">
            Get in touch with us for any questions or support
          </p>
        </div>

        <!-- Contact Cards -->
        <div class="grid gap-3.5 sm:gap-5 md:grid-cols-2">
          <div
            v-for="(item, i) in contacts"
            :key="item.title"
            class="ct-card ct-fade group relative overflow-hidden rounded-2xl p-4 min-[425px]:p-5 sm:p-7"
            :style="{ animationDelay: `${120 + i * 90}ms` }"
          >
            <!-- top accent line -->
            <div class="ct-card-line pointer-events-none absolute inset-x-0 top-0 h-[2px]"></div>

            <div class="flex items-start gap-3 sm:gap-4">
              <div
                class="ct-chip flex h-12 w-12 shrink-0 items-center justify-center rounded-xl transition duration-300 group-hover:-rotate-6 group-hover:scale-110 sm:h-14 sm:w-14 sm:rounded-2xl"
              >
                <svg
                  class="h-6 w-6 sm:h-7 sm:w-7"
                  xmlns="http://www.w3.org/2000/svg"
                  fill="none"
                  viewBox="0 0 24 24"
                  stroke-width="1.7"
                  stroke="currentColor"
                >
                  <path
                    v-for="d in item.paths"
                    :key="d"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    :d="d"
                  />
                </svg>
              </div>

              <div class="min-w-0 flex-1">
                <h3 class="ct-muted text-[10px] font-bold uppercase tracking-[0.2em] sm:text-[11px] sm:tracking-[0.22em]">
                  {{ item.title }}
                </h3>
                <p v-if="item.value" class="ct-title mt-1 break-words text-base font-semibold sm:mt-1.5 sm:text-lg">
                  {{ item.value }}
                </p>
                <p
                  v-for="(line, li) in item.lines"
                  :key="li"
                  class="ct-title break-words text-base font-semibold sm:text-lg"
                  :class="li === 0 && !item.value ? 'mt-1 sm:mt-1.5' : 'mt-0.5'"
                >
                  {{ line }}
                </p>
                <p v-if="item.note" class="ct-muted mt-1.5 flex items-center gap-1.5 text-[11px] sm:text-xs">
                  <span class="ct-dot h-1 w-1 shrink-0 rounded-full"></span>
                  {{ item.note }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- Info Note -->
        <div
          class="ct-note ct-fade relative mt-6 flex gap-3 overflow-hidden rounded-2xl p-4 sm:mt-8 sm:gap-4 sm:p-6"
          style="animation-delay: 520ms"
        >
          <div class="ct-note-bar absolute inset-y-0 left-0 w-1"></div>
          <div class="ct-note-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-xl sm:h-10 sm:w-10">
            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
            </svg>
          </div>
          <p class="ct-note-text min-w-0 text-[13px] leading-relaxed sm:text-sm">
            <strong class="font-bold">Quick help:</strong>
            For any booking-related issue, please call us directly.
            Keep your booking code handy.
          </p>
        </div>

        <!-- CTA Banner -->
        <div
          class="ct-banner ct-fade relative mt-6 overflow-hidden rounded-2xl px-5 py-8 text-center sm:mt-8 sm:rounded-3xl sm:px-10 sm:py-12"
          style="animation-delay: 620ms"
        >
          <div class="ct-banner-orb pointer-events-none absolute -left-10 -top-10 h-40 w-40 rounded-full blur-2xl"></div>
          <div class="ct-banner-orb pointer-events-none absolute -bottom-12 -right-8 h-44 w-44 rounded-full blur-2xl"></div>

          <div class="relative">
            <p class="ct-banner-text mb-4 text-sm font-medium min-[425px]:text-base sm:mb-5 sm:text-lg">
              Or book directly:
            </p>
            <!-- Book a Slot → Home page er Available Time Slots section -->
            <a
              :href="slotsHref"
              @click.prevent="goToSlots"
              class="ct-btn group inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm font-extrabold tracking-wide transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0 active:scale-95 sm:gap-2.5 sm:px-7 sm:py-3.5"
            >
              Book a Slot
              <svg
                class="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1"
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
                stroke-width="2.5"
                stroke="currentColor"
              >
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
              </svg>
            </a>
          </div>
        </div>
      </div>
    </div>

    <!-- Public Footer -->
    <PublicFooter />
  </PublicLayout>
</template>

<style>
/* =========================================================
   CONTACT PAGE THEME TOKENS
   Light = default | Dark = html.dark OR system dark (html e .light na thakle)
   ========================================================= */
:root {
  --ct-title: #0f172a;
  --ct-text: #475569;
  --ct-muted: #64748b;
  --ct-accent: #2563eb;
  --ct-accent-grad: linear-gradient(90deg, #2563eb, #4f46e5);
  --ct-glow: rgb(59 130 246 / 0.16);
  --ct-pill-bg: rgb(37 99 235 / 0.08);
  --ct-pill-fg: #1d4ed8;
  --ct-pill-line: rgb(37 99 235 / 0.2);
  --ct-card-bg: rgb(255 255 255 / 0.85);
  --ct-card-line: rgb(226 232 240);
  --ct-card-hover-line: rgb(59 130 246 / 0.45);
  --ct-card-shadow: 0 10px 30px -18px rgb(15 23 42 / 0.25);
  --ct-card-hover-shadow: 0 22px 45px -20px rgb(37 99 235 / 0.4);
  --ct-chip-bg: linear-gradient(135deg, #2563eb, #4f46e5);
  --ct-chip-fg: #ffffff;
  --ct-chip-shadow: 0 10px 22px -8px rgb(37 99 235 / 0.55);
  --ct-note-bg: rgb(239 246 255 / 0.9);
  --ct-note-line: rgb(191 219 254);
  --ct-note-fg: #1e40af;
  --ct-note-icon-bg: rgb(37 99 235 / 0.12);
  --ct-banner-bg: linear-gradient(135deg, #2563eb, #4f46e5 60%, #4338ca);
  --ct-banner-line: transparent;
  --ct-banner-shadow: 0 25px 50px -20px rgb(37 99 235 / 0.6);
  --ct-banner-text: rgb(255 255 255 / 0.9);
  --ct-banner-orb: rgb(255 255 255 / 0.22);
  --ct-btn-bg: #ffffff;
  --ct-btn-fg: #1d4ed8;
  --ct-btn-shadow: 0 12px 25px -10px rgb(15 23 42 / 0.5);
}

:root.dark {
  --ct-title: #f2efe6;
  --ct-text: rgb(242 239 230 / 0.78);
  --ct-muted: rgb(242 239 230 / 0.5);
  --ct-accent: #f4c95d;
  --ct-accent-grad: linear-gradient(90deg, #f4c95d, #e6b23a);
  --ct-glow: rgb(244 201 93 / 0.1);
  --ct-pill-bg: rgb(244 201 93 / 0.1);
  --ct-pill-fg: #f4c95d;
  --ct-pill-line: rgb(244 201 93 / 0.25);
  --ct-card-bg: rgb(255 255 255 / 0.04);
  --ct-card-line: rgb(255 255 255 / 0.1);
  --ct-card-hover-line: rgb(244 201 93 / 0.45);
  --ct-card-shadow: 0 10px 30px -18px rgb(0 0 0 / 0.7);
  --ct-card-hover-shadow: 0 22px 50px -20px rgb(244 201 93 / 0.25);
  --ct-chip-bg: linear-gradient(135deg, #f4c95d, #e6b23a);
  --ct-chip-fg: #04170f;
  --ct-chip-shadow: 0 10px 22px -8px rgb(244 201 93 / 0.4);
  --ct-note-bg: rgb(244 201 93 / 0.07);
  --ct-note-line: rgb(244 201 93 / 0.25);
  --ct-note-fg: rgb(242 239 230 / 0.88);
  --ct-note-icon-bg: rgb(244 201 93 / 0.14);
  --ct-banner-bg: linear-gradient(135deg, #062a20, #0a3a2c 60%, #062a20);
  --ct-banner-line: rgb(244 201 93 / 0.3);
  --ct-banner-shadow: 0 25px 60px -25px rgb(0 0 0 / 0.8), 0 0 40px -15px rgb(244 201 93 / 0.2);
  --ct-banner-text: rgb(242 239 230 / 0.85);
  --ct-banner-orb: rgb(244 201 93 / 0.16);
  --ct-btn-bg: linear-gradient(to right, #f4c95d, #e6b23a);
  --ct-btn-fg: #04170f;
  --ct-btn-shadow: 0 12px 25px -10px rgb(244 201 93 / 0.5);
}

@media (prefers-color-scheme: dark) {
  :root:not(.light) {
    --ct-title: #f2efe6;
    --ct-text: rgb(242 239 230 / 0.78);
    --ct-muted: rgb(242 239 230 / 0.5);
    --ct-accent: #f4c95d;
    --ct-accent-grad: linear-gradient(90deg, #f4c95d, #e6b23a);
    --ct-glow: rgb(244 201 93 / 0.1);
    --ct-pill-bg: rgb(244 201 93 / 0.1);
    --ct-pill-fg: #f4c95d;
    --ct-pill-line: rgb(244 201 93 / 0.25);
    --ct-card-bg: rgb(255 255 255 / 0.04);
    --ct-card-line: rgb(255 255 255 / 0.1);
    --ct-card-hover-line: rgb(244 201 93 / 0.45);
    --ct-card-shadow: 0 10px 30px -18px rgb(0 0 0 / 0.7);
    --ct-card-hover-shadow: 0 22px 50px -20px rgb(244 201 93 / 0.25);
    --ct-chip-bg: linear-gradient(135deg, #f4c95d, #e6b23a);
    --ct-chip-fg: #04170f;
    --ct-chip-shadow: 0 10px 22px -8px rgb(244 201 93 / 0.4);
    --ct-note-bg: rgb(244 201 93 / 0.07);
    --ct-note-line: rgb(244 201 93 / 0.25);
    --ct-note-fg: rgb(242 239 230 / 0.88);
    --ct-note-icon-bg: rgb(244 201 93 / 0.14);
    --ct-banner-bg: linear-gradient(135deg, #062a20, #0a3a2c 60%, #062a20);
    --ct-banner-line: rgb(244 201 93 / 0.3);
    --ct-banner-shadow: 0 25px 60px -25px rgb(0 0 0 / 0.8), 0 0 40px -15px rgb(244 201 93 / 0.2);
    --ct-banner-text: rgb(242 239 230 / 0.85);
    --ct-banner-orb: rgb(244 201 93 / 0.16);
    --ct-btn-bg: linear-gradient(to right, #f4c95d, #e6b23a);
    --ct-btn-fg: #04170f;
    --ct-btn-shadow: 0 12px 25px -10px rgb(244 201 93 / 0.5);
  }
}

/* =========================================================
   CONTACT PAGE STYLES
   ========================================================= */
html .ct-title { color: var(--ct-title); }
html .ct-text { color: var(--ct-text); }
html .ct-muted { color: var(--ct-muted); }
html .ct-glow { background: var(--ct-glow); }

html .ct-grad-text {
  background-image: var(--ct-accent-grad);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

html .ct-rule { background: var(--ct-accent-grad); }
html .ct-dot { background: var(--ct-accent); }

html .ct-pill {
  background: var(--ct-pill-bg);
  color: var(--ct-pill-fg);
  box-shadow: inset 0 0 0 1px var(--ct-pill-line);
}

/* Cards */
html .ct-card {
  background: var(--ct-card-bg);
  border: 1px solid var(--ct-card-line);
  box-shadow: var(--ct-card-shadow);
  backdrop-filter: blur(10px);
  transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
}

html .ct-card:hover {
  transform: translateY(-4px);
  border-color: var(--ct-card-hover-line);
  box-shadow: var(--ct-card-hover-shadow);
}

html .ct-card-line {
  background: linear-gradient(90deg, transparent, var(--ct-accent), transparent);
  opacity: 0;
  transition: opacity 0.3s ease;
}

html .ct-card:hover .ct-card-line { opacity: 0.9; }

html .ct-chip {
  background: var(--ct-chip-bg);
  color: var(--ct-chip-fg);
  box-shadow: var(--ct-chip-shadow);
}

/* Note */
html .ct-note {
  background: var(--ct-note-bg);
  border: 1px solid var(--ct-note-line);
}

html .ct-note-bar { background: var(--ct-accent-grad); }
html .ct-note-text { color: var(--ct-note-fg); }

html .ct-note-icon {
  background: var(--ct-note-icon-bg);
  color: var(--ct-accent);
}

/* CTA banner */
html .ct-banner {
  background: var(--ct-banner-bg);
  border: 1px solid var(--ct-banner-line);
  box-shadow: var(--ct-banner-shadow);
}

html .ct-banner-orb { background: var(--ct-banner-orb); }
html .ct-banner-text { color: var(--ct-banner-text); }

html .ct-btn {
  background: var(--ct-btn-bg);
  color: var(--ct-btn-fg);
  box-shadow: var(--ct-btn-shadow);
}

html .ct-btn:hover { filter: brightness(1.05); }

/* Entrance animation */
@keyframes ct-fade-up {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: translateY(0); }
}

html .ct-fade {
  opacity: 0;
  animation: ct-fade-up 0.6s ease-out forwards;
}

/* Speed: mobile e backdrop-filter off (scroll smooth hoy), glow GPU te */
html .ct-glow { will-change: transform; }

@media (max-width: 767px) {
  html .ct-card { backdrop-filter: none; }
}

@media (prefers-reduced-motion: reduce) {
  html .ct-fade {
    animation: none;
    opacity: 1;
  }

  html .ct-card,
  html .ct-card-line {
    transition: none;
  }
}
</style>