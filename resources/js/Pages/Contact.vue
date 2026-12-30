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

const siteName = computed(
  () => settings.value.site_name || settings.value.app_name || settings.value.name || 'Indoor Booking'
)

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

// Hero er daan pashe "Quick contact" card (Phone / Email / Address)
const quickRows = computed(() =>
  contacts.value
    .filter((c) => c.title !== 'Working Hours')
    .map((c) => {
      const text = c.value || c.lines[0] || ''
      return { title: c.title, text, paths: c.paths, href: linkFor(c, text) }
    })
    .filter((r) => r.text)
)
const todayHours = computed(() => (contacts.value.find((c) => c.title === 'Working Hours')?.lines || [])[0] || '')

// ---------- Hero image (settings), phone link, map ----------
const heroUrl = computed(() => {
  const raw = settings.value.hero_image || settings.value.hero_bg || ''
  if (!raw) return ''
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
})

const firstPhone = computed(() => {
  const list = parseJson(settings.value.contact_phones, [])
  const first = (Array.isArray(list) ? list : []).find((p) => p && p.number)
  const num = first ? first.number : settings.value.contact_phone || ''
  return String(num).replace(/[^\d+]/g, '')
})

const mapUrl = computed(() => {
  const u = String(page.props.footer?.map_embed || '') // map na thakle address theke ashe
  return /^https:\/\/(www\.google\.com\/maps|maps\.google\.com)\//.test(u) ? u : ''
})

// Phone -> tel:, Email -> mailto:
const linkFor = (item, text) => {
  if (item.title === 'Phone') {
    const num = String(text).split(':').pop().replace(/[^\d+]/g, '')
    return num ? 'tel:' + num : ''
  }
  if (item.title === 'Email' && text) return 'mailto:' + text
  return ''
}
</script>

