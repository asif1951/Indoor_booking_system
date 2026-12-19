<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    dues: { type: Object, required: true },
    summary: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    rule: { type: Object, default: () => ({ mode: 'percent', value: 100 }) },
})

const page = usePage()
const flash = computed(() => page.props.flash?.success)

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const t12 = (t) => {
    if (!t) return ''
    const [h, m] = String(t).split(':').map(Number)
    return `${h % 12 || 12}:${String(m || 0).padStart(2, '0')} ${h >= 12 && h < 24 ? 'PM' : 'AM'}`
}
const dateFmt = (d) => new Date(String(d).slice(0, 10) + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })

// ---- filters (backend) ----
const search = ref(props.filters.search || '')
const status = ref(props.filters.status || 'all')
let timer = null
const go = () => router.get(route('admin.dues.index'), { search: search.value || undefined, status: status.value === 'all' ? undefined : status.value }, { preserveState: true, replace: true })
watch(search, () => { clearTimeout(timer); timer = setTimeout(go, 350) })
watch(status, go)

// ---- collect modal ----
const target = ref(null)
const pay = useForm({ amount: '' })
const openCollect = (d) => { target.value = d; pay.amount = d.due; pay.clearErrors() }
const close = () => { target.value = null }
const submitCollect = () => pay.post(route('admin.dues.collect', target.value.id), { preserveScroll: true, onSuccess: close })

// ---- advance rule ----
const ruleForm = useForm({ mode: props.rule.mode, value: props.rule.value })
const saveRule = () => ruleForm.post(route('admin.dues.rule'), { preserveScroll: true })

const input = 'w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100'
const lbl = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-slate-400'
const card = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700'
</script>

