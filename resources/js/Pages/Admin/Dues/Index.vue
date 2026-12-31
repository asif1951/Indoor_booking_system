<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import ShopDues from '@/Components/ShopDues.vue'
import PaidBookings from '@/Components/PaidBookings.vue'

const props = defineProps({
    tab: { type: String, default: 'due' },
    canEdit: { type: Boolean, default: false },
    paid: { type: Object, default: null },
    dues: { type: Object, default: () => ({ data: [], links: [], last_page: 1 }) },
    summary: { type: Object, default: () => ({ persons: 0, due: 0, paid: 0, total: 0 }) },
    shopDues: { type: Object, default: () => ({ data: [], last_page: 1 }) },
    shopDueTotal: { type: Number, default: 0 },
    filters: { type: Object, default: () => ({}) },
})

const page = usePage()
const flash = computed(() => '')

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const t12 = (t) => {
    if (!t) return ''
    const [h, m] = String(t).split(':').map(Number)
    return `${h % 12 || 12}:${String(m || 0).padStart(2, '0')} ${h >= 12 && h < 24 ? 'PM' : 'AM'}`
}
const dateFmt = (d) => new Date(String(d).slice(0, 10) + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })

// ---- filters (backend) ----
const search = ref(props.filters.search || '')
let timer = null
const go = () => router.get(route('admin.dues.index'), { search: search.value || undefined, tab: props.tab === 'paid' ? 'paid' : undefined }, { preserveState: true, replace: true })
const openTab = (t) => { clearTimeout(timer); router.get(route('admin.dues.index'), { tab: t === 'paid' ? 'paid' : undefined, search: search.value || undefined }, { preserveState: true }) }
watch(search, () => { clearTimeout(timer); timer = setTimeout(go, 350) })

