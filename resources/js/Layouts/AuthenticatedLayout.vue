<script setup>
import ToastHost from '@/Components/ToastHost.vue'
import { ref, watch, onMounted, onBeforeUnmount, computed } from 'vue'
import { Head, Link, usePage, router } from '@inertiajs/vue3'
import PushToggle from '@/Components/PushToggle.vue'
import { playChime, installAudioUnlock } from '@/utils/bookingAlerts'

const page = usePage()
const sidebarOpen = ref(false)
const userMenuOpen = ref(false)

// ─── Sidebar nav scroll position (keep after page navigation) ───
const navRef = ref(null)
const NAV_SCROLL_KEY = 'admin_sidebar_scroll'

const saveNavScroll = () => {
    if (!navRef.value) return
    try {
        sessionStorage.setItem(NAV_SCROLL_KEY, String(navRef.value.scrollTop))
    } catch (e) {
        /* ignore */
    }
}

const restoreNavScroll = () => {
    if (!navRef.value) return
    try {
        const saved = Number(sessionStorage.getItem(NAV_SCROLL_KEY))
        if (saved > 0) navRef.value.scrollTop = saved
    } catch (e) {
        /* ignore */
    }
}

// ─── Site logo (backend settings table: key = logo) ───
const siteLogo = computed(() => {
    const raw = page.props?.settings || page.props?.siteSettings || page.props?.site || page.props?.websiteSettings || {}
    const val = Array.isArray(raw)
        ? raw.find((s) => s.key === 'logo')?.value
        : raw.logo || raw.site_logo || raw.logo_url
    if (!val) return ''
    const str = String(val)
    if (/^(https?:)?\/\//.test(str) || str.startsWith('/') || str.startsWith('data:')) return str
    return '/storage/' + str.replace(/^storage\//, '')
})

const siteLogoType = computed(() => {
    const ext = (siteLogo.value.split('?')[0].split('.').pop() || '').toLowerCase()
    if (ext === 'svg') return 'image/svg+xml'
    if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
    if (ext === 'webp') return 'image/webp'
    if (ext === 'ico') return 'image/x-icon'
    return 'image/png'
})

const logoFailed = ref(false)

// ─── Site name from settings ───
const siteName = computed(() => {
    const raw = page.props?.settings || page.props?.siteSettings || page.props?.site || page.props?.websiteSettings || {}
    if (Array.isArray(raw)) {
        return raw.find((s) => s.key === 'site_name')?.value || page.props.footer?.site_name || 'Indoor Booking'
    }
    return raw.site_name || raw.app_name || raw.name || 'Indoor Booking'
})

// ─── Dark / Light Mode ───
const isDark = ref(false)

const applyTheme = (dark) => {
    if (dark) {
        document.documentElement.classList.add('dark')
        localStorage.setItem('theme', 'dark')
    } else {
        document.documentElement.classList.remove('dark')
        localStorage.setItem('theme', 'light')
    }
}

const toggleTheme = () => {
    isDark.value = !isDark.value
    applyTheme(isDark.value)
}

// ─── Pending bookings badge ───
const pendingCount = ref(0)
const dueCount = ref(0) // koyjon er baki (due) ache
let pendingTimer = null
let lastPending = null // 🔔 age koyta pending chhilo (barle sound bajbe)
let removeFinishListener = null

const fetchPendingCount = async () => {
    if (page.props.subscription?.ended) return // meyad shesh: panel bondho, shudhu My Plan khola
    try {
        const res = await fetch('/admin/bookings/pending-count', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
        if (!res.ok) return
        const data = await res.json()
        dueCount.value = Number(data.dues) || 0
        const next = Number(data.pending) || 0
        if (lastPending !== null && next > lastPending) playChime() // 🔔 notun booking
        lastPending = next
        pendingCount.value = next
        // 📱 app icon er upor count (status change hole kome jabe)
        try {
            if ('setAppBadge' in navigator) {
                if (next > 0) navigator.setAppBadge(next).catch(() => {})
                else navigator.clearAppBadge().catch(() => {})
            }
        } catch (e) {
            /* badge unsupported */
        }
    } catch (e) {
        /* ignore */
    }
}

const badgeLabel = computed(() => (pendingCount.value > 99 ? '99+' : String(pendingCount.value)))

onMounted(() => {
    const saved = localStorage.getItem('theme')
    isDark.value = saved === 'dark'
    applyTheme(isDark.value)

    // restore sidebar scroll position
    restoreNavScroll()

    installAudioUnlock()
    if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', onSwMessage)

    fetchPendingCount()
    pendingTimer = setInterval(() => {
        if (!document.hidden) fetchPendingCount()
    }, 5000)
    removeFinishListener = router.on('finish', () => fetchPendingCount())
    document.addEventListener('visibilitychange', onVisible)

    // close user dropdown on click outside
    document.addEventListener('click', onClickOutside)
})

const onVisible = () => {
    if (!document.hidden) fetchPendingCount()
}

// 🔔 Service worker push ashle (panel khola) sound baja
const onSwMessage = (e) => {
    if (e.data && e.data.type === 'new-booking') {
        playChime()
        fetchPendingCount()
    }
}

onBeforeUnmount(() => {
    if ('serviceWorker' in navigator) navigator.serviceWorker.removeEventListener('message', onSwMessage)
    saveNavScroll()
    clearInterval(pendingTimer)
    document.removeEventListener('visibilitychange', onVisible)
    if (typeof removeFinishListener === 'function') removeFinishListener()
    document.removeEventListener('click', onClickOutside)
})

// close user menu on click outside
const userMenuRef = ref(null)
const onClickOutside = (e) => {
    if (userMenuRef.value && !userMenuRef.value.contains(e.target)) {
        userMenuOpen.value = false
    }
}

// close user menu on page navigation
watch(() => page.url, () => {
    userMenuOpen.value = false
    sidebarOpen.value = false
})

// icon = SVG path data (24x24, stroke icons)
const menuItems = [
    {
        label: 'Dashboard', route: 'dashboard', url: '/dashboard',
        icon: 'M3 3h7v9H3z M14 3h7v5h-7z M14 12h7v9h-7z M3 16h7v5H3z',
    },
    {
        label: 'Manage Grounds', route: 'admin.grounds.index', url: '/admin/grounds',
        icon: 'M3 5h18v14H3z M12 5v14 M12 9a3 3 0 100 6 3 3 0 000-6z',
    },
    {
        label: 'Manage Slots', route: 'admin.slots.index', url: '/admin/slots',
        icon: 'M12 6v6l4 2 M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    },
    {
        label: 'Manage Sports', route: 'admin.manage-sports.index', url: '/admin/manage-sports',
        icon: 'M12 21a9 9 0 100-18 9 9 0 000 18z M12 8l3.5 2.5-1.3 4.1H9.8L8.5 10.5z',
    },
    {
        label: 'Bookings', route: 'admin.bookings.index', url: '/admin/bookings',
        icon: 'M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z M9 16l2 2 4-4',
    },
    {
        label: 'Book Slot', route: 'admin.book-slot.create', url: '/admin/book-slot',
        icon: 'M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z M12 13v6 M9 16h6',
    },
    {
        label: 'Dues', route: 'admin.dues.index', url: '/admin/dues',
        icon: 'M12 2a10 10 0 100 20 10 10 0 000-20z M12 6v6l4 2',
    },
    {
        label: 'Offers', route: 'admin.offers.index', url: '/admin/offers',
        icon: 'M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z M7 7h.01',
    },
    {
        label: 'Customers', route: 'admin.customers.index', url: '/admin/customers',
        icon: 'M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2 M12 11a4 4 0 100-8 4 4 0 000 8z',
    },
    {
        label: 'Shop', route: 'admin.shop.index', url: '/admin/shop',
        icon: 'M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z M3 6h18 M16 10a4 4 0 01-8 0',
    },
    {
        label: 'Income', route: 'admin.income.index', url: '/admin/income',
        icon: 'M23 6l-9.5 9.5-5-5L1 18 M17 6h6v6',
    },
    {
        label: 'Closed Dates', route: 'admin.closed-dates.index', url: '/admin/closed-dates',
        icon: 'M8 2v4 M16 2v4 M3 10h18 M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z M10 14l4 4 M14 14l-4 4',
    },
    {
        label: 'Gallery', route: 'admin.gallery.index', url: '/admin/gallery',
        icon: 'M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z M8.5 10a1.5 1.5 0 100-3 1.5 1.5 0 000 3z M21 15l-5-5L5 21',
    },
    {
        label: 'Expenses', route: 'admin.expenses.index', url: '/admin/expenses',
        icon: 'M12 2v20 M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6',
    },
    {
        label: 'Reports', route: 'admin.reports.index', url: '/admin/reports',
        icon: 'M6 9V2h12v7 M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2 M6 14h12v8H6z',
    },
    {
        // briefcase icon (staff / employees)
        label: 'Staff', route: 'admin.staff.index', url: '/admin/staff',
        icon: 'M4 7h16a2 2 0 012 2v9a2 2 0 01-2 2H4a2 2 0 01-2-2V9a2 2 0 012-2z M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2 M2 13h20',
    },
    {
        // users group icon (website users)
        label: 'Users', route: 'admin.users.index', url: '/admin/users',
        icon: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75',
    },
    {
        label: 'SMS Alerts', route: 'admin.sms.index', url: '/admin/sms',
        icon: 'M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z',
    },
    {
        label: 'My Plan', route: 'admin.plan.index', url: '/admin/plan',
        icon: 'M3 5h18a1 1 0 011 1v12a1 1 0 01-1 1H3a1 1 0 01-1-1V6a1 1 0 011-1z M2 10h20 M6 15h4',
    },
    {
        label: 'Website Settings', route: 'admin.settings.index', url: '/admin/settings',
        icon: 'M4 21v-7 M4 10V3 M12 21v-9 M12 8V3 M20 21v-5 M20 12V3 M1 14h6 M9 8h6 M17 16h6',
    },
]

const isCurrent = (url) => {
    const path = (page.url || '').split('?')[0]
    if (url === '/dashboard') {
        return path === '/dashboard' || path === '/admin/dashboard'
    }
    return path === url || path.startsWith(url + '/')
}

// Reports sub-menu (Reports e click korle open/close; report page e thakle auto open)
const reportsOpen = ref((page.url || '').startsWith('/admin/reports'))
const reportLinks = [
    { type: 'bookings', label: 'Booking Report' },
    { type: 'income', label: 'Income Report' },
    { type: 'expenses', label: 'Expense Report' },
    { type: 'daily', label: 'Daily Statement' },
    { type: 'monthly', label: 'Profit & Loss' },
    { type: 'grounds', label: 'Ground & Sport' },
    { type: 'shop', label: 'Shop Report' },
    { type: 'customers', label: 'Customer Report' },
    { type: 'dues', label: 'Due Report' },
    { type: 'discounts', label: 'Discount Report' },
    { type: 'staff', label: 'Staff Report' },
]
const currentReport = computed(() => new URLSearchParams((page.url || '').split('?')[1] || '').get('type') || '')

// group menu items into the right sections
const avatarUrl = computed(() => (page.props.auth?.user?.avatar ? '/storage/' + page.props.auth.user.avatar : ''))
const isManager = computed(() => page.props.auth?.user?.role === 'manager')
const managerMenu = ['Dashboard', 'Bookings', 'Book Slot', 'Dues', 'Shop', 'Manage Slots', 'Closed Dates', 'Gallery', 'Income', 'Expenses', 'Reports']
const managerReports = ['bookings', 'daily', 'grounds', 'shop', 'dues']
const visibleReportLinks = computed(() => reportLinks.filter((r) => (!isManager.value || managerReports.includes(r.type)) && (!reportNeeds[r.type] || features.value.includes(reportNeeds[r.type]))))
// SaaS: plan e na thakle menu dekhabe na (backend o atkay)
const planNeeds = {
    'Book Slot': ['manual_booking'], Dues: ['dues'], 'Closed Dates': ['closed_dates'], 'Manage Sports': ['sports'], Gallery: ['gallery'],
    Income: ['income'], Expenses: ['expenses'], Reports: ['reports'], Shop: ['shop'], Offers: ['offers'], Staff: ['staff'],
    'SMS Alerts': ['sms', 'customers'], Customers: ['customers'],
}
const reportNeeds = { income: 'income', expenses: 'expenses', staff: 'staff', shop: 'shop', customers: 'customers', dues: 'dues', discounts: 'offers' }
const features = computed(() => page.props.features || [])
// client er subscription (main site ar manager er jonno null)
const sub = computed(() => page.props.subscription)
const subText = computed(() => {
    if (!sub.value?.remind) return ''
    if (sub.value.waiting) return 'Your payment is waiting for approval.'
    if (sub.value.ended) return 'Your subscription has ended. Your website is off until you renew.'
    const d = sub.value.days
    return d === 0 ? 'Your plan ends today.' : `Your plan ends in ${d} ${d === 1 ? 'day' : 'days'}, on ${sub.value.until}.`
})
const subOpen = (label) => (label === 'My Plan' ? !!sub.value : !sub.value?.ended)
const inPlan = (label) => subOpen(label) && (!planNeeds[label] || planNeeds[label].some((x) => features.value.includes(x)))
const groupedMenu = computed(() =>
    groupedMenuAll.value
        .map((g) => ({ ...g, items: g.items.filter((i) => inPlan(i.label) && (!isManager.value || managerMenu.includes(i.label))) }))
        .filter((g) => g.items.length)
)
// sidebar er sequence: roj er kaj age, setup pore
const sections = [
    ['Overview', ['Dashboard']],
    ['Bookings', ['Book Slot', 'Bookings', 'Dues']],
    ['Marketing', ['Offers', 'Customers', 'SMS Alerts']],
    ['Finance', ['Shop', 'Income', 'Expenses', 'Reports']],
    ['Setup', ['Manage Grounds', 'Manage Sports', 'Manage Slots', 'Closed Dates', 'Gallery']],
    ['System', ['Staff', 'Users', 'Website Settings', 'My Plan']],
]
const groupedMenuAll = computed(() => sections.map(([title, labels]) => ({
    title,
    items: labels.map((label) => menuItems.find((i) => i.label === label)).filter(Boolean),
})))
</script>

<template>
    <Head>
        <template v-if="siteLogo">
            <link head-key="favicon" rel="icon" :type="siteLogoType" :href="siteLogo" />
            <link head-key="favicon-shortcut" rel="shortcut icon" :href="siteLogo" />
        </template>
        <link head-key="manifest" rel="manifest" href="/manifest.webmanifest" />
        <link head-key="apple-icon" rel="apple-touch-icon" href="/icons/icon-192.png" />
    </Head>
    <ToastHost />

    <div class="min-h-screen bg-slate-100 dark:bg-slate-950">
        <!-- Mobile overlay -->
        <div
            v-if="sidebarOpen"
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/70 backdrop-blur-sm lg:hidden"
        ></div>

        <!-- ================= SIDEBAR ================= -->
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col overflow-hidden border-r border-white/[0.07] bg-gradient-to-b from-[#0d1428] via-[#0a0f1e] to-[#060a15] text-white shadow-2xl shadow-black/60 transition-transform duration-300 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- ambient glows -->
            <div class="pointer-events-none absolute inset-x-0 top-0 h-44 bg-gradient-to-b from-brand-500/[0.14] via-brand-500/[0.04] to-transparent"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-16 h-56 w-56 rounded-full bg-brand-600/10 blur-3xl"></div>

            <!-- Brand -->
            <div class="relative flex h-16 shrink-0 items-center justify-between border-b border-white/[0.07] px-5">
                <Link href="/dashboard" class="group flex min-w-0 items-center gap-3">
                    <div
                        v-if="siteLogo && !logoFailed"
                        class="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1.5 shadow-lg shadow-brand-500/10 ring-1 ring-white/20 transition group-hover:ring-brand-400/60"
                    >
                        <img :src="siteLogo" alt="Logo" class="h-full w-full object-contain" @error="logoFailed = true" />
                    </div>
                    <div
                        v-else
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 text-xs font-extrabold tracking-tight text-white shadow-lg shadow-brand-600/30 ring-1 ring-white/20"
                    >
                        {{ siteName.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || 'IB' }}
                    </div>

                    <div class="min-w-0 leading-tight">
                        <h1 class="truncate text-[13.5px] font-bold tracking-tight text-white">
                            {{ siteName }}
                        </h1>
                        <p class="mt-0.5 flex items-center gap-1.5 text-[9.5px] font-semibold uppercase tracking-[0.18em] text-brand-300/70">
                            <span class="h-1 w-1 rounded-full bg-emerald-400"></span>
                            Admin Panel
                        </p>
                    </div>
                </Link>

                <button
                    type="button"
                    @click="sidebarOpen = false"
                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-white/10 hover:text-white lg:hidden"
                    aria-label="Close sidebar"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Navigation (grouped) -->
            <nav
                ref="navRef"
                @scroll.passive="saveNavScroll"
                class="relative flex-1 overflow-y-auto px-3 py-5 [scrollbar-color:rgb(255_255_255/0.15)_transparent] [scrollbar-width:thin] [&::-webkit-scrollbar]:w-1 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:bg-white/10"
            >
                <div v-for="group in groupedMenu" :key="group.title" class="mb-5 last:mb-0">
                    <div class="mb-2 flex items-center gap-2 px-3">
                        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">
                            {{ group.title }}
                        </p>
                        <span class="h-px flex-1 bg-gradient-to-r from-white/10 to-transparent"></span>
                    </div>

                    <div class="space-y-1">
                        <template v-for="item in group.items" :key="item.label">
                            <!-- Reports: click = sub-menu open/close -->
                            <button
                                v-if="item.label === 'Reports'"
                                type="button"
                                @click="reportsOpen = !reportsOpen"
                                class="group relative flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left text-[13px] font-semibold transition-all duration-200"
                                :class="isCurrent(item.url)
                                    ? 'bg-gradient-to-r from-brand-600/30 via-brand-600/10 to-transparent text-white ring-1 ring-inset ring-brand-400/25'
                                    : 'text-slate-400 hover:bg-white/[0.05] hover:text-white'"
                            >
                                <span
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ring-1 transition-all duration-200"
                                    :class="isCurrent(item.url)
                                        ? 'bg-brand-500/20 text-brand-300 ring-brand-400/30'
                                        : 'bg-white/[0.03] text-slate-500 ring-white/[0.05] group-hover:bg-brand-500/10 group-hover:text-brand-300'"
                                >
                                    <svg class="h-[16px] w-[16px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="item.icon" /></svg>
                                </span>
                                <span class="truncate">{{ item.label }}</span>
                                <svg class="ml-auto h-3.5 w-3.5 text-slate-400 transition-transform duration-200" :class="reportsOpen ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </button>
                            <Link
                                v-else-if="route().has(item.route)"
                                :href="route(item.route)"
                                prefetch="hover"
                                :cache-for="8000"
                                @click="sidebarOpen = false"
                                class="group relative flex items-center gap-3 rounded-xl px-2.5 py-2 text-[13px] font-semibold transition-all duration-200"
                                :class="isCurrent(item.url)
                                    ? 'bg-gradient-to-r from-brand-600/30 via-brand-600/10 to-transparent text-white ring-1 ring-inset ring-brand-400/25'
                                    : 'text-slate-400 hover:bg-white/[0.05] hover:text-white'"
                            >
                                <!-- active indicator -->
                                <span
                                    v-if="isCurrent(item.url)"
                                    class="absolute -left-3 top-1/2 h-6 w-1 -translate-y-1/2 rounded-r-full bg-gradient-to-b from-brand-300 to-brand-600 shadow-[0_0_12px_rgb(var(--b500)/0.9)]"
                                ></span>

                                <!-- icon -->
                                <span
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition-all duration-200"
                                    :class="isCurrent(item.url)
                                        ? 'bg-brand-500/20 text-brand-300 shadow-inner shadow-brand-400/10 ring-1 ring-brand-400/30'
                                        : 'bg-white/[0.03] text-slate-500 ring-1 ring-white/[0.05] group-hover:bg-brand-500/10 group-hover:text-brand-300 group-hover:ring-brand-400/20'"
                                >
                                    <svg
                                        class="h-[16px] w-[16px]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path :d="item.icon" />
                                    </svg>
                                </span>

                                <span class="truncate">{{ item.label }}</span>

                                <!-- pending badge -->
                                <span
                                    v-if="item.route === 'admin.dues.index' && dueCount > 0"
                                    class="ml-auto inline-flex h-5 min-w-[1.35rem] items-center justify-center rounded-full bg-gradient-to-br from-amber-500 to-orange-600 px-1.5 text-[10px] font-bold tabular-nums text-white shadow-md shadow-amber-600/40 ring-2 ring-[#0a0f1e]"
                                    :title="`${dueCount} customer(s) have due`"
                                >
                                    {{ dueCount > 99 ? '99+' : dueCount }}
                                </span>
                                <span
                                    v-else-if="item.route === 'admin.bookings.index' && pendingCount > 0"
                                    class="ml-auto inline-flex h-5 min-w-[1.35rem] items-center justify-center rounded-full bg-gradient-to-br from-rose-500 to-rose-600 px-1.5 text-[10px] font-bold tabular-nums text-white shadow-md shadow-rose-600/40 ring-2 ring-[#0a0f1e]"
                                    :title="`${pendingCount} pending booking`"
                                >
                                    {{ badgeLabel }}
                                </span>

                                <!-- active chevron -->
                                <svg
                                    v-else-if="isCurrent(item.url)"
                                    class="ml-auto h-3.5 w-3.5 text-brand-300/70"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2.5"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                </svg>
                            </Link>

                            <!-- Reports sub-menu -->
                            <div
                                v-if="item.label === 'Reports' && reportsOpen"
                                class="ml-[22px] mt-1 space-y-0.5 border-l border-white/10 pl-3"
                            >
                                <Link
                                    v-for="sub in visibleReportLinks"
                                    :key="sub.type"
                                    :href="route('admin.reports.index', { type: sub.type })"
                                    @click="sidebarOpen = false"
                                    class="block truncate rounded-lg px-2.5 py-1.5 text-[12.5px] font-medium transition-colors"
                                    :class="currentReport === sub.type
                                        ? 'bg-brand-500/15 text-brand-200'
                                        : 'text-slate-400 hover:bg-white/[0.05] hover:text-white'"
                                >
                                    {{ sub.label }}
                                </Link>
                            </div>
                        </template>
                    </div>
                </div>
            </nav>

            <!-- Sidebar footer — only a small note, no user profile -->
            <div class="relative shrink-0 border-t border-white/[0.07] p-3">
                <div class="flex items-center gap-2.5 rounded-xl bg-white/[0.03] px-3 py-2.5 ring-1 ring-white/[0.06]">
                    <span class="relative flex h-2 w-2 shrink-0">
                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span>
                    </span>
                    <p class="truncate text-[10.5px] font-semibold text-slate-400">
                        v1.0 · Indoor Booking System
                    </p>
                </div>
            </div>
        </aside>

        <!-- Main content -->
        <div class="min-h-screen lg:pl-64" :style="{ '--bar': subText ? '36px' : '0px' }">
            <!-- Super admin ei client er panel dekhche -->
            <div v-if="page.props.clientView" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-900">
                You are viewing {{ page.props.clientView }}
                <a href="/leave-client-view" class="underline">Back to Super Admin</a>
            </div>
            <!-- Reminder ar topbar eksathe upore atke thake: taka na dewa porjonto scroll korleo reminder dekha jay -->
            <div class="sticky top-0 z-30">
            <!-- Subscription reminder: shesh 7 din, ar meyad shesh hole -->
            <div v-if="subText" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 px-4 py-2 text-center text-sm font-semibold"
                :class="sub.waiting ? 'bg-slate-200 text-slate-900 dark:bg-slate-700 dark:text-white' : sub.ended || sub.days <= 2 ? 'bg-rose-600 text-white' : 'bg-amber-300 text-slate-900'">
                {{ subText }}
                <Link v-if="!isCurrent('/admin/plan')" :href="route('admin.plan.index')" class="underline underline-offset-2">{{ sub.waiting ? 'See details' : 'Pay now' }}</Link>
            </div>
            <!-- Topbar -->
            <header
                class="border-b border-slate-200 bg-white/90 backdrop-blur-xl dark:border-slate-800 dark:bg-slate-900/90"
            >
                <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
                    <!-- Left: hamburger + page title -->
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            @click="sidebarOpen = !sidebarOpen"
                            class="rounded-lg p-2 text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 lg:hidden"
                            aria-label="Toggle sidebar"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>

                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-bold text-slate-800 dark:text-white sm:text-base">
                                Admin Dashboard
                            </h2>
                            <p class="hidden truncate text-[11px] text-slate-500 dark:text-slate-400 sm:block">
                                Manage your indoor booking system
                            </p>
                        </div>
                    </div>

                    <!-- Right: actions -->
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <!-- Pending quick alert -->
                        <Link
                            v-if="pendingCount > 0"
                            :href="route('admin.bookings.index')"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-rose-50 px-2 py-1.5 text-[11px] font-bold text-rose-600 ring-1 ring-rose-200 transition hover:bg-rose-100 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30 sm:px-2.5 sm:text-xs"
                            :title="`${pendingCount} pending bookings`"
                        >
                            <span class="relative flex h-2 w-2">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-500 opacity-75"></span>
                                <span class="relative inline-flex h-2 w-2 rounded-full bg-rose-500"></span>
                            </span>
                            {{ badgeLabel }} pending
                        </Link>

                        <!-- 🔔 Booking alerts (phone / laptop notification) -->
                        <PushToggle v-if="page.props.vapidPublicKey && features.includes('push')" :vapid-key="page.props.vapidPublicKey" />

                        <!-- Theme toggle -->
                        <button
                            type="button"
                            @click="toggleTheme"
                            class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                            :title="isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
                        >
                            <svg v-if="isDark" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <svg v-else class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                            </svg>
                        </button>

                        <!-- View Website -->
                        <Link
                            href="/"
                            target="_blank"
                            class="hidden h-9 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 sm:inline-flex"
                            title="View Website"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4 M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                            Website
                        </Link>

                        <!-- Divider -->
                        <div class="hidden h-6 w-px bg-slate-200 dark:bg-slate-700 sm:block"></div>

                        <!-- User dropdown -->
                        <div ref="userMenuRef" class="relative">
                            <button
                                type="button"
                                @click="userMenuOpen = !userMenuOpen"
                                class="flex items-center gap-2 rounded-lg py-1 pl-1 pr-1.5 transition hover:bg-slate-100 dark:hover:bg-slate-800 sm:pr-2"
                                :aria-expanded="userMenuOpen"
                            >
                                <img v-if="avatarUrl" :src="avatarUrl" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover ring-2 ring-white dark:ring-slate-900" />
                                <div v-else class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-xs font-bold uppercase text-white ring-2 ring-white dark:ring-slate-900">
                                    {{ (page.props.auth.user.name || 'A').charAt(0) }}
                                </div>
                                <div class="hidden min-w-0 text-left md:block">
                                    <p class="truncate text-xs font-bold text-slate-800 dark:text-white">
                                        {{ page.props.auth.user.name }}
                                    </p>
                                    <p class="truncate text-[10px] text-slate-500 dark:text-slate-400">
                                        {{ page.props.auth.user.email }}
                                    </p>
                                </div>
                                <svg class="hidden h-4 w-4 text-slate-400 transition md:block" :class="userMenuOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <!-- Dropdown -->
                            <Transition
                                enter-active-class="transition ease-out duration-150"
                                enter-from-class="opacity-0 -translate-y-1 scale-95"
                                enter-to-class="opacity-100 translate-y-0 scale-100"
                                leave-active-class="transition ease-in duration-100"
                                leave-from-class="opacity-100 translate-y-0 scale-100"
                                leave-to-class="opacity-0 -translate-y-1 scale-95"
                            >
                                <div
                                    v-if="userMenuOpen"
                                    class="absolute right-0 mt-2 w-64 origin-top-right rounded-xl border border-slate-200 bg-white shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-800"
                                >
                                    <!-- User info header -->
                                    <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3 dark:border-slate-700">
                                        <img v-if="avatarUrl" :src="avatarUrl" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover" />
                                        <div v-else class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-bold uppercase text-white">
                                            {{ (page.props.auth.user.name || 'A').charAt(0) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-bold text-slate-800 dark:text-white">
                                                {{ page.props.auth.user.name }}
                                            </p>
                                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                                {{ page.props.auth.user.email }}
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Actions -->
                                    <div class="p-1.5">
                                        <Link
                                            href="/"
                                            target="_blank"
                                            class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4 M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                            View Website
                                        </Link>

                                        <Link
                                            :href="route('admin.account.edit')"
                                            class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a4 4 0 11-8 0 4 4 0 018 0zM3 21v-1a6 6 0 016-6h2m4 3v-2a2 2 0 114 0v2m-5 0h6v4h-6z" />
                                            </svg>
                                            My profile
                                        </Link>

                                        <Link
                                            :href="route('logout')"
                                            method="post"
                                            as="button"
                                            class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4 M16 17l5-5-5-5 M21 12H9" />
                                            </svg>
                                            Logout
                                        </Link>
                                    </div>
                                </div>
                            </Transition>
                        </div>
                    </div>
                </div>
            </header>
            </div>

            <!-- Optional page heading -->
            <div v-if="$slots.header" class="px-4 pt-6 sm:px-6 lg:px-8">
                <div class="rounded-2xl border border-slate-200 bg-white px-6 py-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <slot name="header" />
                </div>
            </div>

            <!-- Page content -->
            <main class="p-4 sm:p-6 lg:p-8">
                <slot />
            </main>
        </div>
    </div>
</template>