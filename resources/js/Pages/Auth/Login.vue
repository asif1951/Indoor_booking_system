<script setup>
import { computed, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'

defineProps({
  canResetPassword: { type: Boolean },
  status: { type: String },
})

const form = useForm({
  email: '',
  password: '',
  remember: false,
})

const showPassword = ref(false)

const submit = () => {
  form.post(route('login'), {
    onFinish: () => form.reset('password'),
  })
}

// ---------- BACKEND SETTINGS (settings table) ----------
const page = usePage()

const settings = computed(() => {
  const p = page.props || {}
  return p.settings || p.siteSettings || p.site || p.websiteSettings || {}
})

const parseJson = (val, fallback) => {
  if (val === null || val === undefined || val === '') return fallback
  if (typeof val !== 'string') return val
  try {
    return JSON.parse(val) ?? fallback
  } catch (e) {
    return fallback
  }
}

const toUrl = (raw) => {
  if (!raw) return ''
  const str = String(raw)
  if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
  return '/storage/' + str.replace(/^storage\//, '')
}

const siteName = computed(
  () => settings.value.site_name || settings.value.app_name || settings.value.name || 'Indoor Booking'
)

const logoUrl = computed(() =>
  toUrl(settings.value.logo || settings.value.site_logo || settings.value.logo_url)
)

const heroUrl = computed(() =>
  toUrl(settings.value.hero_image || settings.value.hero_bg || settings.value.hero_background)
)

const faviconType = computed(() => {
  const ext = (logoUrl.value.split('?')[0].split('.').pop() || '').toLowerCase()
  if (ext === 'svg') return 'image/svg+xml'
  if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
  if (ext === 'webp') return 'image/webp'
  if (ext === 'ico') return 'image/x-icon'
  return 'image/png'
})

const phones = computed(() => {
  const list = parseJson(settings.value.contact_phones, [])
  const nums = (Array.isArray(list) ? list : []).filter((p) => p && p.number).map((p) => String(p.number))
  if (nums.length) return nums
  return settings.value.contact_phone ? [String(settings.value.contact_phone)] : []
})

const email = computed(() => settings.value.contact_email || '')
const address = computed(() => settings.value.address || '')

const logoFailed = ref(false)
const heroFailed = ref(false)

// hero image thakle ar load fail na hole true
const hasHero = computed(() => !!heroUrl.value && !heroFailed.value)
</script>

<template>
  <Head :title="`Log in — ${siteName}`">
    <template v-if="logoUrl">
      <link head-key="favicon" rel="icon" :type="faviconType" :href="logoUrl" />
      <link head-key="favicon-shortcut" rel="shortcut icon" :href="logoUrl" />
    </template>
    <link v-if="heroUrl" head-key="hero-preload" rel="preload" as="image" :href="heroUrl" fetchpriority="high" />
  </Head>

  <div class="lg-page relative isolate flex min-h-screen flex-col items-center justify-center overflow-hidden bg-[#070E24] px-4 pb-4 pt-[4.25rem] sm:px-6 sm:py-16">
    <!-- ============ BACKGROUND ============ -->
    <img
      v-if="hasHero"
      :src="heroUrl"
      alt=""
      fetchpriority="high"
      loading="eager"
      decoding="async"
      class="absolute inset-0 -z-30 h-full w-full object-cover"
      @error="heroFailed = true"
    />
    <div class="absolute inset-0 -z-20" :class="hasHero ? 'lg-mesh-img' : 'lg-mesh'"></div>
    <div class="lg-grid pointer-events-none absolute inset-0 -z-10"></div>

    <div class="lg-blob lg-blob-a pointer-events-none absolute -left-24 top-10 -z-10 h-64 w-64 rounded-full sm:-left-32 sm:h-96 sm:w-96"></div>
    <div class="lg-blob lg-blob-b lg-blob-blue pointer-events-none absolute -right-20 bottom-0 -z-10 h-72 w-72 rounded-full sm:-right-28 sm:h-[26rem] sm:w-[26rem]"></div>

    <!-- Court lines -->
    <svg
      class="lg-court pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/[0.35]"
      viewBox="0 0 1200 700"
      preserveAspectRatio="xMidYMid slice"
      fill="none"
      stroke="currentColor"
      stroke-width="3"
      aria-hidden="true"
    >
      <rect x="40" y="40" width="1120" height="620" rx="6" />
      <line x1="600" y1="40" x2="600" y2="660" />
      <circle cx="600" cy="350" r="110" />
      <circle cx="600" cy="350" r="6" fill="currentColor" />
      <path d="M40 220 H190 a130 130 0 0 1 0 260 H40" />
      <path d="M1160 220 H1010 a130 130 0 0 0 0 260 H1160" />
    </svg>

    <!-- Floating ball -->
    <div class="lg-ball pointer-events-none absolute right-[8%] top-[12%] -z-10 hidden sm:block" aria-hidden="true">
      <svg class="h-16 w-16" viewBox="0 0 100 100">
        <circle cx="50" cy="50" r="46" fill="#ffffff" stroke="#0B1634" stroke-width="4" />
        <polygon points="50,30 68,43 61,64 39,64 32,43" fill="#0B1634" />
        <path d="M50 30V8M68 43l22-8M61 64l14 18M39 64L25 82M32 43L10 35" stroke="#0B1634" stroke-width="4" fill="none" stroke-linecap="round" />
      </svg>
    </div>
    <div class="lg-ball lg-ball-b pointer-events-none absolute bottom-[14%] left-[7%] -z-10 hidden sm:block" aria-hidden="true">
      <div class="h-10 w-10 rounded-full bg-gradient-to-br from-[#FFB27A] to-[#FF6B1A] opacity-80"></div>
    </div>

    <!-- Back link -->
    <Link
      :href="route('home')"
      class="lg-back absolute left-4 top-5 z-10 inline-flex items-center gap-2 rounded-full border border-white/15 bg-black/30 px-4 py-2 text-xs font-bold text-white/90 transition hover:bg-white/15 hover:text-white sm:left-8 sm:top-7"
    >
      <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
      </svg>
      Back to site
    </Link>

    <!-- ============ CARD ============ -->
    <div class="lg-rise relative w-full max-w-[26rem]">
      <!-- Logo badge -->
      <div class="relative z-10 mx-auto -mb-8 flex h-16 w-16 items-center justify-center sm:-mb-10 sm:h-20 sm:w-20">
        <span class="lg-halo absolute inset-0 rounded-full"></span>
        <span
          v-if="logoUrl && !logoFailed"
          class="relative flex h-16 w-16 items-center justify-center overflow-hidden rounded-full bg-white p-2 shadow-2xl shadow-black/40 ring-4 ring-[#FF6B1A] sm:h-20 sm:w-20 sm:p-2.5"
        >
          <img :src="logoUrl" :alt="siteName" decoding="async" class="h-full w-full object-contain" @error="logoFailed = true" />
        </span>
        <span
          v-else
          class="relative flex h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-[#FF8A46] to-[#FF6B1A] text-2xl font-black text-[#0B1634] shadow-2xl shadow-black/40 ring-4 ring-white/80 sm:h-20 sm:w-20 sm:text-3xl"
        >
          {{ siteName.charAt(0).toUpperCase() }}
        </span>
      </div>

      <div class="lg-card rounded-3xl px-5 pb-5 pt-12 min-[400px]:px-6 sm:rounded-[1.75rem] sm:px-9 sm:pb-8 sm:pt-14">
        <div class="text-center">
          <p class="text-[10px] font-extrabold uppercase tracking-[0.24em] text-[#C43E00] sm:text-[11px] sm:tracking-[0.28em] dark:text-[#FF8A46]">
            {{ siteName }}
          </p>
          <h1 class="lg-title mt-1 text-[1.4rem] font-black tracking-tight min-[400px]:text-[1.6rem] sm:mt-2 sm:text-[2rem]">Welcome back</h1>
          <p class="lg-sub mt-1 text-[13px] sm:mt-1.5 sm:text-sm">Log in to continue to your dashboard.</p>
        </div>

        <div
          v-if="status"
          class="mt-4 flex items-start gap-2.5 rounded-xl border border-emerald-300/60 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 sm:mt-6 dark:border-emerald-400/30 dark:bg-emerald-500/10 dark:text-emerald-300"
        >
          <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          {{ status }}
        </div>

        <form class="mt-5 space-y-3 sm:mt-7 sm:space-y-4" @submit.prevent="submit">
          <!-- Email -->
          <div>
            <div class="lg-fl" :class="{ 'lg-fl-err': form.errors.email }">
              <svg class="lg-ico" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
              </svg>
              <input
                id="email"
                v-model="form.email"
                type="email"
                required
                autofocus
                autocomplete="username"
                placeholder=" "
              />
              <label for="email">Email address</label>
            </div>
            <p v-if="form.errors.email" class="mt-1.5 px-1 text-xs font-semibold text-red-500">{{ form.errors.email }}</p>
          </div>

          <!-- Password -->
          <div>
            <div class="lg-fl" :class="{ 'lg-fl-err': form.errors.password }">
              <svg class="lg-ico" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
              </svg>
              <input
                id="password"
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                placeholder=" "
                style="padding-right: 3rem"
              />
              <label for="password">Password</label>
              <button
                type="button"
                class="lg-eye"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                @click="showPassword = !showPassword"
              >
                <svg v-if="!showPassword" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                </svg>
              </button>
            </div>
            <p v-if="form.errors.password" class="mt-1.5 px-1 text-xs font-semibold text-red-500">{{ form.errors.password }}</p>
          </div>

          <!-- Remember + Forgot -->
          <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5 sm:gap-3 sm:pt-1">
            <label class="flex cursor-pointer select-none items-center gap-2.5">
              <input
                v-model="form.remember"
                type="checkbox"
                name="remember"
                class="h-5 w-5 rounded border-slate-300 text-[#FF6B1A] sm:h-4 sm:w-4 focus:ring-[#FF6B1A] dark:border-slate-500 dark:bg-slate-800"
              />
              <span class="lg-sub text-sm font-semibold">Remember me</span>
            </label>

            <Link
              v-if="canResetPassword"
              :href="route('password.request')"
              class="text-sm font-bold text-[#C43E00] transition hover:underline dark:text-[#FF8A46]"
            >
              Forgot password?
            </Link>
          </div>

          <!-- Submit -->
          <button
            type="submit"
            :disabled="form.processing"
            class="lg-btn group relative mt-1 flex w-full items-center justify-center gap-2 overflow-hidden rounded-2xl px-6 py-3.5 text-sm font-extrabold tracking-wide disabled:cursor-not-allowed disabled:opacity-70 sm:mt-2 sm:py-4"
          >
            <span class="lg-shine pointer-events-none absolute inset-y-0 -left-1/3 w-1/3"></span>
            <svg v-if="form.processing" class="relative h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
            </svg>
            <span class="relative">{{ form.processing ? 'Signing in…' : 'Log in' }}</span>
            <svg v-if="!form.processing" class="relative h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
            </svg>
          </button>
        </form>
      </div>

      <!-- Contact chips (settings theke) -->
      <div v-if="phones.length || email || address" class="lg-rise-2 mt-4 flex flex-wrap items-center justify-center gap-2 sm:mt-6 sm:gap-2.5">
        <span v-if="phones.length" class="lg-chip">
          <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
          </svg>
          {{ phones.join(' · ') }}
        </span>
        <span v-if="email" class="lg-chip">
          <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
          </svg>
          {{ email }}
        </span>
        <span v-if="address" class="lg-chip">
          <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
          </svg>
          {{ address }}
        </span>
      </div>
    </div>
  </div>
</template>

<style>
.lg-page {
  font-family: ui-sans-serif, system-ui, 'Segoe UI', Roboto, sans-serif;
  min-height: 100vh;
  min-height: 100dvh;
  -webkit-text-size-adjust: 100%;
}

/* ---------- Background ---------- */
/* Hero image na thakle: solid gradient */
.lg-mesh {
  background:
    radial-gradient(60% 50% at 15% 10%, rgb(29 63 143 / 0.75), transparent 70%),
    radial-gradient(55% 55% at 90% 90%, rgb(255 107 26 / 0.22), transparent 70%),
    linear-gradient(160deg, #0B1634 0%, #0E1D4A 55%, #070E24 100%);
}
/* Hero image thakle: aro halka overlay, image japsha dekha jay, court design o dekha jay */
.lg-mesh-img {
  background:
    radial-gradient(60% 50% at 15% 10%, rgb(29 63 143 / 0.2), transparent 70%),
    radial-gradient(55% 55% at 90% 90%, rgb(255 107 26 / 0.1), transparent 70%),
    linear-gradient(160deg, rgb(11 22 52 / 0.3) 0%, rgb(14 29 74 / 0.22) 55%, rgb(7 14 36 / 0.4) 100%);
}
.lg-grid {
  background-image: radial-gradient(rgb(255 255 255 / 0.18) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(ellipse at center, #000 20%, transparent 75%);
  -webkit-mask-image: radial-gradient(ellipse at center, #000 20%, transparent 75%);
}

/* Blob: blur er bodole radial-gradient (onek fast) */
.lg-blob {
  background: radial-gradient(circle, rgb(255 107 26 / 0.45), transparent 70%);
  will-change: transform;
  animation: lg-drift 10s ease-in-out infinite alternate;
}
.lg-blob-blue { background: radial-gradient(circle, rgb(59 130 246 / 0.45), transparent 70%); }
.lg-blob-b { animation-duration: 13s; animation-delay: -4s; }

@keyframes lg-drift {
  from { transform: translate3d(0, 0, 0) scale(1); }
  to   { transform: translate3d(60px, -45px, 0) scale(1.2); }
}

@keyframes lg-ball-float {
  0%   { transform: translate3d(0, 0, 0) rotate(0deg); }
  50%  { transform: translate3d(0, 22px, 0) rotate(180deg); }
  100% { transform: translate3d(0, 0, 0) rotate(360deg); }
}
.lg-ball { will-change: transform; animation: lg-ball-float 7s ease-in-out infinite; opacity: 0.9; }
.lg-ball-b { animation-duration: 9s; animation-delay: -3s; }

@keyframes lg-court-breathe { 0%, 100% { opacity: 0.75; } 50% { opacity: 1; } }
.lg-court { animation: lg-court-breathe 6s ease-in-out infinite; }

/* ---------- Card ---------- */
.lg-card {
  background: rgb(255 255 255 / 0.96);
  color: #0B1634;
  border: 1px solid rgb(255 255 255 / 0.6);
  box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.65), 0 0 0 1px rgb(11 22 52 / 0.04);
}
:root.dark .lg-card {
  background: rgb(18 31 72 / 0.88);
  color: #ECF1FF;
  border-color: rgb(255 255 255 / 0.12);
  box-shadow: 0 40px 80px -30px rgb(0 0 0 / 0.85), inset 0 1px 0 rgb(255 255 255 / 0.08);
}
.lg-title { color: #0B1634; }
.lg-sub { color: rgb(11 22 52 / 0.62); }
:root.dark .lg-title { color: #ffffff; }
:root.dark .lg-sub { color: rgb(236 241 255 / 0.65); }

.lg-halo {
  background: radial-gradient(circle, rgb(255 107 26 / 0.55), transparent 70%);
  transform: scale(1.5);
  animation: lg-halo 3s ease-in-out infinite;
}
@keyframes lg-halo { 0%, 100% { opacity: 0.6; } 50% { opacity: 1; } }

/* ---------- Floating label inputs ---------- */
.lg-fl { position: relative; border-radius: 1rem; transition: box-shadow 0.2s ease; }
.lg-fl:focus-within { box-shadow: 0 0 0 4px rgb(255 107 26 / 0.22); }
.lg-fl-err { box-shadow: 0 0 0 2px rgb(239 68 68 / 0.55); }

.lg-fl input {
  width: 100%;
  border-radius: 1rem;
  padding: 1.6rem 1rem 0.6rem 3rem;
  font-size: 0.92rem;
  font-weight: 600;
  background: rgb(11 22 52 / 0.05);
  border: 1.5px solid rgb(11 22 52 / 0.12);
  color: #0B1634;
  outline: none;
  transition: border-color 0.2s ease, background-color 0.2s ease;
}
.lg-fl input:focus { border-color: #FF6B1A; background: #fff; }

.lg-fl label {
  position: absolute;
  left: 3rem;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.9rem;
  font-weight: 600;
  color: rgb(11 22 52 / 0.5);
  pointer-events: none;
  transition: top 0.18s ease, font-size 0.18s ease, color 0.18s ease, transform 0.18s ease;
}
.lg-fl input:focus + label,
.lg-fl input:not(:placeholder-shown) + label {
  top: 0.8rem;
  transform: none;
  font-size: 0.66rem;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  font-weight: 800;
  color: #C43E00;
}

.lg-ico {
  position: absolute;
  left: 1rem;
  top: 50%;
  width: 1.25rem;
  height: 1.25rem;
  transform: translateY(-50%);
  color: rgb(11 22 52 / 0.4);
  pointer-events: none;
  transition: color 0.2s ease;
}
.lg-fl:focus-within .lg-ico { color: #FF6B1A; }

.lg-eye {
  position: absolute;
  right: 0.6rem;
  top: 50%;
  transform: translateY(-50%);
  display: flex;
  height: 2.2rem;
  width: 2.2rem;
  align-items: center;
  justify-content: center;
  border-radius: 0.65rem;
  color: rgb(11 22 52 / 0.45);
  transition: background-color 0.2s ease, color 0.2s ease;
}
.lg-eye:hover { background: rgb(11 22 52 / 0.08); color: #0B1634; }

:root.dark .lg-fl input {
  background: rgb(255 255 255 / 0.06);
  border-color: rgb(255 255 255 / 0.14);
  color: #ffffff;
}
:root.dark .lg-fl input:focus { background: rgb(255 255 255 / 0.1); border-color: #FF6B1A; }
:root.dark .lg-fl label { color: rgb(236 241 255 / 0.55); }
:root.dark .lg-fl input:focus + label,
:root.dark .lg-fl input:not(:placeholder-shown) + label { color: #FF8A46; }
:root.dark .lg-ico { color: rgb(236 241 255 / 0.45); }
:root.dark .lg-eye { color: rgb(236 241 255 / 0.55); }
:root.dark .lg-eye:hover { background: rgb(255 255 255 / 0.1); color: #fff; }

/* ---------- Button ---------- */
.lg-btn {
  background: linear-gradient(135deg, #FF8A46 0%, #FF6B1A 55%, #F25A0A 100%);
  color: #0B1634;
  box-shadow: 0 18px 32px -14px rgb(255 107 26 / 0.85);
  transition: transform 0.15s ease, box-shadow 0.2s ease, filter 0.2s ease;
}
.lg-btn:hover:not(:disabled) { transform: translateY(-2px); filter: brightness(1.06); box-shadow: 0 22px 38px -14px rgb(255 107 26 / 0.95); }
.lg-btn:active:not(:disabled) { transform: translateY(0); }
.lg-btn:focus-visible { outline: 3px solid rgb(255 255 255 / 0.8); outline-offset: 3px; }

/* Shine: left er bodole transform (layout lagbe na) */
.lg-shine {
  background: linear-gradient(100deg, transparent, rgb(255 255 255 / 0.55), transparent);
  transform: translate3d(0, 0, 0) skewX(-20deg);
  will-change: transform;
  animation: lg-shine 3.4s ease-in-out infinite;
}
@keyframes lg-shine {
  0%, 55% { transform: translate3d(0, 0, 0) skewX(-20deg); }
  100%    { transform: translate3d(520%, 0, 0) skewX(-20deg); }
}

/* ---------- Chips ---------- */
.lg-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  max-width: 100%;
  min-width: 0;
  text-align: center;
  overflow-wrap: anywhere;
  padding: 0.45rem 0.85rem;
  border-radius: 9999px;
  font-size: 0.72rem;
  font-weight: 700;
  color: rgb(255 255 255 / 0.9);
  background: rgb(0 0 0 / 0.35);
  border: 1px solid rgb(255 255 255 / 0.14);
}

/* ---------- Responsive ---------- */
/* Browser autofill hole label jate input er upor na bose */
.lg-fl input:-webkit-autofill + label {
  top: 0.8rem;
  transform: none;
  font-size: 0.66rem;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  font-weight: 800;
  color: #C43E00;
}
:root.dark .lg-fl input:-webkit-autofill + label { color: #FF8A46; }

/* Phone: 16px input (iOS zoom bondho), boro touch target */
@media (max-width: 639px) {
  .lg-fl input { font-size: 1rem; padding-top: 1.35rem; padding-bottom: 0.4rem; }
  .lg-fl input:focus + label,
  .lg-fl input:not(:placeholder-shown) + label,
  .lg-fl input:-webkit-autofill + label { top: 0.55rem; }
  .lg-eye { height: 2.75rem; width: 2.75rem; right: 0.35rem; }
  .lg-chip { padding: 0.35rem 0.7rem; font-size: 0.68rem; }
  .lg-page .lg-back {
    top: max(1rem, env(safe-area-inset-top));
    left: max(1rem, env(safe-area-inset-left));
  }
}

/* Choto phone (320px ar kache) */
@media (max-width: 359px) {
  .lg-fl input { padding-left: 2.75rem; }
  .lg-fl label { left: 2.75rem; }
  .lg-ico { left: 0.85rem; }
  .lg-chip { font-size: 0.68rem; }
}

/* Landscape phone / kom height: card ke upore dhore rakhe, scroll kora jay */
@media (max-height: 560px) and (orientation: landscape) {
  .lg-page.lg-page {
    justify-content: flex-start;
    padding-top: 4.5rem;
    padding-bottom: 1.5rem;
  }
  .lg-ball { display: none; }
}

/* Touch device e hover lift lagbe na */
@media (hover: none) {
  .lg-btn:hover:not(:disabled) { transform: none; filter: none; }
}

/* ---------- Entrance ---------- */
@keyframes lg-rise {
  from { opacity: 0; transform: translate3d(0, 22px, 0) scale(0.98); }
  to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
}
.lg-rise { animation: lg-rise 0.6s cubic-bezier(0.2, 0.7, 0.2, 1) both; }
.lg-rise-2 { animation: lg-rise 0.6s cubic-bezier(0.2, 0.7, 0.2, 1) 0.15s both; }

@media (prefers-reduced-motion: reduce) {
  .lg-blob, .lg-ball, .lg-court, .lg-halo, .lg-shine, .lg-rise, .lg-rise-2 { animation: none; }
  .lg-btn, .lg-fl, .lg-fl input, .lg-fl label { transition: none; }
}
</style>