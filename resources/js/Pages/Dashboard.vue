<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import ShopOverview from '@/Components/ShopOverview.vue';

const isManager = computed(() => usePage().props.auth?.user?.role === 'manager');

const props = defineProps({
    filters:           Object,
    periodStats:       Object,
    quick:             Object,
    chart:             Array,
    statuses:          Object,
    payments:          Object,
    pendingList:       Array,
    recent:            Array,
    sportCounts:       { type: Array, default: () => [] },
    groundCounts:      { type: Array, default: () => [] },   // ✅ NEW: [{ ground_id, name, total, pending, confirmed }]
    expenseByCategory: { type: Array, default: () => [] },
    shop:              { type: Object, default: null },
    visitors:          { type: Object, default: () => ({ today: 0, week: 0, month: 0, year: 0, total: 0, days: [] }) },
});

const visitorTiles = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'Last 7 Days' },
    { key: 'month', label: 'This Month' },
    { key: 'year', label: 'This Year' },
    { key: 'total', label: 'Total' },
];
const visitorMax = computed(() => Math.max(1, ...(props.visitors?.days || []).map((d) => d.visits)));

const ranges = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'This Week' },
    { key: 'month', label: 'This Month' },
    { key: 'year', label: 'This Year' },
    { key: 'custom', label: 'Custom' },
];

const metric = ref('revenue');
const from = ref(props.filters.from);
const to = ref(props.filters.to);

const go = (data) =>
    router.get(route('dashboard'), data, { preserveState: true, preserveScroll: true });

const setRange = (key) => {
    if (key === 'custom') return go({ range: 'custom', from: from.value, to: to.value });
    go({ range: key });
};
const applyCustom = () => go({ range: 'custom', from: from.value, to: to.value });

const taka = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 });

const maxValue = computed(() =>
    Math.max(1, ...props.chart.map((c) => c[metric.value]))
);
const barHeight = (c) => Math.max(4, (c[metric.value] / maxValue.value) * 100);

const quickCardsAll = computed(() => [
    { key: 'today', title: 'Today', emoji: '☀️', grad: 'from-brand-400 to-brand-700', ...props.quick.today },
    { key: 'week', title: 'This Week', emoji: '🌴', grad: 'from-brand-400 to-brand-700', ...props.quick.week },
    { key: 'month', title: 'This Month', emoji: '📈', grad: 'from-brand-400 to-brand-700', ...props.quick.month },
    { key: 'year', title: 'This Year', emoji: '🌊', grad: 'from-brand-400 to-brand-700', ...props.quick.year },
]);
const quickCards = computed(() => (isManager.value ? quickCardsAll.value.filter((c) => c.key !== 'year') : quickCardsAll.value));

/* ---------- Sport Icons ---------- */
const sportIcons = {
    football: '⚽',
    cricket: '🏏',
    badminton: '🏸',
    tennis: '🎾',
    basketball: '🏀',
    volleyball: '🏐',
    futsal: '⚽',
    'table tennis': '🏓',
    swimming: '🏊',
};

function sportIcon(name) {
    if (!name) return '🏟️';
    return sportIcons[String(name).trim().toLowerCase()] || '🏟️';
}

// ✅ NEW: ground name (e.g. "Football Court") theke icon
function groundIcon(name) {
    const n = String(name || '').trim().toLowerCase();
    const key = Object.keys(sportIcons).find((k) => n.includes(k));
    return key ? sportIcons[key] : '🏟️';
}

/* ---------- Premium Donut Colors ---------- */
const donutPalette = [
    '#10b981', '#f59e0b', '#3b82f6', '#8b5cf6',
    '#ec4899', '#06b6d4', '#f97316', '#14b8a6',
];

const donutData = computed(() => {
    const total = props.sportCounts.reduce((s, x) => s + x.total, 0) || 0;
    return props.sportCounts.map((s, i) => ({
        ...s,
        color: donutPalette[i % donutPalette.length],
        percent: total > 0 ? (s.total / total) * 100 : 0,
    }));
});

const donutTotal = computed(() =>
    props.sportCounts.reduce((s, x) => s + x.total, 0)
);

// SVG donut arc calculation
const donutRadius = 70;
const donutStroke = 22;
const donutCircumference = 2 * Math.PI * donutRadius;
const donutSegments = computed(() => {
    let offset = 0;
    return donutData.value.map((s) => {
        const dash = (s.percent / 100) * donutCircumference;
        const seg = {
            ...s,
            dasharray: `${dash} ${donutCircumference - dash}`,
            dashoffset: -offset,
        };
        offset += dash;
        return seg;
    });
});

const hoveredSport = ref(null);

/* ---------- Bookings by ground donut (NEW) ---------- */
const groundPalette = [
    '#0ea5e9', '#22c55e', '#f43f5e', '#a855f7',
    '#eab308', '#14b8a6', '#f97316', '#6366f1',
];

const groundDonutData = computed(() => {
    const total = props.groundCounts.reduce((s, x) => s + x.total, 0) || 0;
    return props.groundCounts.map((g, i) => ({
        ...g,
        color: groundPalette[i % groundPalette.length],
        percent: total > 0 ? (g.total / total) * 100 : 0,
    }));
});

const groundDonutTotal = computed(() =>
    props.groundCounts.reduce((s, x) => s + x.total, 0)
);

const groundSegments = computed(() => {
    let offset = 0;
    return groundDonutData.value.map((s) => {
        const dash = (s.percent / 100) * donutCircumference;
        const seg = {
            ...s,
            dasharray: `${dash} ${donutCircumference - dash}`,
            dashoffset: -offset,
        };
        offset += dash;
        return seg;
    });
});

const hoveredGround = ref(null);

