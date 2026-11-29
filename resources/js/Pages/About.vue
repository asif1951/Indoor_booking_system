<script setup>
import { ref, computed, nextTick } from 'vue'
import { Link, Head, router, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PublicFooter from '@/Layouts/PublicFooter.vue'

/*
  Images:
    hero    -> backend (settings.hero_image), na thakle Unsplash fallback
    court   -> backend (settings.about_image), na thakle Unsplash fallback
    player  -> Unsplash
  Fallback gradient shows if image fails to load.
*/
const failed = ref({ hero: false, heroBackend: false, court: false, courtBackend: false, player: false, logo: false })

const HERO_FALLBACK = 'https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?q=70&w=1600&auto=format&fit=crop'
const courtImage = 'https://images.unsplash.com/photo-1613918431703-aa50889e3be9?q=70&w=1000&auto=format&fit=crop'
const playerImage = 'https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?q=70&w=600&auto=format&fit=crop'

// ---------- Website Settings (settings table theke) ----------
const page = usePage()

const settings = computed(() => {
  const p = page.props || {}
  return p.settings || p.siteSettings || p.site || p.websiteSettings || {}
})

// storage path -> public URL
const toStorageUrl = (raw) => {
  if (!raw) return ''
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
}

const siteName = computed(
  () => settings.value.site_name || settings.value.app_name || settings.value.name || 'IndoorSlot'
)

// ---------- MISSION & VISION (settings table theke) ----------
const DEFAULT_MISSION =
  'To promote an active and healthy lifestyle by providing easy access to quality indoor sports facilities.'
const DEFAULT_VISION =
  'To become the leading indoor sports booking platform, connecting sports lovers with the best facilities nationwide.'

const missionText = computed(() => (settings.value.mission || '').trim() || DEFAULT_MISSION)
const visionText = computed(() => (settings.value.vision || '').trim() || DEFAULT_VISION)

// ---------- LOGO ----------
const logoUrl = computed(() =>
  toStorageUrl(settings.value.logo || settings.value.site_logo || settings.value.logo_url || '')
)

const faviconType = computed(() => {
  const ext = (logoUrl.value.split('?')[0].split('.').pop() || '').toLowerCase()
  if (ext === 'svg') return 'image/svg+xml'
  if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
  if (ext === 'webp') return 'image/webp'
  if (ext === 'ico') return 'image/x-icon'
  return 'image/png'
})

// ---------- HERO IMAGE ----------
const backendHero = computed(() =>
  toStorageUrl(settings.value.hero_image || settings.value.hero_image_url || settings.value.hero || '')
)

// backend image thakle ar seta fail na korle seta, nahole Unsplash fallback
const heroImage = computed(() =>
  backendHero.value && !failed.value.heroBackend ? backendHero.value : HERO_FALLBACK
)

const onHeroError = () => {
  if (backendHero.value && !failed.value.heroBackend) {
    failed.value.heroBackend = true // fallback image e jabe
  } else {
    failed.value.hero = true // gradient dekhabe
  }
}

// ---------- ABOUT (COURT) IMAGE ----------
const backendCourt = computed(() => toStorageUrl(settings.value.about_image || ''))

// backend about_image thakle ar seta fail na korle seta, nahole Unsplash fallback
const courtSrc = computed(() =>
  backendCourt.value && !failed.value.courtBackend ? backendCourt.value : courtImage
)

const onCourtError = () => {
  if (backendCourt.value && !failed.value.courtBackend) {
    failed.value.courtBackend = true // fallback image e jabe
  } else {
    failed.value.court = true // gradient dekhabe
  }
}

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

const features = [
  {
    title: 'Instant Booking',
    text: 'Book your slot in seconds.',
    tint: 'blue',
    icon: 'M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z',
  },
  {
    title: 'Real-Time Availability',
    text: 'Check and choose from live slots.',
    tint: 'orange',
    icon: 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5M7.5 12.75h.008v.008H7.5v-.008zm4.5 0h.008v.008H12v-.008zm4.5 0h.008v.008H16.5v-.008zM7.5 16.5h.008v.008H7.5V16.5zm4.5 0h.008v.008H12V16.5z',
  },
  {
    title: 'Secure & Reliable',
    text: 'Your data and booking are always safe.',
    tint: 'blue',
    icon: 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
  },
  {
    title: 'Better Sports Experience',
    text: 'Play, relax and stay active!',
    tint: 'orange',
    icon: 'M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0',
  },
]
</script>

<template>
  <PublicLayout title="About — IndoorSlot">
    <!-- Browser tab icon (favicon) = settings table er logo -->
    <Head v-if="logoUrl">
      <link head-key="favicon" rel="icon" :type="faviconType" :href="logoUrl" />
      <link head-key="favicon-shortcut" rel="shortcut icon" :href="logoUrl" />
    </Head>

    <div class="overflow-x-hidden bg-white font-sans text-[#0B1B3A] dark:bg-slate-950 dark:text-slate-100">
      <!-- ============ HERO ============ -->
      <header class="relative overflow-hidden bg-[#0B1B3A]">
        <img
          v-if="!failed.hero"
          :key="heroImage"
          :src="heroImage"
          alt=""
          fetchpriority="high"
          decoding="async"
          class="absolute inset-0 h-full w-full object-cover object-right"
          @error="onHeroError"
        />
        <div
          v-else
          class="absolute inset-0 bg-[radial-gradient(ellipse_at_75%_40%,rgba(59,130,246,0.35),transparent_60%)]"
        ></div>
        <div class="absolute inset-0 bg-gradient-to-r from-[#0B1B3A] via-[#0B1B3A]/80 to-transparent"></div>

        <div class="relative mx-auto max-w-7xl px-4 pb-20 pt-10 min-[425px]:px-6 min-[425px]:pb-24 min-[425px]:pt-12 sm:px-10 sm:pb-32 sm:pt-20 min-[1440px]:max-w-[1360px]">
          <h1 class="text-4xl font-extrabold tracking-tight text-white min-[425px]:text-5xl md:text-6xl lg:text-7xl">
            About <span class="text-[#F7891B]">Us</span>
          </h1>
          <p class="mt-3 text-lg italic text-white min-[425px]:text-xl sm:mt-4 sm:text-2xl lg:text-3xl">Your Perfect Indoor Sports Partner</p>
          <div class="mt-5 h-1 w-20 rounded-full bg-[#F7891B] sm:mt-6 sm:h-1.5 sm:w-28"></div>
        </div>

        <svg
          class="absolute inset-x-0 bottom-0 block h-8 w-full min-[425px]:h-10 sm:h-16"
          viewBox="0 0 1440 80"
          preserveAspectRatio="none"
          aria-hidden="true"
        >
          <path d="M0 80V30C240 70 480 75 720 62C1000 47 1220 18 1440 0V80H0Z" fill="#ffffff" class="dark:fill-slate-950" />
        </svg>
      </header>

      <div class="mx-auto max-w-7xl space-y-12 px-4 py-10 min-[425px]:px-6 sm:space-y-16 sm:px-10 sm:py-14 min-[1440px]:max-w-[1360px]">
        <!-- ============ WELCOME ============ -->
        <section class="grid items-center gap-8 sm:gap-10 lg:grid-cols-2 lg:gap-16">
          <div class="relative mx-auto w-full max-w-xl lg:mx-0">
            <div class="absolute -left-2 top-3 h-full w-full -rotate-3 rounded-2xl bg-[#F7891B] sm:-left-4 sm:top-4 sm:rounded-3xl"></div>
            <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-800 to-emerald-600 shadow-xl dark:from-emerald-900 dark:to-emerald-800 sm:rounded-3xl">
              <img
                v-if="!failed.court"
                :key="courtSrc"
                :src="courtSrc"
                alt="Indoor badminton court"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover"
                @error="onCourtError"
              />
            </div>
          </div>

          <div>
            <div class="mb-3 h-0.5 w-12 bg-[#F7891B] sm:mb-4 sm:w-16"></div>
            <p class="text-base font-bold sm:text-lg">Welcome to <span class="text-[#F7891B]">IndoorSlot</span></p>
            <h2 class="mt-1 text-2xl font-extrabold leading-tight min-[425px]:text-[1.65rem] sm:text-3xl lg:text-4xl">
              Book Your Favourite Indoor Slot with Ease!
            </h2>
            <p class="mt-4 max-w-xl text-[15px] leading-7 text-slate-700 dark:text-slate-300 sm:mt-5 sm:text-lg sm:leading-8">
              <strong class="text-[#0B1B3A] dark:text-slate-100">IndoorSlot</strong> is a modern online platform to book indoor sports
              slots like Badminton, Table Tennis, and more. We aim to make your sports experience easier, more
              convenient, and more enjoyable — all in just a few clicks.
            </p>
            <a
              href="#why-choose-us"
              class="mt-6 inline-flex items-center gap-2 rounded-full bg-[#F7891B] px-6 py-2.5 text-sm font-bold text-white shadow-md transition hover:bg-[#e47a10] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#F7891B] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950 sm:mt-7 sm:px-7 sm:py-3"
            >
              Learn More
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12h15m0 0l-6-6m6 6l-6 6" />
              </svg>
            </a>
          </div>
        </section>

        <!-- ============ MISSION & VISION ============ -->
        <section class="grid gap-5 sm:gap-6 md:grid-cols-2">
          <article class="relative overflow-hidden rounded-2xl border border-orange-200 bg-gradient-to-r from-orange-50 to-orange-100/60 p-5 dark:border-orange-500/30 dark:from-orange-500/5 dark:to-orange-500/10 sm:p-7">
            <div class="absolute -bottom-12 -right-10 h-44 w-44 rounded-full bg-orange-200/60 dark:bg-orange-500/10"></div>
            <div class="absolute -right-2 top-6 h-24 w-24 rounded-full bg-orange-200/40 dark:bg-orange-500/10"></div>
            <div class="relative flex flex-col items-center gap-4 text-center min-[425px]:flex-row min-[425px]:text-left sm:gap-6">
              <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-[#0B1B3A] dark:bg-slate-800 sm:h-24 sm:w-24">
                <svg class="h-11 w-11 sm:h-14 sm:w-14" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                  <circle cx="30" cy="34" r="22" stroke="#fff" stroke-width="4" />
                  <circle cx="30" cy="34" r="13" stroke="#fff" stroke-width="4" />
                  <circle cx="30" cy="34" r="4.5" fill="#F7891B" />
                  <path d="M31 33L52 12" stroke="#F7891B" stroke-width="4" stroke-linecap="round" />
                  <path d="M44 10h10v10" stroke="#F7891B" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </div>
              <div class="min-w-0">
                <h3 class="text-xl font-extrabold sm:text-2xl">Our Mission</h3>
                <p class="mt-2 text-[15px] leading-7 text-slate-700 dark:text-slate-300 sm:text-base">
                  {{ missionText }}
                </p>
              </div>
            </div>
          </article>

          <article class="relative overflow-hidden rounded-2xl border border-blue-200 bg-gradient-to-r from-blue-50 to-blue-100/70 p-5 dark:border-blue-500/30 dark:from-blue-500/5 dark:to-blue-500/10 sm:p-7">
            <div class="absolute -bottom-12 -right-10 h-44 w-44 rounded-full bg-blue-200/60 dark:bg-blue-500/10"></div>
            <div class="absolute -right-2 top-6 h-24 w-24 rounded-full bg-blue-200/40 dark:bg-blue-500/10"></div>
            <div class="relative flex flex-col items-center gap-4 text-center min-[425px]:flex-row min-[425px]:text-left sm:gap-6">
              <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-[#0B1B3A] dark:bg-slate-800 sm:h-24 sm:w-24">
                <svg class="h-11 w-11 sm:h-14 sm:w-14" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                  <path d="M4 32C12 18 22 12 32 12s20 6 28 20c-8 14-18 20-28 20S12 46 4 32z" stroke="#fff" stroke-width="4" stroke-linejoin="round" />
                  <circle cx="32" cy="32" r="10" fill="#F7891B" />
                  <circle cx="32" cy="32" r="4" fill="#0B1B3A" />
                </svg>
              </div>
              <div class="min-w-0">
                <h3 class="text-xl font-extrabold sm:text-2xl">Our Vision</h3>
                <p class="mt-2 text-[15px] leading-7 text-slate-700 dark:text-slate-300 sm:text-base">
                  {{ visionText }}
                </p>
              </div>
            </div>
          </article>
        </section>

        <!-- ============ WHY CHOOSE US ============ -->
        <section id="why-choose-us" class="scroll-mt-24">
          <div class="mb-6 flex items-center justify-center gap-3 sm:mb-8 sm:gap-5">
            <span class="hidden h-0.5 w-16 bg-[#F7891B] sm:block"></span>
            <h2 class="text-center text-2xl font-extrabold sm:text-3xl lg:text-4xl">Why Choose Us?</h2>
            <span class="hidden h-0.5 w-16 bg-[#F7891B] sm:block"></span>
          </div>

          <div class="grid grid-cols-2 gap-y-8 sm:gap-y-10 lg:grid-cols-4 lg:gap-y-0">
            <article
              v-for="item in features"
              :key="item.title"
              class="px-2 text-center min-[425px]:px-4 sm:px-5 lg:border-l lg:border-slate-200 lg:first:border-l-0 dark:lg:border-slate-800"
            >
              <div
                class="mx-auto flex h-14 w-14 items-center justify-center rounded-full text-[#0B1B3A] dark:text-slate-100 sm:h-16 sm:w-16"
                :class="item.tint === 'blue'
                  ? 'bg-blue-100 dark:bg-blue-500/15'
                  : 'bg-orange-100 dark:bg-orange-500/15'"
              >
                <svg class="h-7 w-7 sm:h-8 sm:w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                </svg>
              </div>
              <h3 class="mt-3 text-[15px] font-extrabold leading-snug sm:mt-4 sm:text-lg">{{ item.title }}</h3>
              <p class="mx-auto mt-1 max-w-[14rem] text-[13px] leading-5 text-slate-700 dark:text-slate-300 sm:mt-1.5 sm:text-base sm:leading-normal">{{ item.text }}</p>
            </article>
          </div>
        </section>

        <!-- ============ CTA BANNER ============ -->
        <section class="relative overflow-hidden rounded-2xl bg-[#0B1B3A] shadow-lg dark:bg-slate-900 dark:shadow-slate-950/50">
          <img
            v-if="!failed.player"
            :src="playerImage"
            alt=""
            loading="lazy"
            decoding="async"
            class="pointer-events-none absolute bottom-0 left-0 hidden h-full w-56 object-cover object-left-bottom opacity-40 sm:block"
            @error="failed.player = true"
          />
          <div class="pointer-events-none absolute -right-6 top-0 h-full w-24 skew-x-[-20deg] bg-[#F7891B] md:w-40"></div>
          <div class="pointer-events-none absolute right-14 top-0 h-full w-3 skew-x-[-20deg] bg-white dark:bg-slate-950 md:right-24"></div>

          <div
            class="relative flex flex-col items-start justify-between gap-5 py-6 pl-5 pr-16 min-[425px]:pr-20 sm:flex-row sm:items-center sm:gap-6 sm:px-8 sm:py-8"
            :class="failed.player ? 'sm:pl-10' : 'sm:pl-64'"
          >
            <div>
              <h2 class="text-2xl font-extrabold text-white sm:text-3xl">Let's Play Together!</h2>
              <p class="mt-1 text-[15px] italic text-white/90 sm:text-lg">
                Book your slot today and be a part of our growing sports community.
              </p>
            </div>
            <!-- Book a Slot → Home page er Available Time Slots section -->
            <a
              :href="slotsHref"
              @click.prevent="goToSlots"
              class="inline-flex shrink-0 items-center gap-2 rounded-full bg-[#F7891B] px-7 py-3 text-sm font-bold text-white shadow-md transition hover:bg-[#e47a10] focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0B1B3A] sm:mr-24 sm:px-8 sm:py-3.5 md:mr-40"
            >
              Book a Slot
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12h15m0 0l-6-6m6 6l-6 6" />
              </svg>
            </a>
          </div>
        </section>
      </div>
    </div>

    <!-- ============ FOOTER (settings table teke) ============ -->
    <PublicFooter />
  </PublicLayout>
</template>