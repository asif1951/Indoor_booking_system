<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    today:     { type: String, default: '' },
    filters:   { type: Object, default: () => ({ from: '', to: '' }) },
    summary:   { type: Object, default: () => ({ total: 0, booking_total: 0, booking_count: 0, other_total: 0, other_count: 0 }) },
    breakdown: { type: Array,  default: () => [] },
    payments:  { type: Array,  default: () => [] },
    incomes:   { type: Object, required: true },
    sources:   { type: Array,  default: () => [] },
})

const page = usePage()
const flashSuccess = computed(() => page.props.flash?.success || '')

/* ---------- Filter ---------- */
const from = ref(props.filters.from)
const to   = ref(props.filters.to)

function applyFilters() {
    router.get(
        route('admin.income.index'),
        { from: from.value || undefined, to: to.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true }
    )
}

function setRange(type) {
    const t = props.today || new Date().toISOString().slice(0, 10)
    if (type === 'today') {
        from.value = t
        to.value = t
    } else if (type === 'month') {
        const [y, m] = t.split('-').map(Number)
        const last = new Date(y, m, 0).getDate()
        from.value = `${y}-${String(m).padStart(2, '0')}-01`
        to.value = `${y}-${String(m).padStart(2, '0')}-${String(last).padStart(2, '0')}`
    } else if (type === 'year') {
        const y = t.split('-')[0]
        from.value = `${y}-01-01`
        to.value = `${y}-12-31`
    }
    applyFilters()
}

/* ---------- Helpers ---------- */
const money = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 })
const pct = (n) => {
    const total = Number(props.summary.total) || 0
    return total > 0 ? Math.round((Number(n) / total) * 100) : 0
}
const formatDate = (d) => {
    if (!d) return '—'
    try {
        return new Date(String(d).slice(0, 10) + 'T00:00:00').toLocaleDateString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric',
        })
    } catch (e) {
        return d
    }
}

/* ---------- Add / Edit modal ---------- */
const showModal = ref(false)
const editingId = ref(null)

const form = useForm({
    source: '',
    title: '',
    amount: '',
    income_date: props.today,
    note: '',
})

function openCreate() {
    editingId.value = null
    form.reset()
    form.clearErrors()
    form.income_date = props.today
    showModal.value = true
}

function openEdit(row) {
    editingId.value = row.id
    form.clearErrors()
    form.source = row.source
    form.title = row.title || ''
    form.amount = row.amount
    form.income_date = String(row.income_date).slice(0, 10)
    form.note = row.note || ''
    showModal.value = true
}

function closeModal() {
    if (form.processing) return
    showModal.value = false
}

function submit() {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            form.reset()
        },
    }
    if (editingId.value) {
        form.put(route('admin.income.update', editingId.value), opts)
    } else {
        form.post(route('admin.income.store'), opts)
    }
}

function remove(row) {
    if (!confirm(`Delete this income (${row.source} — ${money(row.amount)})?`)) return
    router.delete(route('admin.income.destroy', row.id), { preserveScroll: true })
}
</script>