/* ---------- Expense category donut ---------- */
const expensePalette = [
    '#ef4444', '#f59e0b', '#3b82f6', '#8b5cf6',
    '#ec4899', '#06b6d4', '#f97316', '#14b8a6',
];

const expenseDonutData = computed(() => {
    const total = props.expenseByCategory.reduce((s, x) => s + x.amount, 0) || 0;
    return props.expenseByCategory.map((c, i) => ({
        ...c,
        color: c.color || expensePalette[i % expensePalette.length],
        percent: total > 0 ? (c.amount / total) * 100 : 0,
    }));
});

const expenseDonutTotal = computed(() =>
    props.expenseByCategory.reduce((s, x) => s + x.amount, 0)
);

const expenseSegments = computed(() => {
    let offset = 0;
    return expenseDonutData.value.map((s) => {
        const dash = (s.percent / 100) * donutCircumference;
        const seg = {
            ...s,
            dasharray: `${dash} ${donutCircumference - dash}`,
            dashoffset: -offset,
        };
        offset += dash;
        return seg;
    });
});

const hoveredExpense = ref(null);

const statusStyle = {
    confirmed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    pending: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    cancelled: 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
};
const statusBar = {
    confirmed: 'bg-emerald-500',
    pending: 'bg-amber-500',
    cancelled: 'bg-rose-500',
};
const totalStatus = computed(
    () => Object.values(props.statuses).reduce((a, b) => a + b, 0) || 1
);
const payTotal = computed(
    () => Object.values(props.payments).reduce((a, b) => a + b.revenue, 0) || 1
);
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div>
            <div class="w-full space-y-5 sm:space-y-6">

                <!-- ============ HEADER + PERIOD FILTER ============ -->
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">Dashboard</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Showing {{ filters.from }} to {{ filters.to }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-3 sm:items-end">
                        <div class="-mx-1 overflow-x-auto px-1 pb-1">
                            <div class="inline-flex gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                                <button
                                    v-for="r in ranges"
                                    :key="r.key"
                                    @click="setRange(r.key)"
                                    class="whitespace-nowrap rounded-lg px-3 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:px-4"
                                    :class="filters.range === r.key
                                        ? 'bg-brand-700 text-white shadow'
                                        : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'"
                                >
                                    {{ r.label }}
                                </button>
                            </div>
                        </div>

                        <div v-if="filters.range === 'custom'" class="flex flex-wrap items-center gap-2">
                            <input
                                v-model="from"
                                type="date"
                                class="min-w-0 flex-1 rounded-lg border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 focus:border-brand-600 focus:ring-brand-600 sm:flex-none dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200"
                            />
                            <span class="text-slate-400">to</span>
                            <input
                                v-model="to"
                                type="date"
                                class="min-w-0 flex-1 rounded-lg border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 focus:border-brand-600 focus:ring-brand-600 sm:flex-none dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200"
                            />
                            <button
                                @click="applyCustom"
                                class="w-full rounded-lg bg-slate-900 px-4 py-1.5 text-sm font-medium text-white transition hover:bg-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:w-auto dark:bg-emerald-600 dark:hover:bg-emerald-500"
                            >
                                Apply dates
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ============ MANAGER OVERVIEW ============ -->
                <div v-if="isManager" class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                    <a
                        href="#awaiting"
                        class="group rounded-2xl border border-amber-200 bg-amber-50 p-4 transition hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 sm:p-5 dark:border-amber-500/25 dark:bg-amber-500/5"
                    >
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 sm:text-sm dark:text-amber-200">Waiting for check</p>
                        <p class="mt-2 text-3xl font-extrabold text-amber-700 sm:text-4xl dark:text-amber-300">{{ periodStats.pendingCount }}</p>
                        <p class="mt-1 text-xs leading-snug text-amber-800/80 dark:text-amber-200/70">{{ taka(periodStats.pending) }} · tap to review</p>
                    </a>

                    <Link
                        v-if="($page.props.features || []).includes('dues')"
                        :href="route('admin.dues.index')"
                        class="group rounded-2xl border border-rose-200 bg-rose-50/70 p-4 transition hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 sm:p-5 dark:border-rose-500/25 dark:bg-rose-500/5"
                    >
                        <p class="text-xs font-semibold uppercase tracking-wide text-rose-800 sm:text-sm dark:text-rose-200">Due to collect</p>
                        <p class="mt-2 break-words text-3xl font-extrabold text-rose-700 sm:text-4xl dark:text-rose-300">{{ taka(periodStats.totalDue) }}</p>
                        <p class="mt-1 text-xs leading-snug text-rose-800/80 dark:text-rose-200/70">{{ periodStats.dueCount }} customer(s) · tap to collect</p>
                    </Link>

                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 sm:p-5 dark:border-emerald-500/25 dark:bg-emerald-500/5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800 sm:text-sm dark:text-emerald-200">Confirmed</p>
                        <p class="mt-2 text-3xl font-extrabold text-emerald-700 sm:text-4xl dark:text-emerald-300">{{ statuses.confirmed || 0 }}</p>
                        <p class="mt-1 text-xs leading-snug text-emerald-800/80 dark:text-emerald-200/70">bookings in this period</p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-700 dark:bg-slate-800">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-600 sm:text-sm dark:text-slate-300">Cancelled</p>
                        <p class="mt-2 text-3xl font-extrabold text-rose-600 sm:text-4xl dark:text-rose-400">{{ periodStats.cancelled }}</p>
                        <p class="mt-1 text-xs leading-snug text-slate-500 dark:text-slate-400">in this period</p>
                    </div>
                </div>

                <!-- ============ HERO: PERIOD RESULT ============ -->
                <div v-if="!isManager" class="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:gap-5">
                    <!-- Net profit panel -->
                    <div
                        v-if="!isManager"
                        class="relative overflow-hidden rounded-3xl p-5 text-white shadow-lg sm:p-7 lg:col-span-2"
                        :class="periodStats.netProfit >= 0 ? 'bg-gradient-to-br from-brand-700 to-brand-950' : 'bg-rose-900'"
                    >
                        <!-- pitch markings -->
                        <div class="pointer-events-none absolute -right-16 top-1/2 h-72 w-72 -translate-y-1/2 rounded-full border-2 border-white/10"></div>
                        <div class="pointer-events-none absolute right-[4.5rem] top-0 h-full w-px bg-white/10"></div>
                        <div class="pointer-events-none absolute -right-2 top-1/2 h-24 w-24 -translate-y-1/2 rounded-full border-2 border-white/10"></div>

                        <div class="relative">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-medium text-white/80">Net profit for this period</p>
                                <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold">
                                    {{ periodStats.netProfit >= 0 ? 'Profit' : 'Loss' }}
                                </span>
                            </div>
                            <p class="mt-2 break-words text-4xl font-extrabold tracking-tight sm:text-5xl">{{ taka(periodStats.netProfit) }}</p>

                            <!-- income vs expense split -->
                            <!-- ✅ NEW: bar now uses totalIncome (booking + other income) -->
                            <div class="mt-6 flex h-2.5 overflow-hidden rounded-full bg-white/15">
                                <div
                                    class="h-full bg-emerald-300 transition-all duration-700 motion-reduce:transition-none"
                                    :style="{ width: ((periodStats.totalIncome + periodStats.totalExpense) > 0 ? (periodStats.totalIncome / (periodStats.totalIncome + periodStats.totalExpense)) * 100 : 0) + '%' }"
                                ></div>
                                <div
                                    class="h-full bg-rose-300 transition-all duration-700 motion-reduce:transition-none"
                                    :style="{ width: ((periodStats.totalIncome + periodStats.totalExpense) > 0 ? (periodStats.totalExpense / (periodStats.totalIncome + periodStats.totalExpense)) * 100 : 0) + '%' }"
                                ></div>
                            </div>

                            <div class="mt-4 grid grid-cols-2 gap-4">
                                <div>
                                    <p class="flex items-center gap-2 text-xs text-white/75 sm:text-sm">
                                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-300"></span>
                                        Total income
                                    </p>
                                    <p class="mt-1 break-words text-lg font-bold sm:text-2xl">{{ taka(periodStats.totalIncome) }}</p>
                                    <!-- ✅ NEW: breakdown of income -->
                                    <p class="text-xs text-white/60">
                                        Booking {{ taka(periodStats.revenue) }} + Other {{ taka(periodStats.otherIncome) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="flex items-center gap-2 text-xs text-white/75 sm:text-sm">
                                        <span class="h-2.5 w-2.5 rounded-full bg-rose-300"></span>
                                        Total expense
                                    </p>
                                    <p class="mt-1 break-words text-lg font-bold sm:text-2xl">{{ taka(periodStats.totalExpense) }}</p>
                                    <p class="text-xs text-white/60">{{ periodStats.expenseCount }} records</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Needs attention -->
                    <div class="grid grid-cols-2 gap-4 lg:grid-cols-1 lg:gap-5">
                        <a
                            href="#awaiting"
                            class="group rounded-3xl border border-amber-200 bg-amber-50 p-4 transition hover:border-amber-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 sm:p-5 dark:border-amber-500/25 dark:bg-amber-500/5"
                        >
                            <p class="text-sm font-medium text-amber-900 dark:text-amber-200">Waiting for payment check</p>
                            <p class="mt-2 text-3xl font-extrabold text-amber-700 dark:text-amber-300">{{ periodStats.pendingCount }}</p>
                            <p class="mt-1 text-xs text-amber-800/80 dark:text-amber-200/70">
                                {{ taka(periodStats.pending) }} · tap to review
                            </p>
                        </a>

                        <div class="rounded-3xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-700 dark:bg-slate-800">
                            <p class="text-sm font-medium text-slate-600 dark:text-slate-300">Cancelled bookings</p>
                            <p class="mt-2 text-3xl font-extrabold text-rose-600 dark:text-rose-400">{{ periodStats.cancelled }}</p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">in this period</p>
                        </div>
                    </div>
                </div>

                <!-- ============ QUICK SNAPSHOT ============ -->
                <div>
                    <h2 class="mb-3 text-base font-semibold text-slate-800 dark:text-white">{{ isManager ? 'Collected snapshot' : 'Income snapshot' }}</h2>
                    <div class="grid grid-cols-2 gap-3 sm:gap-4" :class="isManager ? 'lg:grid-cols-3' : 'lg:grid-cols-4'">
                        <div
                            v-for="c in quickCards"
                            :key="c.key"
                            :class="isManager && c.key === 'month' ? 'col-span-2 sm:col-span-1' : ''"
                            class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 pt-5 shadow-sm sm:p-5 sm:pt-6 dark:border-slate-700 dark:bg-slate-800"
                        >
                            <div class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r" :class="c.grad"></div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-slate-600 dark:text-slate-300">{{ c.title }}</p>
                                <span class="text-xl" aria-hidden="true">{{ c.emoji }}</span>
                            </div>
                            <p class="mt-2 break-words text-xl font-bold tracking-tight text-slate-900 sm:text-2xl dark:text-white">{{ taka(c.revenue) }}</p>
                            <p class="mt-1 text-xs text-slate-500 sm:text-sm dark:text-slate-400">{{ c.bookings }} confirmed bookings</p>
                            <!-- ✅ NEW: other income line -->
                            <p v-if="c.otherIncome > 0 && !isManager" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                incl. {{ taka(c.otherIncome) }} other income
                            </p>
                            <p v-if="c.pendingCount > 0" class="mt-3 inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                {{ c.pendingCount }} pending · {{ taka(c.pending) }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ============ SHOP ============ -->
                <ShopOverview v-if="shop?.hasShop" :shop="shop" :filters="filters" />

                <!-- ============ ALL-TIME SUMMARY ============ -->
                <div v-if="!isManager" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <div class="flex flex-wrap items-baseline justify-between gap-1 px-5 pt-4">
                        <h3 class="font-semibold text-slate-800 dark:text-white">All-time summary</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Everything since the first booking</p>
                    </div>
                    <div class="mt-3 grid grid-cols-1 divide-y divide-slate-200 sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-slate-700">
                        <div class="px-5 py-4 sm:py-5">
                            <p class="text-sm text-emerald-700 dark:text-emerald-400">Revenue</p>
                            <p class="mt-1 break-words text-2xl font-bold text-slate-900 dark:text-white">{{ taka(periodStats.allTimeRevenue) }}</p>
                        </div>
                        <div class="px-5 py-4 sm:py-5">
                            <p class="text-sm text-rose-600 dark:text-rose-400">Expenses</p>
                            <p class="mt-1 break-words text-2xl font-bold text-slate-900 dark:text-white">{{ taka(periodStats.allTimeExpense) }}</p>
                        </div>
                        <div class="px-5 py-4 sm:py-5">
                            <p class="text-sm" :class="periodStats.allTimeProfit >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-red-600 dark:text-red-400'">
                                Net profit
                            </p>
                            <p class="mt-1 break-words text-2xl font-bold" :class="periodStats.allTimeProfit >= 0 ? 'text-brand-600 dark:text-brand-400' : 'text-red-600 dark:text-red-400'">
                                {{ taka(periodStats.allTimeProfit) }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ============ WEBSITE VISITORS ============ -->
                <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-slate-800 sm:text-lg dark:text-white">Website visitors</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Home page visitors (one count per person per day)</p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span> Live
                        </span>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        <div
                            v-for="t in visitorTiles"
                            :key="t.key"
                            class="rounded-2xl border border-slate-200 bg-slate-50 p-3 sm:p-4 dark:border-slate-700 dark:bg-slate-900/40"
                            :class="t.key === 'total' ? 'col-span-2 sm:col-span-1' : ''"
                        >
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ t.label }}</p>
                            <p class="mt-1 text-2xl font-extrabold tabular-nums text-slate-800 sm:text-3xl dark:text-white">{{ (visitors[t.key] || 0).toLocaleString('en-US') }}</p>
                        </div>
                    </div>

                    <div v-if="visitors.days && visitors.days.length" class="mt-5">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Last 7 days</p>
                        <div class="flex h-24 items-end gap-2 sm:h-28 sm:gap-3">
                            <div v-for="d in visitors.days" :key="d.date" class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                                <span class="text-[10px] font-bold tabular-nums text-slate-600 dark:text-slate-300">{{ d.visits }}</span>
                                <div
                                    class="w-full rounded-t-md bg-gradient-to-t from-brand-600 to-brand-400"
                                    :style="{ height: Math.max(4, (d.visits / visitorMax) * 100) + '%' }"
                                    :title="d.date + ': ' + d.visits"
                                ></div>
                                <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{ d.label }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============ DONUTS ============ -->
                <div v-if="sportCounts.length || groundCounts.length || (expenseByCategory.length && !isManager)" class="grid grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-2 2xl:grid-cols-3">

                    <!-- Bookings by sport -->
                    <div v-if="sportCounts.length" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-semibold text-slate-800 sm:text-lg dark:text-white">Bookings by sport</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Which sports are booked most in this period</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                {{ sportCounts.length }} {{ sportCounts.length === 1 ? 'sport' : 'sports' }}
                            </span>
                        </div>

                        <div class="flex flex-col items-center gap-6">
                            <div class="relative flex-shrink-0">
                                <svg
                                    viewBox="0 0 200 200"
                                    class="h-52 w-52 -rotate-90 sm:h-60 sm:w-60"
                                    aria-label="Bookings by sport"
                                >
                                    <circle cx="100" cy="100" :r="donutRadius" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-700" :stroke-width="donutStroke" />
                                    <circle
                                        v-for="(seg) in donutSegments"
                                        :key="seg.sport_id"
                                        cx="100"
                                        cy="100"
                                        :r="donutRadius"
                                        fill="none"
                                        :stroke="seg.color"
                                        :stroke-width="hoveredSport === seg.sport_id ? donutStroke + 4 : donutStroke"
                                        :stroke-dasharray="seg.dasharray"
                                        :stroke-dashoffset="seg.dashoffset"
                                        stroke-linecap="butt"
                                        class="cursor-pointer transition-all duration-300 motion-reduce:transition-none"
                                        :style="{
                                            opacity: hoveredSport && hoveredSport !== seg.sport_id ? 0.35 : 1,
                                            filter: hoveredSport === seg.sport_id ? `drop-shadow(0 0 6px ${seg.color}80)` : 'none',
                                        }"
                                        @mouseenter="hoveredSport = seg.sport_id"
                                        @mouseleave="hoveredSport = null"
                                    >
                                        <title>{{ seg.name }}: {{ seg.total }} bookings ({{ seg.percent.toFixed(1) }}%)</title>
                                    </circle>
                                </svg>
                                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span class="text-xs font-medium text-slate-400 dark:text-slate-500">
                                        {{ hoveredSport ? 'Sport' : 'Total' }}
                                    </span>
                                    <span class="mt-0.5 text-3xl font-black text-slate-800 dark:text-white sm:text-4xl">
                                        {{ hoveredSport
                                            ? (donutData.find(s => s.sport_id === hoveredSport)?.total ?? 0)
                                            : donutTotal
                                        }}
                                    </span>
                                    <span class="mt-0.5 max-w-[7rem] truncate text-xs font-medium text-slate-500 dark:text-slate-400">
                                        {{ hoveredSport
                                            ? (donutData.find(s => s.sport_id === hoveredSport)?.name ?? '')
                                            : 'bookings'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="w-full min-w-0">
                                <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    <div
                                        v-for="s in donutData"
                                        :key="s.sport_id"
                                        class="group flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 transition"
                                        :class="hoveredSport === s.sport_id
                                            ? 'border-slate-300 bg-slate-50 dark:border-slate-500 dark:bg-slate-700/50'
                                            : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-700/40'"
                                        @mouseenter="hoveredSport = s.sport_id"
                                        @mouseleave="hoveredSport = null"
                                    >
                                        <span class="h-3 w-3 flex-shrink-0 rounded-full" :style="{ backgroundColor: s.color }"></span>
                                        <span class="text-lg" aria-hidden="true">{{ sportIcon(s.name) }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ s.name }}</p>
                                            <div class="mt-0.5 flex flex-wrap gap-1 text-[10px] font-semibold">
                                                <span v-if="s.pending > 0" class="rounded-full bg-amber-100 px-1.5 py-0.5 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">{{ s.pending }}p</span>
                                                <span v-if="s.confirmed > 0" class="rounded-full bg-emerald-100 px-1.5 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">{{ s.confirmed }}c</span>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-base font-bold text-slate-800 dark:text-white">{{ s.total }}</p>
                                            <p class="text-[10px] font-medium text-slate-500 dark:text-slate-400">{{ s.percent.toFixed(0) }}%</p>
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-3 text-[11px] text-slate-400 dark:text-slate-500">p = pending, c = confirmed</p>
                            </div>
                        </div>
                    </div>

                    <!-- Expenses by category -->
                    <div v-if="expenseByCategory.length && !isManager" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-semibold text-slate-800 sm:text-lg dark:text-white">Expenses by category</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Where the money went in this period</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                {{ expenseByCategory.length }} {{ expenseByCategory.length === 1 ? 'category' : 'categories' }}
                            </span>
                        </div>

                        <div class="flex flex-col items-center gap-6">
                            <div class="relative flex-shrink-0">
                                <svg viewBox="0 0 200 200" class="h-52 w-52 -rotate-90 sm:h-60 sm:w-60" aria-label="Expenses by category">
                                    <circle cx="100" cy="100" :r="donutRadius" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-700" :stroke-width="donutStroke" />
                                    <circle
                                        v-for="(seg) in expenseSegments"
                                        :key="seg.expense_category_id"
                                        cx="100"
                                        cy="100"
                                        :r="donutRadius"
                                        fill="none"
                                        :stroke="seg.color"
                                        :stroke-width="hoveredExpense === seg.expense_category_id ? donutStroke + 4 : donutStroke"
                                        :stroke-dasharray="seg.dasharray"
                                        :stroke-dashoffset="seg.dashoffset"
                                        stroke-linecap="butt"
                                        class="cursor-pointer transition-all duration-300 motion-reduce:transition-none"
                                        :style="{
                                            opacity: hoveredExpense && hoveredExpense !== seg.expense_category_id ? 0.35 : 1,
                                            filter: hoveredExpense === seg.expense_category_id ? `drop-shadow(0 0 6px ${seg.color}80)` : 'none',
                                        }"
                                        @mouseenter="hoveredExpense = seg.expense_category_id"
                                        @mouseleave="hoveredExpense = null"
                                    >
                                        <title>{{ seg.name }}: {{ taka(seg.amount) }} ({{ seg.percent.toFixed(1) }}%)</title>
                                    </circle>
                                </svg>
                                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span class="text-xs font-medium text-slate-400 dark:text-slate-500">
                                        {{ hoveredExpense ? 'Category' : 'Total' }}
                                    </span>
                                    <span class="mt-0.5 text-2xl font-black text-slate-800 dark:text-white sm:text-3xl">
                                        {{ hoveredExpense
                                            ? taka(expenseDonutData.find(s => s.expense_category_id === hoveredExpense)?.amount ?? 0)
                                            : taka(expenseDonutTotal)
                                        }}
                                    </span>
                                    <span class="mt-0.5 max-w-[7rem] truncate text-xs font-medium text-slate-500 dark:text-slate-400">
                                        {{ hoveredExpense
                                            ? (expenseDonutData.find(s => s.expense_category_id === hoveredExpense)?.name ?? '')
                                            : 'expenses'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="w-full min-w-0">
                                <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    <div
                                        v-for="s in expenseDonutData"
                                        :key="s.expense_category_id"
                                        class="group flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 transition"
                                        :class="hoveredExpense === s.expense_category_id
                                            ? 'border-slate-300 bg-slate-50 dark:border-slate-500 dark:bg-slate-700/50'
                                            : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-700/40'"
                                        @mouseenter="hoveredExpense = s.expense_category_id"
                                        @mouseleave="hoveredExpense = null"
                                    >
                                        <span class="h-3 w-3 flex-shrink-0 rounded-full" :style="{ backgroundColor: s.color }"></span>
                                        <span class="text-lg" aria-hidden="true">{{ s.icon || '📋' }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ s.name }}</p>
                                            <p class="text-[10px] font-medium text-slate-500 dark:text-slate-400">{{ s.total }} records</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-sm font-bold text-rose-600 dark:text-rose-400">{{ taka(s.amount) }}</p>
                                            <p class="text-[10px] font-medium text-slate-500 dark:text-slate-400">{{ s.percent.toFixed(0) }}%</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ✅ NEW: Bookings by ground -->
                    <div v-if="groundCounts.length" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 xl:col-span-2 2xl:col-span-1 dark:border-slate-700 dark:bg-slate-800">
                        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-semibold text-slate-800 sm:text-lg dark:text-white">Bookings by ground</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Which grounds are booked most in this period</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                {{ groundCounts.length }} {{ groundCounts.length === 1 ? 'ground' : 'grounds' }}
                            </span>
                        </div>

                        <div class="flex flex-col items-center gap-6">
                            <div class="relative flex-shrink-0">
                                <svg
                                    viewBox="0 0 200 200"
                                    class="h-52 w-52 -rotate-90 sm:h-60 sm:w-60"
                                    aria-label="Bookings by ground"
                                >
                                    <circle cx="100" cy="100" :r="donutRadius" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-700" :stroke-width="donutStroke" />
                                    <circle
                                        v-for="(seg) in groundSegments"
                                        :key="seg.ground_id"
                                        cx="100"
                                        cy="100"
                                        :r="donutRadius"
                                        fill="none"
                                        :stroke="seg.color"
                                        :stroke-width="hoveredGround === seg.ground_id ? donutStroke + 4 : donutStroke"
                                        :stroke-dasharray="seg.dasharray"
                                        :stroke-dashoffset="seg.dashoffset"
                                        stroke-linecap="butt"
                                        class="cursor-pointer transition-all duration-300 motion-reduce:transition-none"
                                        :style="{
                                            opacity: hoveredGround && hoveredGround !== seg.ground_id ? 0.35 : 1,
                                            filter: hoveredGround === seg.ground_id ? `drop-shadow(0 0 6px ${seg.color}80)` : 'none',
                                        }"
                                        @mouseenter="hoveredGround = seg.ground_id"
                                        @mouseleave="hoveredGround = null"
                                    >
                                        <title>{{ seg.name }}: {{ seg.total }} bookings ({{ seg.percent.toFixed(1) }}%)</title>
                                    </circle>
                                </svg>
                                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span class="text-xs font-medium text-slate-400 dark:text-slate-500">
                                        {{ hoveredGround ? 'Ground' : 'Total' }}
                                    </span>
                                    <span class="mt-0.5 text-3xl font-black text-slate-800 dark:text-white sm:text-4xl">
                                        {{ hoveredGround
                                            ? (groundDonutData.find(g => g.ground_id === hoveredGround)?.total ?? 0)
                                            : groundDonutTotal
                                        }}
                                    </span>
                                    <span class="mt-0.5 max-w-[7rem] truncate text-xs font-medium text-slate-500 dark:text-slate-400">
                                        {{ hoveredGround
                                            ? (groundDonutData.find(g => g.ground_id === hoveredGround)?.name ?? '')
                                            : 'bookings'
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="w-full min-w-0">
                                <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                    <div
                                        v-for="g in groundDonutData"
                                        :key="g.ground_id"
                                        class="group flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 transition"
                                        :class="hoveredGround === g.ground_id
                                            ? 'border-slate-300 bg-slate-50 dark:border-slate-500 dark:bg-slate-700/50'
                                            : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-700/40'"
                                        @mouseenter="hoveredGround = g.ground_id"
                                        @mouseleave="hoveredGround = null"
                                    >
                                        <span class="h-3 w-3 flex-shrink-0 rounded-full" :style="{ backgroundColor: g.color }"></span>
                                        <span class="text-lg" aria-hidden="true">{{ groundIcon(g.name) }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ g.name }}</p>
                                            <div class="mt-0.5 flex flex-wrap gap-1 text-[10px] font-semibold">
                                                <span v-if="g.pending > 0" class="rounded-full bg-amber-100 px-1.5 py-0.5 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">{{ g.pending }}p</span>
                                                <span v-if="g.confirmed > 0" class="rounded-full bg-emerald-100 px-1.5 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">{{ g.confirmed }}c</span>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-base font-bold text-slate-800 dark:text-white">{{ g.total }}</p>
                                            <p class="text-[10px] font-medium text-slate-500 dark:text-slate-400">{{ g.percent.toFixed(0) }}%</p>
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-3 text-[11px] text-slate-400 dark:text-slate-500">p = pending, c = confirmed</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============ CHART + SIDE PANELS ============ -->
                <div class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-3">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 lg:col-span-2 dark:border-slate-700 dark:bg-slate-800">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 sm:mb-6">
                            <div>
                                <h3 class="font-semibold text-slate-800 dark:text-white">Booking overview</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Confirmed bookings only. Hover a bar for details.</p>
                            </div>
                            <div class="flex rounded-lg bg-slate-100 p-1 dark:bg-slate-700">
                                <button
                                    v-for="m in ['revenue', 'bookings']"
                                    :key="m"
                                    @click="metric = m"
                                    class="rounded-md px-3 py-1 text-xs font-medium capitalize transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                                    :class="metric === m
                                        ? 'bg-white text-brand-700 shadow dark:bg-slate-900 dark:text-brand-300'
                                        : 'text-slate-500 dark:text-slate-400'"
                                >
                                    {{ m === 'revenue' ? 'Income' : 'Bookings' }}
                                </button>
                            </div>
                        </div>

                        <div v-if="chart.length" class="overflow-x-auto pt-8">
                            <div class="flex h-52 items-end gap-2 border-b border-slate-200 sm:h-64 dark:border-slate-700" :style="{ minWidth: chart.length * 38 + 'px' }">
                                <div
                                    v-for="c in chart"
                                    :key="c.label"
                                    class="group relative flex h-full flex-1 flex-col justify-end"
                                >
                                    <div class="pointer-events-none absolute -top-1 left-1/2 z-10 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-lg bg-slate-900 px-2 py-1 text-xs text-white opacity-0 shadow-lg transition group-hover:opacity-100 dark:bg-slate-950">
                                        {{ taka(c.revenue) }} · {{ c.bookings }} bookings
                                    </div>
                                    <div class="w-full rounded-t-md bg-brand-600 transition-all duration-700 ease-out group-hover:bg-amber-500 motion-reduce:transition-none dark:bg-brand-500" :style="{ height: barHeight(c) + '%' }"></div>
                                </div>
                            </div>
                            <div class="mt-2 flex gap-2" :style="{ minWidth: chart.length * 38 + 'px' }">
                                <span v-for="c in chart" :key="'l-' + c.label" class="block flex-1 truncate text-center text-[10px] text-slate-500 dark:text-slate-400">{{ c.label }}</span>
                            </div>
                        </div>
                        <div v-else class="flex h-52 flex-col items-center justify-center gap-1 text-center sm:h-64">
                            <p class="text-sm font-medium text-slate-500 dark:text-slate-400">No confirmed bookings in this period</p>
                            <p class="text-xs text-slate-400 dark:text-slate-500">Try a longer range like This Month or This Year.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:gap-6 md:grid-cols-2 lg:grid-cols-1">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                            <h3 class="mb-4 font-semibold text-slate-800 dark:text-white">Booking status</h3>
                            <div class="space-y-4">
                                <div v-for="(count, s) in statuses" :key="s">
                                    <div class="mb-1 flex justify-between text-sm">
                                        <span class="capitalize text-slate-600 dark:text-slate-300">{{ s }}</span>
                                        <span class="font-medium text-slate-800 dark:text-white">{{ count }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                        <div class="h-full rounded-full transition-all duration-700 motion-reduce:transition-none" :class="statusBar[s] || 'bg-slate-400'" :style="{ width: (count / totalStatus) * 100 + '%' }"></div>
                                    </div>
                                </div>
                                <p v-if="!Object.keys(statuses).length" class="text-sm text-slate-400">No bookings in this period</p>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                            <h3 class="mb-4 font-semibold text-slate-800 dark:text-white">Income by payment method</h3>
                            <div class="space-y-4">
                                <div v-for="(p, name) in payments" :key="name">
                                    <div class="mb-1 flex justify-between gap-2 text-sm">
                                        <span class="capitalize text-slate-600 dark:text-slate-300">{{ name }} ({{ p.count }})</span>
                                        <span class="font-medium text-slate-800 dark:text-white">{{ taka(p.revenue) }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                        <div class="h-full rounded-full bg-brand-600 transition-all duration-700 motion-reduce:transition-none dark:bg-brand-500" :style="{ width: (p.revenue / payTotal) * 100 + '%' }"></div>
                                    </div>
                                </div>
                                <p v-if="!Object.keys(payments).length" class="text-sm text-slate-400">No confirmed payments yet</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============ DUE (advance diye booking, baki taka) ============ -->
                <Link v-if="periodStats.dueCount > 0" :href="route('admin.dues.index')"
                    class="flex items-center justify-between gap-4 rounded-2xl border border-rose-200 bg-rose-50/70 px-4 py-4 shadow-sm transition hover:bg-rose-50 sm:px-6 dark:border-rose-500/20 dark:bg-rose-500/5">
                    <div>
                        <h3 class="font-semibold text-rose-900 dark:text-rose-200">Due to collect</h3>
                        <p class="text-sm text-rose-800/80 dark:text-rose-200/60">{{ periodStats.dueCount }} customer(s) paid only an advance. It counts as income once you collect it.</p>
                    </div>
                    <p class="shrink-0 text-xl font-extrabold text-rose-700 sm:text-2xl dark:text-rose-300">{{ taka(periodStats.totalDue) }}</p>
                </Link>

                <!-- ============ AWAITING CONFIRMATION ============ -->
                <div id="awaiting" class="scroll-mt-6 overflow-hidden rounded-2xl border border-amber-200 bg-amber-50/60 shadow-sm dark:border-amber-500/20 dark:bg-amber-500/5">
                    <div class="flex flex-col gap-4 border-b border-amber-200 px-4 py-4 sm:px-6 sm:py-5 lg:flex-row lg:items-center lg:justify-between dark:border-amber-500/20">
                        <div>
                            <h3 class="font-semibold text-amber-900 dark:text-amber-200">Awaiting confirmation</h3>
                            <p class="text-sm text-amber-800/80 dark:text-amber-200/60">
                                These are not counted as income until the payment is verified.
                            </p>
                        </div>
                        <div class="grid grid-cols-3 gap-3 sm:gap-6 lg:text-right">
                            <div>
                                <p class="text-xs text-amber-800/80 dark:text-amber-200/60">Pending (this period)</p>
                                <p class="mt-1 break-words text-lg font-bold text-amber-700 sm:text-2xl dark:text-amber-300">{{ taka(periodStats.pending) }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-amber-800/80 dark:text-amber-200/60">Pending (all dates)</p>
                                <p class="mt-1 break-words text-lg font-bold text-amber-700 sm:text-2xl dark:text-amber-300">{{ taka(periodStats.totalPending) }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-amber-800/80 dark:text-amber-200/60">Bookings</p>
                                <p class="mt-1 text-lg font-bold text-amber-700 sm:text-2xl dark:text-amber-300">{{ periodStats.pendingCount }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="divide-y divide-amber-200/70 md:hidden dark:divide-amber-500/10">
                        <div v-for="b in pendingList" :key="b.id" class="space-y-2 bg-white/60 px-4 py-4 text-sm text-slate-700 dark:bg-transparent dark:text-slate-200">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ b.customer_name }}</p>
                                    <p class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ b.booking_code }}</p>
                                </div>
                                <p class="shrink-0 font-semibold">{{ taka(b.price) }}</p>
                            </div>
                            <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <span>Phone: {{ b.customer_phone }}</span>
                                <span>Date: {{ b.booking_date }}</span>
                                <span class="capitalize">Method: {{ b.payment_method || '—' }}</span>
                                <span class="break-all font-mono">Trx: {{ b.transaction_id || '—' }}</span>
                            </div>
                        </div>
                        <p v-if="!pendingList.length" class="px-4 py-8 text-center text-sm text-amber-800/70 dark:text-amber-200/60">
                            All clear. Nothing is waiting for confirmation.
                        </p>
                    </div>

                    <div class="hidden overflow-x-auto bg-white/60 md:block dark:bg-transparent">
                        <table class="w-full whitespace-nowrap text-left text-sm">
                            <thead class="text-xs font-medium text-amber-800/80 dark:text-amber-200/60">
                                <tr>
                                    <th class="px-4 py-3 lg:px-6">Code</th>
                                    <th class="px-4 py-3 lg:px-6">Customer</th>
                                    <th class="px-4 py-3 lg:px-6">Phone</th>
                                    <th class="px-4 py-3 lg:px-6">Date</th>
                                    <th class="px-4 py-3 lg:px-6">Method</th>
                                    <th class="px-4 py-3 lg:px-6">Transaction ID</th>
                                    <th class="px-4 py-3 lg:px-6">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-amber-200/70 dark:divide-amber-500/10">
                                <tr v-for="b in pendingList" :key="b.id" class="text-slate-700 transition hover:bg-amber-100/50 dark:text-slate-200 dark:hover:bg-amber-500/10">
                                    <td class="px-4 py-3 font-mono text-xs lg:px-6">{{ b.booking_code }}</td>
                                    <td class="px-4 py-3 font-medium lg:px-6">{{ b.customer_name }}</td>
                                    <td class="px-4 py-3 lg:px-6">{{ b.customer_phone }}</td>
                                    <td class="px-4 py-3 lg:px-6">{{ b.booking_date }}</td>
                                    <td class="px-4 py-3 capitalize lg:px-6">{{ b.payment_method || '—' }}</td>
                                    <td class="px-4 py-3 font-mono text-xs lg:px-6">{{ b.transaction_id || '—' }}</td>
                                    <td class="px-4 py-3 font-semibold lg:px-6">{{ taka(b.price) }}</td>
                                </tr>
                                <tr v-if="!pendingList.length">
                                    <td colspan="7" class="px-6 py-8 text-center text-amber-800/70 dark:text-amber-200/60">
                                        All clear. Nothing is waiting for confirmation.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ============ RECENT BOOKINGS ============ -->
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <div class="border-b border-slate-200 px-4 py-4 sm:px-6 dark:border-slate-700">
                        <h3 class="font-semibold text-slate-800 dark:text-white">Recent bookings</h3>
                    </div>

                    <div class="divide-y divide-slate-100 md:hidden dark:divide-slate-700">
                        <div v-for="b in recent" :key="b.id" class="space-y-2 px-4 py-4 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-800 dark:text-slate-100">{{ b.customer_name }}</p>
                                    <p class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ b.booking_code }}</p>
                                </div>
                                <p class="shrink-0 font-semibold" :class="b.status === 'confirmed' ? 'text-slate-800 dark:text-white' : 'text-slate-400 line-through dark:text-slate-500'">
                                    {{ taka(b.price) }}
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 dark:text-slate-300">
                                <span>{{ b.booking_date }} · <span class="capitalize">{{ b.payment_method || '—' }}</span></span>
                                <span class="rounded-full px-2.5 py-1 text-xs font-medium capitalize" :class="statusStyle[b.status]">{{ b.status }}</span>
                            </div>
                        </div>
                        <p v-if="!recent.length" class="px-4 py-8 text-center text-sm text-slate-400">No bookings yet. New bookings will show up here.</p>
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full whitespace-nowrap text-left text-sm">
                            <thead class="bg-slate-50 text-xs font-medium text-slate-500 dark:bg-slate-900/40 dark:text-slate-400">
                                <tr>
                                    <th class="px-4 py-3 lg:px-6">Code</th>
                                    <th class="px-4 py-3 lg:px-6">Customer</th>
                                    <th class="px-4 py-3 lg:px-6">Date</th>
                                    <th class="px-4 py-3 lg:px-6">Payment</th>
                                    <th class="px-4 py-3 lg:px-6">Amount</th>
                                    <th class="px-4 py-3 lg:px-6">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                                <tr v-for="b in recent" :key="b.id" class="transition hover:bg-slate-50 dark:hover:bg-slate-700/40">
                                    <td class="px-4 py-3 font-mono text-xs text-slate-500 lg:px-6 dark:text-slate-400">{{ b.booking_code }}</td>
                                    <td class="px-4 py-3 font-medium text-slate-800 lg:px-6 dark:text-slate-100">{{ b.customer_name }}</td>
                                    <td class="px-4 py-3 text-slate-600 lg:px-6 dark:text-slate-300">{{ b.booking_date }}</td>
                                    <td class="px-4 py-3 capitalize text-slate-600 lg:px-6 dark:text-slate-300">{{ b.payment_method || '—' }}</td>
                                    <td class="px-4 py-3 font-semibold lg:px-6" :class="b.status === 'confirmed' ? 'text-slate-800 dark:text-white' : 'text-slate-400 line-through dark:text-slate-500'">
                                        {{ taka(b.price) }}
                                    </td>
                                    <td class="px-4 py-3 lg:px-6">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-medium capitalize" :class="statusStyle[b.status]">{{ b.status }}</span>
                                    </td>
                                </tr>
                                <tr v-if="!recent.length">
                                    <td colspan="6" class="px-6 py-8 text-center text-slate-400">No bookings yet. New bookings will show up here.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>