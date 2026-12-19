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

const input = 'w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100'
const lbl = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-slate-400'
</script>

<template>
    <Head title="Reports" />
    <AuthenticatedLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-extrabold text-stone-900 dark:text-white">Reports</h1>
                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                    Pick a period and filters, then open or print any report. Every printed page carries your logo as a watermark.
                </p>
            </div>

            <section class="space-y-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700">
                <div v-if="showDates" class="flex flex-wrap gap-2">
                    <button v-for="p in presets" :key="p[0]" type="button" @click="setPreset(p[1])"
                        class="rounded-full bg-stone-100 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-emerald-100 hover:text-emerald-800 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-emerald-500/20">
                        {{ p[0] }}
                    </button>
                </div>
                <div v-if="showDates" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label :class="lbl">From</label><input v-model="q.from" type="date" :class="input" /></div>
                    <div><label :class="lbl">To</label><input v-model="q.to" type="date" :class="input" /></div>
                    <div>
                        <label :class="lbl">Rows per page</label>
                        <select v-model="q.per_page" :class="input"><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option></select>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div v-if="has('status')">
                        <label :class="lbl">Booking status</label>
                        <select v-model="q.status" :class="input"><option value="">All</option><option value="confirmed">Confirmed</option><option value="pending">Pending</option><option value="cancelled">Cancelled</option></select>
                    </div>
                    <div v-if="has('ground')">
                        <label :class="lbl">Ground</label>
                        <select v-model="q.ground_id" :class="input" @change="q.sport_id = ''"><option value="">All</option><option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                    </div>
                    <div v-if="has('sport')">
                        <label :class="lbl">Sport</label>
                        <select v-model="q.sport_id" :class="input"><option value="">All</option><option v-for="s in visibleSports" :key="s.id" :value="s.id">{{ s.name }}</option></select>
                    </div>
                    <div v-if="has('payment')">
                        <label :class="lbl">Payment</label>
                        <select v-model="q.payment_method" :class="input"><option value="">All</option><option value="cash">Cash</option><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="rocket">Rocket</option></select>
                    </div>
                    <div v-if="has('incomeCat')">
                        <label :class="lbl">Income category</label>
                        <select v-model="q.inc_cat" :class="input"><option value="">All</option><option v-for="c in incomeCats" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div v-if="has('expenseCat')">
                        <label :class="lbl">Expense category</label>
                        <select v-model="q.exp_cat" :class="input"><option value="">All</option><option v-for="c in expenseCats" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </div>
                    <div v-if="has('staffStatus')">
                        <label :class="lbl">Staff status</label>
                        <select v-model="q.staff_status" :class="input"><option value="">All</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
                    </div>
                </div>
                <p class="text-xs text-stone-500 dark:text-slate-400">Each filter applies only to the reports that use it. Category filters apply to the Income and Expense reports.</p>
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
