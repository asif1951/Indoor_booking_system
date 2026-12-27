<script setup>
import { computed, reactive } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    today: String,
    type: { type: String, default: '' },
    grounds: { type: Array, default: () => [] },
    sports: { type: Array, default: () => [] },
    incomeCats: { type: Array, default: () => [] },
    expenseCats: { type: Array, default: () => [] },
})

const reports = [
    { type: 'bookings', title: 'Booking Report', desc: 'Every booking with customer, ground, time, payment and status.', icon: '📋', f: ['status', 'ground', 'sport', 'payment'] },
    { type: 'income', title: 'Income Report', desc: 'Booking income by payment method plus other income entries.', icon: '💰', f: ['incomeCat'] },
    { type: 'expenses', title: 'Expense Report', desc: 'All expenses with category-wise totals.', icon: '🧾', f: ['expenseCat'] },
    { type: 'daily', title: 'Daily Statement', desc: 'Day-by-day income, expense and net profit.', icon: '📅', f: [] },
    { type: 'monthly', title: 'Profit & Loss', desc: 'Month-by-month income, expense and net profit / loss.', icon: '📈', f: [] },
    { type: 'grounds', title: 'Ground & Sport Report', desc: 'Bookings and revenue for each ground and sport.', icon: '🏟️', f: [] },
    { type: 'shop', title: 'Shop Sales Report', desc: 'Water, drinks and other sales, with totals for each product.', icon: '🥤', f: ['payment'] },
    { type: 'customers', title: 'Customer Report', desc: 'Bookings, payments and due for each customer.', icon: '👥', f: [] },
    { type: 'dues', title: 'Due Report', desc: 'Confirmed bookings with money still to be collected.', icon: '⏳', f: ['ground'] },
    { type: 'discounts', title: 'Discount & Offer Report', desc: 'Every discount given, from offers and at collection.', icon: '🏷️', f: ['ground'] },
    { type: 'staff', title: 'Staff Report', desc: 'Staff list with salary totals (no date needed).', icon: '👔', f: ['staffStatus'], noDate: true },
]

const shown = computed(() => (props.type ? reports.filter((r) => r.type === props.type) : reports))
const has = (k) => shown.value.some((r) => r.f.includes(k))
const showDates = computed(() => shown.value.some((r) => !r.noDate))
const fmt = (d) => d.toISOString().slice(0, 10)
const base = () => new Date(props.today + 'T00:00:00Z')

const q = reactive({
    from: props.today.slice(0, 8) + '01',
    to: props.today,
    per_page: 50,
    status: '', ground_id: '', sport_id: '', payment_method: '',
    inc_cat: '', exp_cat: '', staff_status: '',
})

const presets = [
    ['Today', () => [fmt(base()), fmt(base())]],
    ['Yesterday', () => { const d = base(); d.setUTCDate(d.getUTCDate() - 1); return [fmt(d), fmt(d)] }],
    ['This week', () => { const d = base(); const s = new Date(d); s.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7)); const e = new Date(s); e.setUTCDate(s.getUTCDate() + 6); return [fmt(s), fmt(e)] }],
    ['This month', () => { const d = base(); return [fmt(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1))), fmt(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)))] }],
    ['Last month', () => { const d = base(); return [fmt(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() - 1, 1))), fmt(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 0)))] }],
    ['This year', () => { const y = base().getUTCFullYear(); return [y + '-01-01', y + '-12-31'] }],
]
const setPreset = (fn) => { [q.from, q.to] = fn() }

const visibleSports = computed(() => (q.ground_id ? props.sports.filter((s) => String(s.ground_id) === String(q.ground_id)) : props.sports))

const open = (r, print = false) => {
    const p = new URLSearchParams()
    if (!r.noDate) { p.set('from', q.from); p.set('to', q.to) }
    p.set('per_page', q.per_page)
    if (r.f.includes('status') && q.status) p.set('status', q.status)
    if (r.f.includes('ground') && q.ground_id) p.set('ground_id', q.ground_id)
    if (r.f.includes('sport') && q.sport_id) p.set('sport_id', q.sport_id)
    if (r.f.includes('payment') && q.payment_method) p.set('payment_method', q.payment_method)
    if (r.f.includes('incomeCat') && q.inc_cat) p.set('category_id', q.inc_cat)
    if (r.f.includes('expenseCat') && q.exp_cat) p.set('category_id', q.exp_cat)
    if (r.f.includes('staffStatus') && q.staff_status) p.set('status', q.staff_status)
    if (print) p.set('print', '1')
    window.open('/admin/reports/' + r.type + '?' + p.toString(), '_blank')
}

const input = 'h-10 w-full rounded-xl border border-stone-300 bg-stone-50 px-3.5 py-2 font-medium text-base text-stone-900 focus:bg-white focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100'
const sec = 'text-[11px] font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-400'
const selectArrow = 'appearance-none bg-no-repeat pr-9 [background-position:right_0.75rem_center] [background-size:1rem] bg-[url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27%2378716c%27 stroke-width=%272.5%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3E%3Cpath d=%27M6 9l6 6 6-6%27/%3E%3C/svg%3E")]'
const lbl = 'mb-1 block text-[10px] font-semibold uppercase tracking-wider text-stone-500 dark:text-slate-400'

const hasAnyFilter = computed(() => ['status', 'ground', 'sport', 'payment', 'incomeCat', 'expenseCat', 'staffStatus'].some((k) => has(k)))
const isActivePreset = (fn) => { const [f, t] = fn(); return q.from === f && q.to === t }
const resetFilters = () => {
    q.from = props.today.slice(0, 8) + '01'
    q.to = props.today
    q.per_page = 50
    Object.assign(q, { status: '', ground_id: '', sport_id: '', payment_method: '', inc_cat: '', exp_cat: '', staff_status: '' })
}
</script>

