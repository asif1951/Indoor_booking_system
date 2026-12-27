<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    customers: { type: Object, required: true },
    total: { type: Number, default: 0 },
    filters: { type: Object, required: true },
    grounds: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
    picked: { type: Number, default: 0 },
    smsReady: { type: Boolean, default: false },
})

// ---- filter + pagination: shob backend e ----
const f = reactive({ ...props.filters })
let timer = null
const apply = (delay = 0) => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        const query = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null))
        router.get(route('admin.customers.index'), query, {
            preserveState: true, preserveScroll: true, replace: true, only: ['customers', 'filters'],
        })
    }, delay)
}
const filtered = computed(() => !!(f.search || f.ground || f.from || f.to))
const clearFilters = () => { Object.assign(f, { search: '', ground: '', from: '', to: '' }); apply() }

// ---- offer SMS ----
const template = ref(props.picked)
const text = ref(props.templates.find((t) => t.id === props.picked)?.text || '')
const useTemplate = () => { text.value = props.templates.find((t) => t.id === template.value)?.text || '' }
const sending = ref(false)
const progress = ref({ sent: 0, failed: 0 })
const result = ref('')
const error = ref('')
let stop = false

// GSM = 160 (boro hole 153), Bangla / onno unicode = 70 (67)
const parts = computed(() => {
    const n = [...text.value].length
    const gsm = /^[\x20-\x7E\n\r]*$/.test(text.value)
    const [one, many] = gsm ? [160, 153] : [70, 67]
    return { n, sms: n <= one ? 1 : Math.ceil(n / many) }
})
const percent = computed(() => (props.total ? Math.round(((progress.value.sent + progress.value.failed) / props.total) * 100) : 0))

const warn = (e) => { e.preventDefault(); e.returnValue = '' }

const sendAll = async () => {
    if (!confirm(`Send this SMS to all ${props.total} customers? It will use about ${props.total * parts.value.sms} SMS credit.`)) return
    sending.value = true
    stop = false
    result.value = error.value = ''
    progress.value = { sent: 0, failed: 0 }
    window.addEventListener('beforeunload', warn)
    let after = 0
    try {
        while (!stop) {
            const { data } = await axios.post(route('admin.customers.sms'), { message: text.value, after_id: after })
            progress.value = { sent: progress.value.sent + data.sent, failed: progress.value.failed + data.failed }
            after = data.next
            // puro batch fail = balance / API shomossha, ar pathabo na
            if (data.failed && !data.sent) { error.value = 'Sending stopped: ' + data.error; break }
            if (data.done) break
        }
        result.value = `Sent: ${progress.value.sent}, Failed: ${progress.value.failed}`
    } catch (e) {
        error.value = e.response?.data?.message || 'Could not send. Please try again.'
        result.value = `Sent: ${progress.value.sent}, Failed: ${progress.value.failed}`
    } finally {
        sending.value = false
        window.removeEventListener('beforeunload', warn)
    }
}
onBeforeUnmount(() => { stop = true; clearTimeout(timer); window.removeEventListener('beforeunload', warn) })

const lbl = 'mb-1 block text-[10px] font-bold uppercase tracking-wider text-stone-500 dark:text-slate-400'
const card = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700'
const input = 'w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 placeholder-stone-400 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:[color-scheme:dark]'
</script>

