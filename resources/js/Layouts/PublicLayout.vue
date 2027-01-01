<script setup>
import { ref, computed, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Link, Head, router, usePage } from '@inertiajs/vue3'

const props = defineProps({
    title: {
        type: String,
        default: 'Indoor Booking',
    },
})

const page = usePage()

// ---------- Backend settings (site_name + logo) ----------
const settings = computed(() => page.props.settings ?? {})
const hasGallery = computed(() => (page.props.features || []).includes('gallery'))

// site_name → "Indoor Booking System" (backend থেকে)
const siteName = computed(() => settings.value.site_name || 'Indoor Booking')

// নাম থেকে brand split: প্রথম শব্দ + বাকিটা (gradient accent)
// যেমন: "Indoor Booking System" → { first: "Indoor", rest: "Booking System" }
const brandParts = computed(() => {
    const name = siteName.value.trim()
    if (!name) return { first: 'Indoor', rest: 'Booking' }
    const parts = name.split(/\s+/)
    if (parts.length === 1) return { first: parts[0], rest: '' }
    return { first: parts[0], rest: parts.slice(1).join(' ') }
})

// logo path → /storage/... URL (লোগো না থাকলে null)
const logoUrl = computed(() => {
    const path = settings.value.logo
    if (!path) return null
    // যদি already full URL হয় (http/https) তাহলে সরাসরি
    if (/^https?:\/\//i.test(path)) return path
    // নাহলে storage disk URL
    return `/storage/${String(path).replace(/^\/+/, '')}`
})

// logo ফেচ fail হলে fallback (IB initials) দেখাবে
const logoFailed = ref(false)

// logo tei nam lekha (admin Site name khali rekheche): shudhu logo, ektu boro kore
const logoOnly = computed(() => !!settings.value.name_in_logo && !!logoUrl.value && !logoFailed.value)

// লোগোর initials (fallback)
const brandInitials = computed(() => {
    const parts = siteName.value.trim().split(/\s+/).slice(0, 2)
    if (!parts.length || !parts[0]) return 'IB'
    return parts.map((w) => w.charAt(0).toUpperCase()).join('')
})

// ---------- Mobile menu ----------
const mobileMenuOpen = ref(false)

// ---------- "Book a Slot" → Available Time Slots section e jao ----------
const slotsHref = computed(() => route('home') + '#slots')

const isHomePage = () => {
    const path = String(page.url || '/').split('?')[0].split('#')[0]
    return path === '/'
}

const scrollToSlots = (tries = 0) => {
    const el = document.getElementById('slots')
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' })
        return
    }
    // page notun load hole element ektu pore ashte pare
    if (tries < 30) {
        requestAnimationFrame(() => scrollToSlots(tries + 1))
    }
}

const goToSlots = () => {
    mobileMenuOpen.value = false

    if (isHomePage()) {
        scrollToSlots()
        return
    }

    router.visit(route('home'), {
        onSuccess: () => nextTick(() => scrollToSlots()),
    })
}

// ---------- Scroll state (navbar compact hoy) ----------
const scrolled = ref(false)
let scrollTicking = false

const updateScrolled = () => {
    scrollTicking = false
    // Hysteresis: navbar compact hole tar height kome (layout shift), tai scrollY o kome jay.
    // Ek-i threshold hole ON/OFF bar bar hoye navbar vibrate kore. Tai dui alada threshold.
    const y = window.scrollY
    if (!scrolled.value && y > 140) scrolled.value = true
    else if (scrolled.value && y < 24) scrolled.value = false
}

const onScroll = () => {
    if (scrollTicking) return
    scrollTicking = true
    requestAnimationFrame(updateScrolled)
}

onMounted(() => {
    updateScrolled()
    window.addEventListener('scroll', onScroll, { passive: true })
})

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll)
})

// ---------- Light / Dark mode ----------
const isDark = ref(false)

const applyTheme = (dark, persist = false) => {
    const root = document.documentElement
    root.classList.toggle('dark', dark)
    root.classList.toggle('light', !dark)
    isDark.value = dark
    if (persist) {
        try {
            localStorage.setItem('ifx-theme', dark ? 'dark' : 'light')
        } catch (e) {
            /* ignore */
        }
    }
}

const toggleTheme = () => applyTheme(!isDark.value, true)

onMounted(() => {
    let saved = null
    try {
        saved = localStorage.getItem('ifx-theme')
    } catch (e) {
        /* ignore */
    }

    if (saved === 'dark' || saved === 'light') {
        applyTheme(saved === 'dark')
        return
    }

    const root = document.documentElement
    if (root.classList.contains('dark')) {
        isDark.value = true
    } else if (root.classList.contains('light')) {
        isDark.value = false
    } else {
        isDark.value = window.matchMedia('(prefers-color-scheme: dark)').matches
    }
})
</script>