<template>
    <Head title="Dues" />
    <AuthenticatedLayout>
        <div class="space-y-5">
            <div>
                <h1 class="text-2xl font-extrabold text-stone-900 dark:text-white">Dues</h1>
                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                    Customers who paid only an advance. A due stays here until you press <b>Collect</b> — only then it is added to income and reports.
                </p>
            </div>

            <div v-if="flash" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">{{ flash }}</div>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Customers with due</div><div class="mt-1 text-2xl font-extrabold text-amber-600">{{ summary.persons }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Total due</div><div class="mt-1 text-2xl font-extrabold text-rose-600">{{ money(summary.due) }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Already paid</div><div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ money(summary.paid) }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Booking total</div><div class="mt-1 text-2xl font-extrabold text-stone-900 dark:text-white">{{ money(summary.total) }}</div></div>
            </div>

            <!-- advance rule -->
            <form @submit.prevent="saveRule" :class="[card, 'space-y-3']">
                <div>
                    <h2 class="text-sm font-bold text-stone-900 dark:text-white">Advance payment rule</h2>
                    <p class="text-xs text-stone-500 dark:text-slate-400">The minimum a customer must pay when booking on the website. They can always pay more, up to the full amount.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label :class="lbl">Type</label>
                        <select v-model="ruleForm.mode" :class="input"><option value="percent">Percent (%) of total</option><option value="fixed">Fixed amount (৳)</option></select>
                    </div>
                    <div>
                        <label :class="lbl">{{ ruleForm.mode === 'percent' ? 'Percent (0–100)' : 'Amount (৳)' }}</label>
                        <input v-model="ruleForm.value" type="number" min="0" :max="ruleForm.mode === 'percent' ? 100 : undefined" step="1" :class="input" />
                        <p v-if="ruleForm.errors.value" class="mt-1 text-xs text-red-500">{{ ruleForm.errors.value }}</p>
                    </div>
                    <div class="flex items-end">
                        <button type="submit" :disabled="ruleForm.processing" class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60">Save rule</button>
                    </div>
                </div>
                <p class="text-xs text-stone-500 dark:text-slate-400">
                    Now: <b>{{ props.rule.mode === 'percent' ? props.rule.value + '% of the total' : '৳' + props.rule.value + ' fixed' }}</b>
                    <template v-if="props.rule.mode === 'percent' && props.rule.value >= 100"> (full payment required)</template>
                </p>
            </form>

            <!-- filters -->
            <div class="flex flex-wrap items-center gap-3">
                <input v-model="search" type="search" placeholder="Search name, phone or code…" :class="[input, 'sm:max-w-xs']" />
                <select v-model="status" :class="[input, 'sm:max-w-[180px]']"><option value="all">All</option><option value="confirmed">Confirmed</option><option value="pending">Pending</option></select>
            </div>

            <!-- list -->
            <div :class="[card, 'overflow-x-auto p-0']">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-stone-50 text-xs uppercase tracking-wider text-stone-500 dark:bg-slate-800 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Customer</th><th class="px-4 py-3">Booking</th>
                            <th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Paid</th>
                            <th class="px-4 py-3 text-right">Due</th><th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 dark:divide-slate-800">
                        <tr v-for="d in dues.data" :key="d.id" class="text-stone-800 dark:text-slate-100">
                            <td class="px-4 py-3">
                                <div class="font-bold">{{ d.name }}</div>
                                <div class="text-xs text-stone-500 dark:text-slate-400">{{ d.phone }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div>{{ dateFmt(d.date) }} · {{ t12(d.start) }} – {{ t12(d.end) }}</div>
                                <div class="text-xs text-stone-500 dark:text-slate-400">
                                    {{ d.ground || '—' }} · {{ d.slots }} slot<template v-if="d.slots > 1">s</template>
                                    <span v-if="d.pending" class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">pending</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ money(d.total) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums text-emerald-600">{{ money(d.paid) }}</td>
                            <td class="px-4 py-3 text-right font-extrabold tabular-nums text-rose-600">{{ money(d.due) }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" @click="openCollect(d)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Collect</button>
                            </td>
                        </tr>
                        <tr v-if="!dues.data.length">
                            <td colspan="6" class="px-4 py-10 text-center text-stone-500 dark:text-slate-400">No dues. Everyone has paid in full 🎉</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav v-if="dues.last_page > 1" class="flex flex-wrap gap-1.5">
                <template v-for="l in dues.links" :key="l.label">
                    <Link v-if="l.url" :href="l.url" preserve-scroll
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-stone-200 dark:ring-slate-700"
                        :class="l.active ? 'bg-emerald-600 text-white ring-emerald-600' : 'bg-white text-stone-700 hover:bg-stone-50 dark:bg-slate-900 dark:text-slate-200'"
                        v-html="l.label" />
                    <span v-else class="rounded-lg px-3 py-1.5 text-sm text-stone-400 ring-1 ring-stone-200 dark:ring-slate-700" v-html="l.label" />
                </template>
            </nav>
        </div>

        <!-- collect modal -->
        <div v-if="target" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="close">
            <form @submit.prevent="submitCollect" class="w-full max-w-sm space-y-4 rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-900">
                <div>
                    <h3 class="text-lg font-extrabold text-stone-900 dark:text-white">Collect due</h3>
                    <p class="text-sm text-stone-500 dark:text-slate-400">{{ target.name }} · {{ target.phone }}</p>
                </div>
                <div class="rounded-xl bg-stone-50 p-3 text-sm dark:bg-slate-800">
                    <div class="flex justify-between"><span>Total</span><b>{{ money(target.total) }}</b></div>
                    <div class="flex justify-between"><span>Paid</span><b class="text-emerald-600">{{ money(target.paid) }}</b></div>
                    <div class="flex justify-between"><span>Due</span><b class="text-rose-600">{{ money(target.due) }}</b></div>
                </div>
                <div>
                    <label :class="lbl">Amount received (৳)</label>
                    <input v-model="pay.amount" type="number" min="1" :max="target.due" step="1" :class="input" autofocus />
                    <p v-if="pay.errors.amount" class="mt-1 text-xs text-red-500">{{ pay.errors.amount }}</p>
                    <p class="mt-1 text-xs text-stone-500 dark:text-slate-400">Full due is filled in. Lower it if the customer pays only part now.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" @click="close" class="flex-1 rounded-xl bg-stone-100 px-4 py-2.5 text-sm font-semibold text-stone-800 dark:bg-slate-800 dark:text-slate-100">Cancel</button>
                    <button type="submit" :disabled="pay.processing" class="flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60">Collect</button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