<template>
    <Head title="Customers" />
    <AuthenticatedLayout>
        <div class="w-full space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-2xl font-extrabold text-stone-900 sm:text-3xl dark:text-white">Customers</h1>
                    <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Everyone with a confirmed booking. Each number is saved once.</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-4 py-1.5 text-sm font-bold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">{{ total }} customers</span>
            </div>

            <div class="grid items-start gap-5 xl:grid-cols-3">
                <div class="order-2 min-w-0 space-y-4 xl:order-1 xl:col-span-2" :class="card">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <input v-model="f.search" type="search" placeholder="Search name or number…" :class="input" class="sm:col-span-2 lg:col-span-3" @input="apply(300)" />
                        <label class="min-w-0"><span :class="lbl">Ground</span>
                            <select v-model="f.ground" :class="input" @change="apply()"><option value="">All grounds</option><option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                        </label>
                        <label class="min-w-0"><span :class="lbl">Booked from</span><input v-model="f.from" type="date" :class="input" @change="apply()" /></label>
                        <label class="min-w-0"><span :class="lbl">Booked to</span><input v-model="f.to" type="date" :class="input" @change="apply()" /></label>
                        <label class="min-w-0"><span :class="lbl">Sort by</span>
                            <select v-model="f.sort" :class="input" @change="apply()"><option value="recent">Recent first</option><option value="name">Name A–Z</option></select>
                        </label>
                        <label class="min-w-0"><span :class="lbl">Per page</span>
                            <select v-model="f.per_page" :class="input" @change="apply()"><option v-for="n in [10, 25, 50, 100]" :key="n" :value="n">{{ n }}</option></select>
                        </label>
                        <button v-if="filtered" type="button" @click="clearFilters" class="h-11 self-end rounded-xl text-sm font-semibold text-stone-600 ring-1 ring-stone-200 hover:bg-stone-100 dark:text-slate-300 dark:ring-slate-700 dark:hover:bg-slate-800">Clear filters</button>
                    </div>

                    <p v-if="!customers.data.length" class="py-8 text-center text-sm text-stone-500 dark:text-slate-400">No customers found.</p>
                    <ul v-else class="divide-y divide-stone-100 dark:divide-slate-800">
                        <li v-for="c in customers.data" :key="c.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                            <span class="min-w-0">
                                <span class="block break-words text-sm font-bold text-stone-900 dark:text-white">{{ c.name }}</span>
                                <span class="block text-xs text-stone-500 dark:text-slate-400">{{ c.count }} booking{{ c.count === 1 ? '' : 's' }} · last {{ c.last }}</span>
                            </span>
                            <a :href="'tel:' + c.phone" class="text-sm font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">{{ c.phone }}</a>
                        </li>
                    </ul>
                    <div class="flex flex-col items-center gap-3 border-t border-stone-100 pt-3 sm:flex-row sm:justify-between dark:border-slate-800">
                        <p class="text-xs text-stone-500 dark:text-slate-400">Showing {{ customers.from || 0 }}–{{ customers.to || 0 }} of {{ customers.total }}</p>
                        <div class="flex flex-wrap items-center justify-center gap-1">
                            <Link v-for="(l, i) in customers.links" :key="i" :href="l.url || ''" preserve-state preserve-scroll :only="['customers', 'filters']"
                                class="min-w-9 rounded-lg px-3 py-1.5 text-center text-xs font-bold ring-1"
                                :class="[l.active ? 'bg-emerald-700 text-white ring-emerald-700' : 'text-stone-600 ring-stone-200 dark:text-slate-300 dark:ring-slate-700', !l.url && 'pointer-events-none opacity-40']"><span v-html="l.label" /></Link>
                        </div>
                    </div>
                </div>

                <div class="order-1 min-w-0 space-y-3 xl:sticky xl:top-20 xl:order-2" :class="card">
                    <h2 class="text-base font-extrabold text-stone-900 dark:text-white">Send SMS to all</h2>
                    <select v-model="template" :class="input" :disabled="sending" @change="useTemplate" aria-label="Message template">
                        <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.label }}</option>
                    </select>
                    <textarea v-model="text" rows="6" maxlength="500" :class="input" :disabled="sending"></textarea>
                    <p class="text-xs text-stone-500 dark:text-slate-400">{{ parts.n }} characters · {{ parts.sms }} SMS per customer</p>
                    <p v-if="!smsReady" class="text-sm font-semibold text-amber-600">
                        <Link :href="route('admin.sms.index')" class="underline">Set up SMS Alerts</Link> before sending.
                    </p>
                    <button type="button" @click="sendAll" :disabled="sending || !smsReady || !total || !text.trim()"
                        class="h-11 w-full rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-600 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ sending ? `Sending… ${percent}%` : `Send to all (${total})` }}
                    </button>
                    <div v-if="sending" class="h-2 overflow-hidden rounded-full bg-stone-200 dark:bg-slate-700">
                        <div class="h-full bg-emerald-600 transition-all" :style="{ width: percent + '%' }"></div>
                    </div>
                    <p v-if="sending" class="text-xs text-stone-500 dark:text-slate-400">Keep this page open until it finishes.</p>
                    <p v-if="result" class="text-sm font-bold text-stone-800 dark:text-slate-100">{{ result }}</p>
                    <p v-if="error" class="break-words text-sm text-red-600">{{ error }}</p>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