<template>
    <Head :title="title" />

    <div class="pl-root min-h-screen flex flex-col overflow-x-clip bg-gradient-to-b from-slate-50 via-white to-brand-50/40 text-slate-800">
        <!-- Navbar (editorial / luxury) -->
        <nav
            class="pl-nav sticky top-0 z-50"
            :class="scrolled ? 'pl-scrolled' : ''"
        >
            <!-- Top info strip (desktop only, scroll korle collapse hoy) -->
            <div
                class="pl-strip hidden overflow-hidden transition-all duration-300 md:block"
                :class="scrolled ? 'max-h-0 opacity-0' : 'max-h-10 opacity-100'"
            >
                <div class="mx-auto flex w-full items-center justify-between px-6 lg:px-[50px] py-1 text-[10px] font-semibold uppercase tracking-[0.2em] lg:tracking-[0.28em]">
                    <span class="flex items-center gap-2">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-70"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                        </span>
                        Instant slot confirmation
                    </span>
                    <span>Reserve &middot; Play &middot; Enjoy</span>
                </div>
            </div>

            <!-- Main bar -->
            <div class="w-full">
                <div
                    class="pl-bar relative isolate grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-3 transition-[height] duration-300 min-[375px]:px-4 sm:px-6 lg:px-[50px]"
                    :class="scrolled ? 'h-[52px] md:h-14' : 'h-14 md:h-16'"
                >
                    <!-- Background art: waves + diagonal stripes (inline SVG, kono extra download nai) -->
                    <div class="pl-art pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                        <svg class="absolute bottom-0 left-0 h-[62%] w-[260px] lg:w-[380px]" viewBox="0 0 460 80" preserveAspectRatio="none">
                            <path class="pl-wave-b" d="M60 80C170-16 330-6 460 80Z" />
                            <path class="pl-wave-a" d="M0 48C90 14 190 26 310 80H0Z" />
                        </svg>
                        <svg class="absolute bottom-0 right-0 h-[70%] w-[180px] lg:w-[260px]" viewBox="0 0 260 100" preserveAspectRatio="none">
                            <path class="pl-wave-b" d="M0 100C70 30 160 6 260 4V100Z" />
                            <path class="pl-wave-c" d="M70 100C130 60 190 40 260 38V100Z" />
                        </svg>
                        <svg class="pl-stripes absolute right-0 top-0 h-full md:right-[200px] lg:right-[255px]" viewBox="0 0 360 190" preserveAspectRatio="xMaxYMid meet">
                            <path class="pl-stripe-a" d="M0 190 95 150 240 0H285L105 190Z" />
                            <path class="pl-stripe-b" d="M143 156 292 0H345L190 156Z" />
                            <path class="pl-stripe-c" d="M172 190 352 0H360L186 190Z" />
                        </svg>
                    </div>

                    <!-- Left: desktop links / mobile hamburger -->
                    <div class="flex items-center justify-self-start">
                        <!-- Desktop Navigation -->
                        <div class="hidden items-center md:flex">
                            <Link
                                :href="route('home')"
                                class="pl-link pl-ul relative px-2 py-2 text-xs font-bold uppercase tracking-[0.1em] transition-colors duration-200 lg:px-4 lg:text-[13px] lg:tracking-[0.16em]"
                                :class="page.url === '/' ? 'pl-active text-brand-700' : 'text-slate-600'"
                            >
                                Home
                            </Link>

                            <Link
                                :href="route('about')"
                                prefetch="hover"
                                :cache-for="30000"
                                class="pl-link pl-ul relative px-2 py-2 text-xs font-bold uppercase tracking-[0.1em] transition-colors duration-200 lg:px-4 lg:text-[13px] lg:tracking-[0.16em]"
                                :class="page.url.startsWith('/about') ? 'pl-active text-brand-700' : 'text-slate-600'"
                            >
                                About
                            </Link>

                            <!-- <Link
                                :href="route('booking.index')"
                                class="pl-link rounded-full px-4 py-2 transition hover:bg-brand-50 hover:text-brand-700"
                                :class="page.url.startsWith('/booking-slots') ? 'bg-brand-50 text-brand-700 pl-active' : 'text-slate-600'"
                            >
                                Booking Slots
                            </Link> -->

                            <Link
                                v-if="hasGallery"
                                :href="route('gallery')"
                                prefetch="hover"
                                :cache-for="30000"
                                class="pl-link pl-ul relative px-2 py-2 text-xs font-bold uppercase tracking-[0.1em] transition-colors duration-200 lg:px-4 lg:text-[13px] lg:tracking-[0.16em]"
                                :class="page.url.startsWith('/gallery') ? 'pl-active text-brand-700' : 'text-slate-600'"
                            >
                                Gallery
                            </Link>

                            <Link
                                :href="route('contact')"
                                prefetch="hover"
                                :cache-for="30000"
                                class="pl-link pl-ul relative whitespace-nowrap px-2 py-2 text-xs font-bold uppercase tracking-[0.1em] transition-colors duration-200 lg:px-4 lg:text-[13px] lg:tracking-[0.16em]"
                                :class="page.url.startsWith('/contact') ? 'pl-active text-brand-700' : 'text-slate-600'"
                            >
                                Contact
                            </Link>
                            <span class="pl-vline ml-3 hidden h-9 w-px xl:block" aria-hidden="true"></span>
                        </div>

                        <!-- Mobile Hamburger Button -->
                        <button
                            type="button"
                            class="pl-icon-btn pl-outline inline-flex h-10 w-10 items-center justify-center rounded-full transition-all duration-200 active:scale-90 md:hidden"
                            @click="mobileMenuOpen = !mobileMenuOpen"
                            :aria-expanded="mobileMenuOpen"
                            aria-label="Toggle navigation"
                        >
                            <!-- Hamburger icon -->
                            <svg
                                v-if="!mobileMenuOpen"
                                class="h-5 w-5"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M4 8h16M4 16h10"
                                />
                            </svg>
                            <!-- Close icon -->
                            <svg
                                v-else
                                class="h-5 w-5"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </button>
                    </div>

                    <!-- Center: Website Logo (backend settings theke) -->
                    <Link
                        :href="route('home')"
                        class="group flex min-w-0 items-center gap-2 justify-self-center sm:gap-3"
                    >
                        <!-- Backend logo image (puro logo dekhay, circle e kete na) -->
                        <span v-if="logoUrl && !logoFailed" class="pl-logo-chip flex shrink-0 items-center rounded-lg px-1.5 py-0.5 sm:rounded-xl sm:px-2.5">
                            <img
                                :src="logoUrl"
                                :alt="siteName"
                                decoding="async"
                                class="w-auto object-contain transition-all duration-300 group-hover:scale-105"
                                :class="logoOnly
                                    ? (scrolled ? 'h-9 max-w-[160px] md:h-10 md:max-w-[150px] lg:max-w-[190px]' : 'h-10 max-w-[170px] md:h-11 md:max-w-[150px] lg:h-12 lg:max-w-[210px]')
                                    : (scrolled ? 'h-7 max-w-[84px] sm:h-8 sm:max-w-[108px]' : 'h-7 max-w-[84px] sm:h-9 sm:max-w-[120px] lg:h-10 lg:max-w-[126px]')"
                                @error="logoFailed = true"
                            />
                        </span>
                        <!-- Fallback: initials -->
                        <span
                            v-else
                            class="pl-emblem relative grid h-8 w-8 shrink-0 place-items-center overflow-hidden rounded-full transition duration-500 group-hover:rotate-[360deg] sm:h-10 sm:w-10"
                        >
                            <span class="pointer-events-none absolute inset-[3px] rounded-full border border-current opacity-40"></span>
                            <span class="font-serif text-[10px] font-bold italic tracking-tight sm:text-sm">{{ brandInitials }}</span>
                        </span>

                        <span v-if="!logoOnly" class="pl-vline hidden h-9 w-px shrink-0 xl:block" aria-hidden="true"></span>

                        <!-- md–xl e jayga kom: logo tei nam ache, tai lekha lukano -->
                        <span v-if="!logoOnly" class="flex min-w-0 flex-col items-start leading-none" :class="logoUrl && !logoFailed ? 'md:hidden xl:flex' : ''">
                            <span class="pl-logo-text max-w-[7.5rem] text-[13px] font-extrabold leading-[1.15] tracking-tight min-[375px]:max-w-[9rem] min-[375px]:text-sm min-[425px]:max-w-[12rem] min-[425px]:text-[15px] sm:max-w-none sm:text-lg sm:leading-none lg:whitespace-nowrap lg:text-xl xl:text-[22px]">
                                {{ brandParts.first }}
                                <span v-if="brandParts.rest" class="pl-brand-accent pr-1 italic">{{ brandParts.rest }}</span>
                            </span>
                            <span class="pl-tag mt-1 hidden text-[9px] font-semibold uppercase tracking-[0.36em] sm:block lg:tracking-[0.42em]">
                                Premium Slots
                            </span>
                        </span>
                    </Link>

                    <!-- Right: Theme toggle + CTA -->
                    <div class="flex items-center gap-2 justify-self-end sm:gap-3">
                        <!-- Dark / Light Toggle -->
                        <button
                            type="button"
                            class="pl-icon-btn pl-outline group inline-flex h-10 w-10 items-center justify-center rounded-full transition-all duration-200 active:scale-90"
                            :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                            :title="isDark ? 'Light mode' : 'Dark mode'"
                            @click="toggleTheme"
                        >
                            <!-- Sun icon (dark mode e dekhabe) -->
                            <svg
                                v-if="isDark"
                                class="h-[18px] w-[18px] transition-transform duration-500 group-hover:rotate-90"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364-6.364l-1.414 1.414M7.05 16.95l-1.414 1.414m12.728 0l-1.414-1.414M7.05 7.05L5.636 5.636M16 12a4 4 0 11-8 0 4 4 0 018 0z"
                                />
                            </svg>
                            <!-- Moon icon (light mode e dekhabe) -->
                            <svg
                                v-else
                                class="h-[18px] w-[18px] transition-transform duration-500 group-hover:-rotate-12"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
                                />
                            </svg>
                        </button>

                        <!-- Book a Slot CTA (desktop) → Available Time Slots section -->
                        <a
                            :href="slotsHref"
                            @click.prevent="goToSlots"
                            class="pl-cta group hidden items-center gap-2 whitespace-nowrap rounded-full px-4 py-2.5 text-xs font-extrabold uppercase tracking-[0.1em] transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0 active:scale-95 md:inline-flex lg:gap-2.5 lg:px-5 lg:text-[13px] lg:tracking-[0.16em]"
                        >
                            Book a Slot
                            <svg
                                class="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2.2"
                                stroke="currentColor"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Mobile Menu (full-width panel) -->
            <Transition
                enter-active-class="transition duration-250 ease-out"
                enter-from-class="opacity-0 -translate-y-3"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-3"
            >
                <div
                    v-show="mobileMenuOpen"
                    class="pl-panel pl-divider absolute inset-x-0 top-full max-h-[calc(100vh-3.5rem)] overflow-y-auto border-b md:hidden"
                >
                    <div class="mx-auto flex w-full flex-col px-4 pb-6 pt-2 sm:px-6 lg:px-[50px] sm:pt-3">
                        <Link
                            :href="route('home')"
                            class="pl-link group flex items-center gap-3 border-b py-3.5 transition-colors pl-divider sm:gap-4 sm:py-4"
                            :class="page.url === '/' ? 'pl-active text-brand-700' : 'text-slate-700'"
                            @click="mobileMenuOpen = false"
                        >
                            <span class="pl-tag w-6 text-[10px] font-bold tracking-widest sm:text-[11px]">01</span>
                            <span class="flex-1 text-base font-bold min-[425px]:text-lg sm:text-2xl">Home</span>
                            <svg class="h-5 w-5 opacity-40 transition group-hover:translate-x-1 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </Link>

                        <Link
                            :href="route('about')"
                                prefetch="hover"
                                :cache-for="30000"
                            class="pl-link group flex items-center gap-3 border-b py-3.5 transition-colors pl-divider sm:gap-4 sm:py-4"
                            :class="page.url.startsWith('/about') ? 'pl-active text-brand-700' : 'text-slate-700'"
                            @click="mobileMenuOpen = false"
                        >
                            <span class="pl-tag w-6 text-[10px] font-bold tracking-widest sm:text-[11px]">02</span>
                            <span class="flex-1 text-base font-bold min-[425px]:text-lg sm:text-2xl">About</span>
                            <svg class="h-5 w-5 opacity-40 transition group-hover:translate-x-1 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </Link>

                        <a
                            :href="slotsHref"
                            class="pl-link group flex items-center gap-3 border-b py-3.5 transition-colors pl-divider sm:gap-4 sm:py-4"
                            :class="page.url.startsWith('/booking-slots') ? 'pl-active text-brand-700' : 'text-slate-700'"
                            @click.prevent="goToSlots"
                        >
                            <span class="pl-tag w-6 text-[10px] font-bold tracking-widest sm:text-[11px]">03</span>
                            <span class="flex-1 text-base font-bold min-[425px]:text-lg sm:text-2xl">Booking Slots</span>
                            <svg class="h-5 w-5 opacity-40 transition group-hover:translate-x-1 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>

                        <Link
                            v-if="hasGallery"
                            :href="route('gallery')"
                                prefetch="hover"
                                :cache-for="30000"
                            class="pl-link group flex items-center gap-3 border-b py-3.5 transition-colors pl-divider sm:gap-4 sm:py-4"
                            :class="page.url.startsWith('/gallery') ? 'pl-active text-brand-700' : 'text-slate-700'"
                            @click="mobileMenuOpen = false"
                        >
                            <span class="pl-tag w-6 text-[10px] font-bold tracking-widest sm:text-[11px]">04</span>
                            <span class="flex-1 text-base font-bold min-[425px]:text-lg sm:text-2xl">Gallery</span>
                            <svg class="h-5 w-5 opacity-40 transition group-hover:translate-x-1 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </Link>

                        <Link
                            :href="route('contact')"
                                prefetch="hover"
                                :cache-for="30000"
                            class="pl-link group flex items-center gap-3 border-b py-3.5 transition-colors pl-divider sm:gap-4 sm:py-4"
                            :class="page.url.startsWith('/contact') ? 'pl-active text-brand-700' : 'text-slate-700'"
                            @click="mobileMenuOpen = false"
                        >
                            <span class="pl-tag w-6 text-[10px] font-bold tracking-widest sm:text-[11px]">05</span>
                            <span class="flex-1 text-base font-bold min-[425px]:text-lg sm:text-2xl">Contact</span>
                            <svg class="h-5 w-5 opacity-40 transition group-hover:translate-x-1 group-hover:opacity-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </Link>

                        <!-- Mobile CTA → Available Time Slots section -->
                        <a
                            :href="slotsHref"
                            class="pl-cta mt-5 flex items-center justify-center gap-2 rounded-full px-4 py-3.5 text-xs font-extrabold uppercase tracking-[0.14em] transition active:scale-95 min-[425px]:text-[13px] min-[425px]:tracking-[0.16em] sm:mt-6 sm:py-4 sm:tracking-[0.2em]"
                            @click.prevent="goToSlots"
                        >
                            Book a Slot
                            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    </div>
                </div>
            </Transition>
        </nav>

        <!-- Page Content -->
        <main class="flex-1">
            <slot />
        </main>
    </div>