<template>
    <Head title="Income" />

    <AuthenticatedLayout>
        <div class="w-full space-y-5 sm:space-y-6 lg:space-y-8">
            <!-- Header -->
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Income</h1>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Confirmed bookings + other income, from {{ formatDate(filters.from) }} to {{ formatDate(filters.to) }}
                    </p>
                </div>
                <button
                    type="button"
                    @click="openCreate"
                    class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white shadow-md shadow-blue-600/30 transition hover:bg-blue-700"
                >
                    + Add income
                </button>
            </div>

            <div
                v-if="flashSuccess"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
            >
                {{ flashSuccess }}
            </div>

            <!-- Date filter -->
            <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm lg:flex-row lg:items-end lg:justify-between dark:border-slate-700 dark:bg-slate-800">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">From</label>
                        <input
                            v-model="from"
                            type="date"
                            @change="applyFilters"
                            class="rounded-lg border border-slate-200 bg-transparent px-3 py-2 text-sm font-semibold text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">To</label>
                        <input
                            v-model="to"
                            type="date"
                            @change="applyFilters"
                            class="rounded-lg border border-slate-200 bg-transparent px-3 py-2 text-sm font-semibold text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                        />
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="setRange('today')" class="rounded-full border border-slate-200 px-4 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">Today</button>
                    <button type="button" @click="setRange('month')" class="rounded-full border border-slate-200 px-4 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">This month</button>
                    <button type="button" @click="setRange('year')" class="rounded-full border border-slate-200 px-4 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">This year</button>
                </div>
            </div>

            <!-- Summary cards -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-5 shadow-sm dark:border-emerald-500/20 dark:bg-emerald-500/5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700/80 dark:text-emerald-300/70">Total income</p>
                    <p class="mt-2 text-2xl font-extrabold tabular-nums text-emerald-600 dark:text-emerald-400">{{ money(summary.total) }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">From bookings</p>
                    <p class="mt-2 text-2xl font-extrabold tabular-nums text-slate-800 dark:text-white">{{ money(summary.booking_total) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ summary.booking_count }} confirmed slot{{ summary.booking_count === 1 ? '' : 's' }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Other income</p>
                    <p class="mt-2 text-2xl font-extrabold tabular-nums text-slate-800 dark:text-white">{{ money(summary.other_total) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ summary.other_count }} entr{{ summary.other_count === 1 ? 'y' : 'ies' }}</p>
                </div>
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                <!-- Khat wise income -->
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <h2 class="text-sm font-bold text-slate-800 dark:text-white">Income by source</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Which source brought how much</p>

                    <p v-if="!breakdown.length" class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400">No income in this period.</p>

                    <div v-else class="mt-4 space-y-4">
                        <div v-for="(b, i) in breakdown" :key="i">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate font-semibold text-slate-800 dark:text-white">
                                    {{ b.label }}
                                    <span class="ml-1 text-xs font-normal text-slate-500 dark:text-slate-400">· {{ b.count }}</span>
                                </span>
                                <span class="shrink-0 font-bold tabular-nums text-slate-800 dark:text-white">
                                    {{ money(b.total) }}
                                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ pct(b.total) }}%</span>
                                </span>
                            </div>
                            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                                <div
                                    class="h-full rounded-full"
                                    :class="b.type === 'booking' ? 'bg-blue-500' : 'bg-emerald-500'"
                                    :style="{ width: pct(b.total) + '%' }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Payment method wise -->
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                    <h2 class="text-sm font-bold text-slate-800 dark:text-white">Booking income by payment method</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Confirmed bookings only</p>

                    <p v-if="!payments.length" class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400">No booking income in this period.</p>

                    <div v-else class="mt-4 space-y-3">
                        <div
                            v-for="p in payments"
                            :key="p.label"
                            class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/60 px-4 py-3 dark:border-slate-700 dark:bg-slate-900/40"
                        >
                            <div>
                                <p class="text-sm font-bold text-slate-800 dark:text-white">{{ p.label }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ p.count }} slot{{ p.count === 1 ? '' : 's' }}</p>
                            </div>
                            <p class="text-sm font-extrabold tabular-nums text-slate-800 dark:text-white">{{ money(p.total) }}</p>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Other income list -->
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-700">
                    <h2 class="text-sm font-bold text-slate-800 dark:text-white">Other income entries</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Income you added manually (booking income is calculated automatically)</p>
                </div>

                <p v-if="!incomes.data.length" class="px-5 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                    No entries in this period.
                </p>

                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Date</th>
                                <th class="px-5 py-3 font-semibold">Source</th>
                                <th class="px-5 py-3 font-semibold">Title / note</th>
                                <th class="px-5 py-3 text-right font-semibold">Amount</th>
                                <th class="px-5 py-3 text-right font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            <tr v-for="row in incomes.data" :key="row.id">
                                <td class="whitespace-nowrap px-5 py-3 text-slate-600 dark:text-slate-300">{{ formatDate(row.income_date) }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">{{ row.source }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-600 dark:text-slate-300">
                                    <p class="font-medium text-slate-800 dark:text-white">{{ row.title || '—' }}</p>
                                    <p v-if="row.note" class="max-w-xs truncate text-xs text-slate-500 dark:text-slate-400">{{ row.note }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-bold tabular-nums text-slate-800 dark:text-white">{{ money(row.amount) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right">
                                    <button type="button" @click="openEdit(row)" class="rounded-md px-2 py-1 text-xs font-semibold text-blue-600 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-slate-700">Edit</button>
                                    <button type="button" @click="remove(row)" class="rounded-md px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-slate-700">Delete</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <nav v-if="incomes.links.length > 3" class="flex flex-wrap items-center justify-center gap-1.5 border-t border-slate-100 px-4 py-4 dark:border-slate-700" aria-label="Pagination">
                    <template v-for="(link, i) in incomes.links" :key="i">
                        <button
                            v-if="link.url"
                            @click="router.get(link.url, {}, { preserveScroll: true, preserveState: true })"
                            class="min-w-[2.5rem] rounded-full px-3.5 py-1.5 text-sm font-medium transition"
                            :class="link.active
                                ? 'bg-blue-600 text-white'
                                : 'border border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
                            v-html="link.label"
                        ></button>
                        <span
                            v-else
                            class="min-w-[2.5rem] rounded-full border border-slate-100 px-3.5 py-1.5 text-center text-sm text-slate-300 dark:border-slate-700 dark:text-slate-600"
                            v-html="link.label"
                        ></span>
                    </template>
                </nav>
            </section>
        </div>

        <!-- Add / Edit modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
            @click.self="closeModal"
        >
            <div class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-800">
                <h2 class="text-lg font-bold text-slate-800 dark:text-white">{{ editingId ? 'Edit income' : 'Add income' }}</h2>

                <form class="mt-4 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Source (khat)</label>
                        <input
                            v-model="form.source"
                            type="text"
                            list="income-sources"
                            placeholder="e.g. Canteen, Sponsor, Jersey sale"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                        />
                        <datalist id="income-sources">
                            <option v-for="s in sources" :key="s" :value="s" />
                        </datalist>
                        <p v-if="form.errors.source" class="mt-1 text-xs text-red-500">{{ form.errors.source }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Title (optional)</label>
                        <input
                            v-model="form.title"
                            type="text"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-red-500">{{ form.errors.title }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Amount (৳)</label>
                            <input
                                v-model="form.amount"
                                type="number"
                                min="0"
                                step="1"
                                class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm font-bold text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                            />
                            <p v-if="form.errors.amount" class="mt-1 text-xs text-red-500">{{ form.errors.amount }}</p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Date</label>
                            <input
                                v-model="form.income_date"
                                type="date"
                                class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm font-semibold text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                            />
                            <p v-if="form.errors.income_date" class="mt-1 text-xs text-red-500">{{ form.errors.income_date }}</p>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Note (optional)</label>
                        <textarea
                            v-model="form.note"
                            rows="2"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white"
                        ></textarea>
                        <p v-if="form.errors.note" class="mt-1 text-xs text-red-500">{{ form.errors.note }}</p>
                    </div>

                    <div class="flex gap-2 pt-1">
                        <button
                            type="button"
                            @click="closeModal"
                            class="flex-1 rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex-1 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700 disabled:opacity-60"
                        >
                            {{ form.processing ? 'Saving…' : 'Save' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>