<template>
    <Head title="Reports" />
    <AuthenticatedLayout>
        <div class="-mt-3 space-y-4 sm:-mt-4 lg:-mt-5">
            <div>
                <h1 class="text-2xl font-extrabold text-stone-900 dark:text-white">Reports</h1>
                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                    Pick a period and filters, then open or print any report. Every printed page carries your logo as a watermark.
                </p>
            </div>

            <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700">
                <!-- Header -->
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-4 py-2 sm:px-5 dark:border-slate-800">
                    <div class="flex items-center gap-2">
                        <svg class="h-4 w-4 text-emerald-700 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18l-7 8v6l-4 2v-8L3 4z" /></svg>
                        <h2 class="text-sm font-bold text-stone-800 dark:text-white">Filters</h2>
                    </div>
                    <button type="button" @click="resetFilters" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-stone-500 transition hover:bg-stone-100 hover:text-stone-800 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white">Reset</button>
                </div>

                <div class="space-y-3 p-3 sm:p-4">
                    <!-- Period -->
                    <div v-if="showDates" class="space-y-2.5">
                        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                            <button v-for="p in presets" :key="p[0]" type="button" @click="setPreset(p[1])"
                                class="shrink-0 whitespace-nowrap rounded-full border px-3 py-1 text-xs font-semibold transition"
                                :class="isActivePreset(p[1])
                                    ? 'border-emerald-700 bg-emerald-700 text-white'
                                    : 'border-stone-200 bg-white text-stone-600 hover:border-emerald-600 hover:text-emerald-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300'">
                                {{ p[0] }}
                            </button>
                        </div>
                        <div class="grid grid-cols-1 gap-2.5 min-[480px]:grid-cols-2 lg:grid-cols-3">
                            <div><label :class="lbl">From</label><input v-model="q.from" type="date" :class="input" /></div>
                            <div><label :class="lbl">To</label><input v-model="q.to" type="date" :class="input" /></div>
                            <div class="min-[480px]:col-span-2 lg:col-span-1">
                                <label :class="lbl">Rows per page</label>
                                <select v-model="q.per_page" :class="[input, selectArrow]"><option :value="25">25 rows</option><option :value="50">50 rows</option><option :value="100">100 rows</option></select>
                            </div>
                        </div>
                    </div>

                    <!-- Filters -->
                    <div v-if="hasAnyFilter" :class="showDates ? 'border-t border-stone-100 pt-3 dark:border-slate-800' : ''">
                        <div class="grid grid-cols-1 gap-2.5 min-[480px]:grid-cols-2 lg:grid-cols-4">
                            <div v-if="has('status')">
                                <label :class="lbl">Booking status</label>
                                <select v-model="q.status" :class="[input, selectArrow]"><option value="">All</option><option value="confirmed">Confirmed</option><option value="pending">Pending</option><option value="cancelled">Cancelled</option></select>
                            </div>
                            <div v-if="has('ground')">
                                <label :class="lbl">Ground</label>
                                <select v-model="q.ground_id" :class="[input, selectArrow]" @change="q.sport_id = ''"><option value="">All</option><option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                            </div>
                            <div v-if="has('sport')">
                                <label :class="lbl">Sport</label>
                                <select v-model="q.sport_id" :class="[input, selectArrow]"><option value="">All</option><option v-for="s in visibleSports" :key="s.id" :value="s.id">{{ s.name }}</option></select>
                            </div>
                            <div v-if="has('payment')">
                                <label :class="lbl">Payment</label>
                                <select v-model="q.payment_method" :class="[input, selectArrow]"><option value="">All</option><option value="cash">Cash</option><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="rocket">Rocket</option><option v-if="type === 'bookings'" value="free">Free</option><option v-if="type === 'shop'" value="due">Due</option></select>
                            </div>
                            <div v-if="has('incomeCat')">
                                <label :class="lbl">Income category</label>
                                <select v-model="q.inc_cat" :class="[input, selectArrow]"><option value="">All</option><option v-for="c in incomeCats" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                            </div>
                            <div v-if="has('expenseCat')">
                                <label :class="lbl">Expense category</label>
                                <select v-model="q.exp_cat" :class="[input, selectArrow]"><option value="">All</option><option v-for="c in expenseCats" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                            </div>
                            <div v-if="has('staffStatus')">
                                <label :class="lbl">Staff status</label>
                                <select v-model="q.staff_status" :class="[input, selectArrow]"><option value="">All</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
                            </div>
                        </div>
                    </div>

                    <p v-if="!type" class="text-[11px] text-stone-500 dark:text-slate-400">Each filter applies only to the reports that use it. Category filters apply to the Income and Expense reports.</p>
                </div>
            </section>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="r in shown" :key="r.type"
                    class="flex flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700">
                    <div class="text-3xl">{{ r.icon }}</div>
                    <h2 class="mt-2 text-base font-bold text-stone-900 dark:text-white">{{ r.title }}</h2>
                    <p class="mt-1 flex-1 text-sm text-stone-500 dark:text-slate-400">{{ r.desc }}</p>
                    <div class="mt-4 flex gap-2">
                        <button type="button" @click="open(r)" class="flex-1 rounded-xl bg-stone-100 px-3 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-200 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700">View</button>
                        <button type="button" @click="open(r, true)" class="flex-1 rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Print</button>
                    </div>
                </article>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