</template>

<style>
/* =========================================================
   LAYOUT THEME TOKENS
   Light = default (ager design-er moto-i).
   Dark  = html.dark  OR  system dark (jodi html e .light na thake)
   ========================================================= */
:root {
    --pl-bg: linear-gradient(to bottom, #f8fafc, #ffffff, rgb(var(--b50) / 0.4));
    --pl-text: #1e293b;
    --pl-nav-bg: rgb(255 255 255 / 0.8);
    --pl-nav-line: rgb(226 232 240 / 0.7);
    --pl-logo: #0f172a;
    --pl-link: #475569;
    --pl-link-hover-bg: rgb(var(--b50));
    --pl-link-hover-fg: rgb(var(--brand));
    --pl-active-bg: rgb(var(--b50));
    --pl-active-fg: rgb(var(--brand));
    --pl-icon: #475569;
    --pl-icon-hover-bg: #f1f5f9;
    --pl-icon-hover-fg: #0f172a;
    --pl-footer-bg: linear-gradient(to bottom right, #0b1634, #0b1634, #0e2d6e);
    --pl-footer-line: transparent;
    /* CTA button */
    --pl-cta-bg: linear-gradient(to right, rgb(var(--b600)), rgb(var(--b700)));
    --pl-cta-fg: #ffffff;
    /* premium navbar */
    --pl-ring: linear-gradient(135deg, rgb(var(--b500) / 0.55), rgb(203 213 225 / 0.7) 35%, rgb(203 213 225 / 0.7) 65%, rgb(var(--b500) / 0.55));
    --pl-shadow: 0 18px 45px -18px rgb(15 23 42 / 0.28);
    --pl-glow: rgb(var(--b500) / 0.14);
    --pl-track-bg: rgb(100 116 139 / 0.08);
    --pl-track-line: rgb(100 116 139 / 0.12);
    --pl-active-ring: rgb(var(--b500) / 0.22);
    --pl-emblem-bg: linear-gradient(135deg, rgb(var(--b600)), rgb(var(--b700)));
    --pl-emblem-fg: #ffffff;
    --pl-brand-grad: linear-gradient(to right, rgb(var(--b600)), rgb(var(--b700)));
    --pl-tag: #94a3b8;
    --pl-cta-shadow: 0 10px 25px -8px rgb(var(--b500) / 0.55);
    /* NEW: editorial navbar */
    --pl-strip-bg: linear-gradient(90deg, #0f172a, #172554, #0f172a);
    --pl-strip-fg: #cbd5e1;
    --pl-accent: rgb(var(--b600));
    --pl-panel-bg: rgb(255 255 255 / 0.96);
}

:root.dark {
    --pl-bg: #071230;
    --pl-text: #eaf0ff;
    --pl-nav-bg: rgb(7 18 48 / 0.82);
    --pl-nav-line: rgb(255 255 255 / 0.1);
    --pl-logo: #eaf0ff;
    --pl-link: rgb(234 240 255 / 0.75);
    --pl-link-hover-bg: rgb(var(--brand-light) / 0.12);
    --pl-link-hover-fg: rgb(var(--brand-light));
    --pl-active-bg: rgb(var(--brand-light) / 0.12);
    --pl-active-fg: rgb(var(--brand-light));
    --pl-icon: rgb(234 240 255 / 0.75);
    --pl-icon-hover-bg: rgb(255 255 255 / 0.08);
    --pl-icon-hover-fg: rgb(var(--brand-light));
    --pl-footer-bg: linear-gradient(to bottom right, #071230, #071230, #0b1f4d);
    --pl-footer-line: rgb(255 255 255 / 0.08);
    /* CTA button */
    --pl-cta-bg: linear-gradient(to right, rgb(var(--brand-light)), rgb(var(--brand-hover)));
    --pl-cta-fg: #071230;
    /* premium navbar */
    --pl-ring: linear-gradient(135deg, rgb(var(--brand-light) / 0.55), rgb(255 255 255 / 0.1) 35%, rgb(255 255 255 / 0.1) 65%, rgb(var(--brand-light) / 0.4));
    --pl-shadow: 0 18px 50px -18px rgb(0 0 0 / 0.75), 0 0 40px -12px rgb(var(--brand-light) / 0.15);
    --pl-glow: rgb(var(--brand-light) / 0.12);
    --pl-track-bg: rgb(255 255 255 / 0.05);
    --pl-track-line: rgb(255 255 255 / 0.08);
    --pl-active-ring: rgb(var(--brand-light) / 0.3);
    --pl-emblem-bg: linear-gradient(135deg, rgb(var(--brand-light)), rgb(var(--brand-hover)));
    --pl-emblem-fg: #071230;
    --pl-brand-grad: linear-gradient(to right, rgb(var(--brand-light)), rgb(var(--brand-hover)));
    --pl-tag: rgb(234 240 255 / 0.45);
    --pl-cta-shadow: 0 10px 25px -8px rgb(var(--brand-light) / 0.45);
    /* NEW: editorial navbar */
    --pl-strip-bg: linear-gradient(90deg, #0b1f4d, #0e2d6e, #0b1f4d);
    --pl-strip-fg: rgb(234 240 255 / 0.7);
    --pl-accent: rgb(var(--brand-light));
    --pl-panel-bg: rgb(7 18 48 / 0.97);
}

@media (prefers-color-scheme: dark) {
    :root:not(.light) {
        --pl-bg: #071230;
        --pl-text: #eaf0ff;
        --pl-nav-bg: rgb(7 18 48 / 0.82);
        --pl-nav-line: rgb(255 255 255 / 0.1);
        --pl-logo: #eaf0ff;
        --pl-link: rgb(234 240 255 / 0.75);
        --pl-link-hover-bg: rgb(var(--brand-light) / 0.12);
        --pl-link-hover-fg: rgb(var(--brand-light));
        --pl-active-bg: rgb(var(--brand-light) / 0.12);
        --pl-active-fg: rgb(var(--brand-light));
        --pl-icon: rgb(234 240 255 / 0.75);
        --pl-icon-hover-bg: rgb(255 255 255 / 0.08);
        --pl-icon-hover-fg: rgb(var(--brand-light));
        --pl-footer-bg: linear-gradient(to bottom right, #071230, #071230, #0b1f4d);
        --pl-footer-line: rgb(255 255 255 / 0.08);
        /* CTA button */
        --pl-cta-bg: linear-gradient(to right, rgb(var(--brand-light)), rgb(var(--brand-hover)));
        --pl-cta-fg: #071230;
        /* premium navbar */
        --pl-ring: linear-gradient(135deg, rgb(var(--brand-light) / 0.55), rgb(255 255 255 / 0.1) 35%, rgb(255 255 255 / 0.1) 65%, rgb(var(--brand-light) / 0.4));
        --pl-shadow: 0 18px 50px -18px rgb(0 0 0 / 0.75), 0 0 40px -12px rgb(var(--brand-light) / 0.15);
        --pl-glow: rgb(var(--brand-light) / 0.12);
        --pl-track-bg: rgb(255 255 255 / 0.05);
        --pl-track-line: rgb(255 255 255 / 0.08);
        --pl-active-ring: rgb(var(--brand-light) / 0.3);
        --pl-emblem-bg: linear-gradient(135deg, rgb(var(--brand-light)), rgb(var(--brand-hover)));
        --pl-emblem-fg: #071230;
        --pl-brand-grad: linear-gradient(to right, rgb(var(--brand-light)), rgb(var(--brand-hover)));
        --pl-tag: rgb(234 240 255 / 0.45);
        --pl-cta-shadow: 0 10px 25px -8px rgb(var(--brand-light) / 0.45);
        /* NEW: editorial navbar */
        --pl-strip-bg: linear-gradient(90deg, #0b1f4d, #0e2d6e, #0b1f4d);
        --pl-strip-fg: rgb(234 240 255 / 0.7);
        --pl-accent: rgb(var(--brand-light));
        --pl-panel-bg: rgb(7 18 48 / 0.97);
    }
}

/* =========================================================
   THEME APPLY (specificity ektu beshi, jate Tailwind-er upor jete pare)
   ========================================================= */
html .pl-root {
    background: var(--pl-bg);
    color: var(--pl-text);
    transition: background-color 0.3s ease, color 0.3s ease;
}

/* ---------- Navbar ---------- */
html .pl-root .pl-nav {
    font-family: 'Hanken Grotesk', Figtree, ui-sans-serif, system-ui, sans-serif;
}

/* full-width bar: niche glow line + art. Blur nai, tai scroll smooth thake */
html .pl-root .pl-bar {
    background: var(--pl-nav-bg);
    border-bottom: 1.5px solid var(--pl-bar-line);
    box-shadow: var(--pl-bar-glow);
}

html .pl-root .pl-nav.pl-scrolled .pl-bar {
    box-shadow: var(--pl-bar-glow), var(--pl-shadow);
}

html .pl-root .pl-vline {
    background: linear-gradient(to bottom, transparent, var(--pl-bar-line) 25%, var(--pl-bar-line) 75%, transparent);
}

.pl-wave-a { fill: var(--pl-wave-a); }
.pl-wave-b { fill: var(--pl-wave-b); }
.pl-wave-c { fill: var(--pl-wave-c); }
.pl-stripes { opacity: var(--pl-stripe-op); }
.pl-stripe-a { fill: var(--pl-stripe-a); }
.pl-stripe-b { fill: var(--pl-stripe-b); }
.pl-stripe-c { fill: var(--pl-stripe-c); }

/* phone e stripe halka, jate lekha porte oshubidha na hoy */
@media (max-width: 1023px) {
    .pl-stripes { opacity: calc(var(--pl-stripe-op) * 0.35); }
}

html .pl-root .pl-strip {
    background: var(--pl-strip-bg);
    color: var(--pl-strip-fg);
}

html .pl-root .pl-panel {
    background: var(--pl-panel-bg);
}

html .pl-root .pl-divider {
    border-color: var(--pl-nav-line);
}

html .pl-root .pl-logo-text {
    color: var(--pl-logo);
}

/* brand gradient text + tagline */
html .pl-root .pl-brand-accent {
    background-image: var(--pl-brand-grad);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

html .pl-root .pl-tag {
    color: var(--pl-tag);
}

/* logo emblem */
html .pl-root .pl-emblem {
    background: var(--pl-emblem-bg);
    color: var(--pl-emblem-fg);
    box-shadow: var(--pl-cta-shadow);
}

/* nav links (underline animation) */
html .pl-root .pl-link {
    color: var(--pl-link);
}

html .pl-root .pl-link:hover {
    color: var(--pl-link-hover-fg);
}

html .pl-root .pl-link.pl-active {
    color: var(--pl-active-fg);
}

html .pl-root .pl-ul::after {
    content: '';
    position: absolute;
    left: 0.9rem;
    right: 0.9rem;
    bottom: 2px;
    height: 2px;
    border-radius: 2px;
    background: var(--pl-accent);
    transform: scaleX(0);
    transform-origin: left;
    transition: transform 0.3s ease;
}

html .pl-root .pl-ul:hover::after,
html .pl-root .pl-ul.pl-active::after {
    transform: scaleX(1);
}

/* icon buttons */
html .pl-root .pl-icon-btn {
    color: var(--pl-icon);
}

html .pl-root .pl-icon-btn:hover {
    background: var(--pl-icon-hover-bg);
    color: var(--pl-icon-hover-fg);
}

html .pl-root .pl-outline {
    box-shadow: inset 0 0 0 1px var(--pl-nav-line);
}

html .pl-root .pl-outline:hover {
    box-shadow: inset 0 0 0 1px var(--pl-accent);
}

/* CTA button theme + shimmer */
html .pl-root .pl-cta {
    position: relative;
    overflow: hidden;
    isolation: isolate;
    background: var(--pl-cta-bg);
    color: var(--pl-cta-fg);
    box-shadow: var(--pl-cta-shadow);
}

html .pl-root .pl-cta::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: -1;
    background: linear-gradient(110deg, transparent 30%, rgb(255 255 255 / 0.4) 50%, transparent 70%);
    transform: translateX(-120%);
    transition: transform 0.7s ease;
}

html .pl-root .pl-cta:hover {
    filter: brightness(1.06);
}

html .pl-root .pl-cta:hover::after {
    transform: translateX(120%);
}

html .pl-root .pl-footer {
    background: var(--pl-footer-bg);
    box-shadow: inset 0 1px 0 var(--pl-footer-line);
}

@media (prefers-reduced-motion: reduce) {
    html .pl-root {
        transition: none;
    }

    html .pl-root .pl-cta::after,
    html .pl-root .pl-ul::after {
        transition: none;
    }
}

/* =========================================================
   NAVBAR BRAND THEME — shob rong brand shade (--b50..--b950) theke
   Sudhu navbar e lage (.pl-nav), baki page e noy.
   ========================================================= */
html .pl-root .pl-nav {
    --pl-nav-bg: linear-gradient(100deg, #fff, rgb(var(--b50) / 0.6) 60%, rgb(var(--b100)));
    --pl-nav-line: rgb(var(--b600) / 0.16);
    --pl-bar-line: rgb(var(--b400));
    --pl-bar-glow: 0 8px 24px -14px rgb(var(--b600) / 0.5), inset 0 0 0 1px rgb(255 255 255 / 0.8);
    --pl-wave-a: rgb(var(--b400) / 0.5);
    --pl-wave-b: rgb(var(--b300) / 0.32);
    --pl-wave-c: rgb(255 255 255 / 0.55);
    --pl-stripe-a: rgb(var(--b300));
    --pl-stripe-b: rgb(var(--b600));
    --pl-stripe-c: rgb(var(--b500));
    --pl-stripe-op: 1;
    --pl-chip-bg: #ffffff;
    --pl-chip-line: rgb(var(--b300));
    --pl-chip-glow: 0 6px 16px -8px rgb(var(--b600) / 0.45);
    --pl-logo: rgb(var(--b950));
    --pl-link: rgb(var(--b950));
    --pl-link-hover-fg: rgb(var(--b600));
    --pl-active-fg: rgb(var(--b600));
    --pl-icon: rgb(var(--b950));
    --pl-icon-bg: #ffffff;
    --pl-icon-hover-bg: rgb(var(--b100));
    --pl-icon-hover-fg: rgb(var(--b600));
    --pl-cta-bg: linear-gradient(135deg, rgb(var(--b600)), rgb(var(--b800)));
    --pl-cta-fg: #ffffff;
    --pl-cta-shadow: 0 8px 20px -8px rgb(var(--b700) / 0.6);
    --pl-shadow: 0 18px 40px -20px rgb(var(--b950) / 0.45);
    --pl-emblem-bg: linear-gradient(135deg, rgb(var(--b600)), rgb(var(--b800)));
    --pl-emblem-fg: #ffffff;
    --pl-brand-grad: linear-gradient(to right, rgb(var(--b500)), rgb(var(--b700)));
    --pl-tag: #5f6d92;
    --pl-strip-bg: linear-gradient(90deg, rgb(var(--b950)), rgb(var(--b800)), rgb(var(--b950)));
    --pl-strip-fg: rgb(var(--b100));
    --pl-accent: rgb(var(--b600));
    --pl-panel-bg: #ffffff;
}

:root.dark .pl-root .pl-nav {
    --pl-nav-bg: linear-gradient(100deg, #050d22, #020817 35%, #020817 65%, rgb(var(--b950)));
    --pl-nav-line: rgb(var(--b400) / 0.22);
    --pl-bar-line: rgb(var(--b500));
    --pl-bar-glow: 0 0 18px -4px rgb(var(--b500) / 0.6), inset 0 0 22px -6px rgb(var(--b500) / 0.5);
    --pl-wave-a: rgb(var(--b500) / 0.3);
    --pl-wave-b: rgb(var(--b600) / 0.2);
    --pl-wave-c: rgb(var(--b500) / 0.22);
    --pl-stripe-a: rgb(var(--b800));
    --pl-stripe-b: rgb(var(--b600));
    --pl-stripe-c: rgb(var(--b400));
    --pl-stripe-op: 0.7;
    --pl-chip-bg: #ffffff;   /* logo te garo rong thake, tai dark eo shada */
    --pl-chip-line: rgb(var(--b400));
    --pl-chip-glow: 0 0 14px -4px rgb(var(--b400) / 0.55);
    --pl-logo: #ffffff;
    --pl-link: rgb(255 255 255 / 0.88);
    --pl-link-hover-fg: rgb(var(--b300));
    --pl-active-fg: rgb(var(--b300));
    --pl-icon: rgb(var(--b100));
    --pl-icon-bg: rgb(var(--b950));
    --pl-icon-hover-bg: rgb(var(--b900));
    --pl-icon-hover-fg: rgb(var(--b200));
    --pl-cta-bg: linear-gradient(135deg, rgb(var(--b500)), rgb(var(--b700)));
    --pl-cta-fg: #ffffff;
    --pl-cta-shadow: 0 8px 22px -8px rgb(var(--b500) / 0.6);
    --pl-shadow: 0 18px 40px -18px rgb(0 0 0 / 0.8);
    --pl-emblem-bg: linear-gradient(135deg, rgb(var(--b500)), rgb(var(--b700)));
    --pl-emblem-fg: #ffffff;
    --pl-brand-grad: linear-gradient(to right, rgb(var(--b300)), rgb(var(--b400)));
    --pl-tag: #a3b3cf;
    --pl-strip-bg: linear-gradient(90deg, #020817, rgb(var(--b950)), #020817);
    --pl-strip-fg: rgb(var(--b100) / 0.8);
    --pl-accent: rgb(var(--b400));
    --pl-panel-bg: #030d24;
}

@media (prefers-color-scheme: dark) {
    :root:not(.light) .pl-root .pl-nav {
        --pl-nav-bg: linear-gradient(100deg, #050d22, #020817 35%, #020817 65%, rgb(var(--b950)));
        --pl-nav-line: rgb(var(--b400) / 0.22);
        --pl-bar-line: rgb(var(--b500));
        --pl-bar-glow: 0 0 18px -4px rgb(var(--b500) / 0.6), inset 0 0 22px -6px rgb(var(--b500) / 0.5);
        --pl-wave-a: rgb(var(--b500) / 0.3);
        --pl-wave-b: rgb(var(--b600) / 0.2);
        --pl-wave-c: rgb(var(--b500) / 0.22);
        --pl-stripe-a: rgb(var(--b800));
        --pl-stripe-b: rgb(var(--b600));
        --pl-stripe-c: rgb(var(--b400));
        --pl-stripe-op: 0.7;
        --pl-chip-bg: #ffffff;   /* logo te garo rong thake, tai dark eo shada */
        --pl-chip-line: rgb(var(--b400));
        --pl-chip-glow: 0 0 14px -4px rgb(var(--b400) / 0.55);
        --pl-logo: #ffffff;
        --pl-link: rgb(255 255 255 / 0.88);
        --pl-link-hover-fg: rgb(var(--b300));
        --pl-active-fg: rgb(var(--b300));
        --pl-icon: rgb(var(--b100));
        --pl-icon-bg: rgb(var(--b950));
        --pl-icon-hover-bg: rgb(var(--b900));
        --pl-icon-hover-fg: rgb(var(--b200));
        --pl-cta-bg: linear-gradient(135deg, rgb(var(--b500)), rgb(var(--b700)));
        --pl-cta-fg: #ffffff;
        --pl-cta-shadow: 0 8px 22px -8px rgb(var(--b500) / 0.6);
        --pl-shadow: 0 18px 40px -18px rgb(0 0 0 / 0.8);
        --pl-emblem-bg: linear-gradient(135deg, rgb(var(--b500)), rgb(var(--b700)));
        --pl-emblem-fg: #ffffff;
        --pl-brand-grad: linear-gradient(to right, rgb(var(--b300)), rgb(var(--b400)));
        --pl-tag: #a3b3cf;
        --pl-strip-bg: linear-gradient(90deg, #020817, rgb(var(--b950)), #020817);
        --pl-strip-fg: rgb(var(--b100) / 0.8);
        --pl-accent: rgb(var(--b400));
        --pl-panel-bg: #030d24;
    }
}

html .pl-root .pl-logo-chip {
    background: var(--pl-chip-bg);
    border: 1.5px solid var(--pl-chip-line);
    box-shadow: var(--pl-chip-glow);
}

html .pl-root .pl-nav .pl-icon-btn {
    background: var(--pl-icon-bg);
}

html .pl-root .pl-nav .pl-icon-btn:hover {
    background: var(--pl-icon-hover-bg);
}
</style>