<template>
  <PublicLayout :title="`Contact — ${siteName}`">

    <div class="ct-root ct-page">
      <!-- ================= HERO ================= -->
      <section class="ct-hero relative isolate overflow-hidden text-white">
        <img
          v-if="heroUrl"
          :src="heroUrl"
          alt=""
          decoding="async"
          fetchpriority="high"
          class="absolute inset-0 -z-30 h-full w-full object-cover object-center"
        />
        <div class="ct-hero-tint absolute inset-0 -z-20"></div>
        <div class="ct-hero-dots pointer-events-none absolute inset-0 -z-10"></div>

        <div class="mx-auto grid w-full grid-cols-1 items-center gap-8 px-4 py-14 min-[425px]:px-5 sm:px-6 sm:py-20 lg:grid-cols-[1.15fr_0.85fr] lg:gap-14 lg:px-[50px] lg:py-24">
          <!-- left: heading + CTA -->
          <div class="min-w-0">
            <p class="ct-rise inline-flex items-center gap-3 text-[11px] font-bold uppercase tracking-[0.22em] text-brand-light sm:text-xs">
              <span class="h-px w-8 bg-brand-light sm:w-10"></span>
              We're here to help
            </p>

            <h1 class="ct-rise ct-d1 ct-display mt-3 text-[2.1rem] font-extrabold uppercase min-[375px]:text-[2.4rem] sm:mt-4 sm:text-5xl lg:text-[3.4rem]">
              Get in <span class="text-brand-light">touch</span>
            </h1>

            <p class="ct-rise ct-d2 mt-4 max-w-xl text-sm leading-relaxed text-white/80 min-[425px]:text-[15px] sm:mt-5 sm:text-base">
              Questions about a booking, pricing or the venue? Call us or drop a message — we're happy to help.
            </p>

            <div class="ct-rise ct-d3 mt-7 flex flex-col gap-3 min-[480px]:flex-row min-[480px]:flex-wrap sm:mt-8 sm:gap-4">
              <a
                v-if="firstPhone"
                :href="'tel:' + firstPhone"
                class="ct-btn ct-btn-or inline-flex w-full items-center justify-center gap-2 rounded-full px-7 py-3 text-sm min-[480px]:w-auto sm:px-8 sm:py-3.5 sm:text-[15px]"
              >
                <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" /></svg>
                Call Now
              </a>
              <a
                :href="slotsHref"
                @click.prevent="goToSlots"
                class="ct-btn ct-btn-glass inline-flex w-full items-center justify-center gap-2 rounded-full px-7 py-3 text-sm min-[480px]:w-auto sm:px-8 sm:py-3.5 sm:text-[15px]"
              >
                Book a Slot
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
              </a>
            </div>
          </div>

          <!-- right: quick contact card -->
          <div v-if="quickRows.length" class="ct-rise ct-d2 ct-glass min-w-0 rounded-2xl p-5 sm:p-6">
            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-white/60">Quick contact</p>
            <ul class="mt-4 divide-y divide-white/10">
              <li v-for="r in quickRows" :key="r.title" class="py-3.5 first:pt-0 last:pb-0">
                <component :is="r.href ? 'a' : 'div'" :href="r.href || undefined" class="group flex items-start gap-3.5">
                  <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand/15 text-brand-light ring-1 ring-brand/30">
                    <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path v-for="(d, i) in r.paths" :key="i" stroke-linecap="round" stroke-linejoin="round" :d="d" />
                    </svg>
                  </span>
                  <span class="min-w-0">
                    <span class="block text-[11px] font-semibold uppercase tracking-wide text-white/55">{{ r.title }}</span>
                    <span class="mt-0.5 block text-[15px] font-semibold leading-snug text-white [overflow-wrap:anywhere] group-hover:text-brand-light">{{ r.text }}</span>
                  </span>
                </component>
              </li>
            </ul>
            <p v-if="todayHours" class="mt-4 flex items-center gap-2 rounded-lg bg-white/10 px-3.5 py-2.5 text-xs font-medium text-white/80">
              <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span>
              Open: {{ todayHours }}
            </p>
          </div>
        </div>
        <div class="ct-hero-edge"></div>
      </section>

      <!-- ================= CONTACT CARDS ================= -->
      <section class="mx-auto w-full px-4 py-10 min-[425px]:px-5 sm:px-6 lg:px-[50px] sm:py-16">
        <div v-reveal:zoom class="mb-6 sm:mb-9">
          <p class="ct-or-text text-xs font-bold uppercase tracking-[0.2em]">Reach us</p>
          <h2 class="ct-display mt-2 text-3xl font-black uppercase sm:text-5xl">Contact details</h2>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5">
          <div
            v-for="(item, i) in contacts"
            :key="item.title"
            v-reveal:zoom="(i % 2) * 100"
            class="ct-card group relative min-w-0 rounded-md p-4 min-[375px]:p-5 sm:p-7"
          >
            <div class="flex items-start gap-3 min-[375px]:gap-4">
              <div class="ct-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-md min-[375px]:h-12 min-[375px]:w-12 sm:h-14 sm:w-14">
                <svg class="h-6 w-6 sm:h-7 sm:w-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                  <path v-for="d in item.paths" :key="d" stroke-linecap="round" stroke-linejoin="round" :d="d" />
                </svg>
              </div>

              <div class="min-w-0 flex-1">
                <h3 class="ct-or-text text-[11px] font-bold uppercase tracking-[0.2em]">{{ item.title }}</h3>

                <template v-if="item.value">
                  <a v-if="linkFor(item, item.value)" :href="linkFor(item, item.value)" class="ct-link mt-1.5 block text-base font-bold [overflow-wrap:anywhere] min-[425px]:text-lg sm:text-xl">{{ item.value }}</a>
                  <p v-else class="mt-1.5 text-base font-bold [overflow-wrap:anywhere] min-[425px]:text-lg sm:text-xl">{{ item.value }}</p>
                </template>

                <template v-for="(line, li) in item.lines" :key="li">
                  <a v-if="linkFor(item, line)" :href="linkFor(item, line)" class="ct-link block text-base font-bold [overflow-wrap:anywhere] min-[425px]:text-lg sm:text-xl" :class="li === 0 && !item.value ? 'mt-1.5' : 'mt-0.5'">{{ line }}</a>
                  <p v-else class="text-sm font-bold [overflow-wrap:anywhere] min-[375px]:text-base sm:text-lg" :class="li === 0 && !item.value ? 'mt-1.5' : 'mt-0.5'">{{ line }}</p>
                </template>

                <p v-if="item.note" class="ct-muted mt-2 text-xs">{{ item.note }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- Quick help -->
        <div class="ct-note mt-5 flex gap-3 rounded-md p-4 sm:mt-6 sm:gap-4 sm:p-6">
          <div class="ct-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-md">
            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" /></svg>
          </div>
          <p class="min-w-0 text-[13px] leading-relaxed sm:text-sm">
            <strong class="font-extrabold">Quick help:</strong>
            For any booking-related issue, please call us directly. Keep your booking code handy.
          </p>
        </div>

        <!-- Map (settings -> map_embed) -->
        <div v-if="mapUrl" v-reveal:zoom class="ct-card mt-5 overflow-hidden rounded-md sm:mt-6">
          <iframe
            :src="mapUrl"
            title="Location map"
            class="block h-64 w-full border-0 sm:h-80"
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
            allowfullscreen
          ></iframe>
        </div>
      </section>

      <!-- ================= CTA ================= -->
      <section class="ct-cta relative isolate overflow-hidden text-white">
        <svg class="pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/10" viewBox="0 0 1200 300" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <line x1="600" y1="0" x2="600" y2="300" />
          <circle cx="600" cy="150" r="90" />
        </svg>
        <div v-reveal:zoom class="mx-auto flex w-full flex-col items-start gap-6 px-4 py-12 min-[425px]:px-5 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-[50px] sm:py-16">
          <div>
            <h2 class="ct-display text-2xl font-black uppercase min-[425px]:text-3xl sm:text-4xl lg:text-5xl">Ready to <span class="text-brand-light">play?</span></h2>
            <p class="mt-3 max-w-md text-sm leading-relaxed text-white/75 sm:text-base">Pick a time and book instantly. Your slot is confirmed in seconds.</p>
          </div>
          <a
            :href="slotsHref"
            @click.prevent="goToSlots"
            class="ct-btn ct-btn-or group inline-flex w-full shrink-0 items-center justify-center gap-2 rounded-full px-8 py-3.5 text-[15px] sm:w-auto"
          >
            Book a Slot
            <svg class="h-5 w-5 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
          </a>
        </div>
      </section>
    </div>

    <!-- Public Footer -->
    <PublicFooter />
  </PublicLayout>
</template>

<style>
/* Contact page — home page er same palette (navy + orange) */
:root {
  color-scheme: light;
  --ct-bg: 245 247 250;
  --ct-court: 15 35 82;
  --ct-t: 11 22 52;
  --ct-card: 255 255 255;
  --ct-line: 11 22 52;
  --ct-or: var(--brand);
  --ct-or-text: var(--brand-text);
}
:root.dark {
  color-scheme: dark;
  --ct-bg: 9 16 38;
  --ct-court: 15 30 70;
  --ct-t: 236 241 255;
  --ct-card: 18 31 72;
  --ct-line: 236 241 255;
  --ct-or: var(--brand);
  --ct-or-text: var(--brand-light);
}
@media (prefers-color-scheme: dark) {
  :root:not(.light) {
    color-scheme: dark;
    --ct-bg: 9 16 38;
    --ct-court: 15 30 70;
    --ct-t: 236 241 255;
    --ct-card: 18 31 72;
    --ct-line: 236 241 255;
    --ct-or: var(--brand);
    --ct-or-text: var(--brand-light);
  }
}

.ct-root { font-family: 'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif; overflow-x: hidden; }
.ct-display { font-family: 'Big Shoulders Display', 'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif; line-height: 0.95; letter-spacing: 0.005em; }
.ct-page { background: rgb(var(--ct-bg)); color: rgb(var(--ct-t)); }
.ct-or-text { color: rgb(var(--ct-or-text)); }
.ct-muted { color: rgb(var(--ct-t) / 0.6); }

.ct-hero { background: rgb(15 35 82); }
.ct-hero-tint { background: linear-gradient(100deg, rgb(20 46 118 / 0.86) 0%, rgb(15 35 82 / 0.62) 60%, rgb(15 35 82 / 0.4) 100%); }
:root.dark .ct-hero-tint { background: linear-gradient(100deg, rgb(9 20 56 / 0.9) 0%, rgb(14 34 92 / 0.7) 60%, rgb(14 34 92 / 0.5) 100%); }
.ct-hero-edge { position: absolute; left: 0; right: 0; bottom: 0; height: 6px; background: linear-gradient(90deg, rgb(var(--brand) / 0.2), rgb(var(--brand)), rgb(var(--brand) / 0.9)); }
.ct-hero-dots { background-image: radial-gradient(rgb(255 255 255 / 0.1) 1px, transparent 1px); background-size: 26px 26px; -webkit-mask-image: linear-gradient(to bottom, #000 0%, transparent 85%); mask-image: linear-gradient(to bottom, #000 0%, transparent 85%); }
.ct-glass { background: rgb(255 255 255 / 0.08); border: 1px solid rgb(255 255 255 / 0.2); -webkit-backdrop-filter: blur(14px); backdrop-filter: blur(14px); box-shadow: 0 24px 60px -28px rgb(0 0 0 / 0.6); }
.ct-blob { background: radial-gradient(circle, rgb(var(--brand) / 0.35), transparent 70%); animation: ct-drift 9s ease-in-out infinite alternate; }
.ct-blob-b { background: radial-gradient(circle, rgb(120 170 255 / 0.3), transparent 70%); animation-duration: 12s; animation-delay: -4s; }
@keyframes ct-drift { from { transform: translate3d(0, 0, 0) scale(1); } to { transform: translate3d(24px, -18px, 0) scale(1.12); } }

.ct-card {
  background: rgb(var(--ct-card));
  border: 1px solid rgb(var(--ct-line) / 0.12);
  border-top: 4px solid rgb(var(--ct-or));
  box-shadow: 0 10px 30px -18px rgb(11 22 52 / 0.35);
  transition: transform 0.25s ease, box-shadow 0.25s ease;
}
.ct-card:hover { transform: translateY(-3px); box-shadow: 0 18px 36px -16px rgb(11 22 52 / 0.45); }
.ct-icon { color: rgb(var(--ct-or-text)); border: 2px solid rgb(var(--ct-or)); transition: background-color 0.25s ease, color 0.25s ease, transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); }
.ct-card:hover .ct-icon { background: rgb(var(--ct-or)); color: #fff; transform: rotate(-6deg) scale(1.06); }
.ct-link { color: inherit; text-decoration: none; transition: color 0.2s ease; }
.ct-link:hover { color: rgb(var(--ct-or-text)); }

.ct-note { background: rgb(var(--ct-or) / 0.12); border-left: 4px solid rgb(var(--ct-or)); }

.ct-cta { background: rgb(var(--ct-court)); }

.ct-btn { font-weight: 800; transition: transform 0.15s ease, background-color 0.2s ease, color 0.2s ease; }
.ct-btn:hover { transform: translateY(-2px); }
.ct-btn:active { transform: translateY(0); }
.ct-btn:focus-visible { outline: 3px solid rgb(var(--ct-or)); outline-offset: 3px; }
.ct-btn-or { background: rgb(var(--ct-or)); color: #fff; }
.ct-btn-or:hover { background: rgb(var(--brand-hover)); }
.ct-btn-glass { border: 2px solid rgb(255 255 255 / 0.55); color: #fff; background: rgb(255 255 255 / 0.12); -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); }
.ct-btn-glass:hover { background: #fff; color: #0B1634; }

@keyframes ct-rise { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }
.ct-rise { animation: ct-rise 0.7s cubic-bezier(0.2, 0.7, 0.2, 1) both; }
.ct-d1 { animation-delay: 0.08s; }
.ct-d2 { animation-delay: 0.2s; }
.ct-d3 { animation-delay: 0.32s; }

@media (prefers-reduced-motion: reduce) {
  .ct-rise, .ct-blob { animation: none !important; }
  .ct-card, .ct-btn, .ct-icon { transition: none !important; }
}
</style>