// ---- collect modal ----
const target = ref(null)
const pay = useForm({ amount: '', discount: '' })
const openCollect = (d) => { target.value = d; pay.amount = d.due; pay.discount = ''; pay.clearErrors() }
const round2 = (n) => Math.round(n * 100) / 100
const payable = computed(() => Math.max(0, round2((target.value?.due || 0) - (Number(pay.discount) || 0))))
const remaining = computed(() => Math.max(0, round2(payable.value - (Number(pay.amount) || 0))))
// discount likhle "received" nijei kome jay
const onDiscount = () => { pay.amount = payable.value }
const close = () => { target.value = null }
const submitCollect = () => pay.post(route('admin.dues.collect', target.value.id), { preserveScroll: true, onSuccess: close })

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
                    Only <b>confirmed</b> bookings appear here. A due stays until you press <b>Collect</b> — only then it is added to income and reports.
                </p>
            </div>

            <div v-if="flash" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">{{ flash }}</div>

            <div v-if="canEdit" class="inline-flex gap-1 rounded-xl bg-stone-100 p-1 dark:bg-slate-800">
                <button v-for="t in [['due', 'Due'], ['paid', 'Paid / Collected']]" :key="t[0]" type="button" @click="openTab(t[0])"
                    class="rounded-lg px-4 py-2 text-sm font-bold transition"
                    :class="tab === t[0] ? 'bg-white text-emerald-700 shadow-sm dark:bg-slate-900 dark:text-emerald-400' : 'text-stone-600 hover:text-stone-900 dark:text-slate-300 dark:hover:text-white'">{{ t[1] }}</button>
            </div>

            <div v-if="tab === 'due'" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Customers with due</div><div class="mt-1 text-2xl font-extrabold text-amber-600">{{ summary.persons }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Total due</div><div class="mt-1 text-2xl font-extrabold text-rose-600">{{ money(summary.due) }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Already paid</div><div class="mt-1 text-2xl font-extrabold text-emerald-600">{{ money(summary.paid) }}</div></div>
                <div :class="card"><div class="text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Booking total</div><div class="mt-1 text-2xl font-extrabold text-stone-900 dark:text-white">{{ money(summary.total) }}</div></div>
            </div>

            <!-- filters -->
            <div class="flex flex-wrap items-center gap-3">
                <input v-model="search" type="search" placeholder="Search name, phone or code…" :class="[input, 'sm:max-w-xs']" />
            </div>

            <PaidBookings v-if="tab === 'paid' && paid" :list="paid" />

            <!-- list -->
            <div v-if="tab === 'due'" :class="[card, 'overflow-x-auto p-0']">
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
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ money(d.total) }}
                                <div v-if="d.discount > 0" class="text-xs text-amber-600">− {{ money(d.discount) }} discount</div>
                            </td>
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

            <nav v-if="tab === 'due' && dues.last_page > 1" class="flex flex-wrap gap-1.5">
                <template v-for="l in dues.links" :key="l.label">
                    <Link v-if="l.url" :href="l.url" preserve-scroll
                        class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-stone-200 dark:ring-slate-700"
                        :class="l.active ? 'bg-emerald-600 text-white ring-emerald-600' : 'bg-white text-stone-700 hover:bg-stone-50 dark:bg-slate-900 dark:text-slate-200'"
                        v-html="l.label" />
                    <span v-else class="rounded-lg px-3 py-1.5 text-sm text-stone-400 ring-1 ring-stone-200 dark:ring-slate-700" v-html="l.label" />
                </template>
            </nav>

            <!-- shop er baki booking er pore -->
            <ShopDues v-if="tab === 'due'" :dues="shopDues" :total="shopDueTotal" />
        </div>

        <!-- collect modal -->
        <div v-if="target" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="close">
            <form @submit.prevent="submitCollect" class="w-full max-h-full max-w-sm space-y-4 overflow-y-auto rounded-2xl bg-white p-5 text-stone-800 shadow-xl dark:bg-slate-900 dark:text-slate-100 dark:ring-1 dark:ring-slate-700">
                <div>
                    <h3 class="text-lg font-extrabold text-stone-900 dark:text-white">Collect due</h3>
                    <p class="text-sm text-stone-500 dark:text-slate-400">{{ target.name }} · {{ target.phone }}</p>
                </div>
                <div class="space-y-1 rounded-xl bg-stone-50 p-3 text-sm text-stone-700 dark:bg-slate-800 dark:text-slate-200">
                    <div class="flex justify-between"><span>Total</span><b>{{ money(target.total) }}</b></div>
                    <div class="flex justify-between"><span>Paid</span><b class="text-emerald-600 dark:text-emerald-400">{{ money(target.paid) }}</b></div>
                    <div class="flex justify-between"><span>Due</span><b class="text-rose-600 dark:text-rose-400">{{ money(target.due) }}</b></div>
                </div>
                <div>
                    <label :class="lbl">Discount (৳)</label>
                    <input v-model="pay.discount" @input="onDiscount" type="number" min="0" :max="target.due" step="any" placeholder="0" :class="[input, 'dark:placeholder-slate-500']" />
                    <p v-if="pay.errors.discount" class="mt-1 text-xs text-red-500">{{ pay.errors.discount }}</p>
                </div>
                <div>
                    <label :class="lbl">Amount received (৳)</label>
                    <input v-model="pay.amount" type="number" min="0" :max="payable" step="any" :class="input" autofocus />
                    <p v-if="pay.errors.amount" class="mt-1 text-xs text-red-500">{{ pay.errors.amount }}</p>
                    <p class="mt-1 text-xs text-stone-500 dark:text-slate-400">Full due is filled in. Lower it if the customer pays only part now.</p>
                    <p class="mt-1 text-xs font-bold" :class="remaining > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">Due after this: {{ money(remaining) }}</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" @click="close" class="flex-1 rounded-xl bg-stone-100 px-4 py-2.5 text-sm font-semibold text-stone-800 dark:bg-slate-800 dark:text-slate-100">Cancel</button>
                    <button type="submit" :disabled="pay.processing" class="flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-60">Collect</button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
