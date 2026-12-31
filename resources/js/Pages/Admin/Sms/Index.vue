<script setup>
import { computed, reactive, watch } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SmsStats from '@/Components/SmsStats.vue'
import Pager from '@/Components/Pager.vue'

const props = defineProps({
    config: { type: Object, required: true },
    presets: { type: Object, default: () => ({}) },
    sample: { type: Object, default: () => ({}) },
    logs: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    period: { type: String, default: 'month' },
    overview: { type: Object, default: () => ({}) },
    history: { type: Array, default: () => [] },
})

const page = usePage()
// log er filter ar period dutoi backend query te
const f = reactive({ search: props.filters.search || '', status: props.filters.status || '' })
const query = (more = {}) => ({ period: props.period, search: f.search || undefined, status: f.status || undefined, ...more })
let timer = null
const loadLogs = () => router.get(route('admin.sms.index'), query(), { preserveState: true, preserveScroll: true, replace: true, only: ['logs', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(loadLogs, 300) })
watch(() => f.status, loadLogs)
const showPeriod = (period) => router.get(route('admin.sms.index'), query({ period }), { preserveState: true, preserveScroll: true, replace: true, only: ['period', 'overview', 'history', 'logs'] })

const form = useForm({
    enabled: !!props.config.enabled,
    provider: props.config.provider || 'bulksmsbd',
    method: props.config.method || 'GET',
    url: props.config.url || '',
    api_key: '',
    sender_id: props.config.sender_id || '',
    template: props.config.template || '',
})
const test = useForm({ phone: '' })

// provider bodlale URL/method nijei boshe jay (custom hole nijer URL)
watch(() => form.provider, (p) => {
    const pr = props.presets[p]
    if (pr && p !== 'custom') {
        form.url = pr.url
        form.method = pr.method
    }
})

const save = () => form.post(route('admin.sms.update'), { preserveScroll: true, onSuccess: () => (form.api_key = '') })
// ON/OFF toggle sathe sathe save (Save button na chaple-o refresh e thake)
const toggleEnabled = () => router.post(route('admin.sms.toggle'), { enabled: form.enabled }, {
    preserveScroll: true,
    onError: () => (form.enabled = !form.enabled),
})
const sendTest =() => test.post(route('admin.sms.test'), { preserveScroll: true })

const preview = computed(() => {
    const vars = {
        indoor: props.sample.indoor || 'Indoor',
        date: new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
        start: '5:00 PM', end: '6:00 PM',
        phone: props.sample.phone || '01XXXXXXXXX', name: 'Customer', code: 'ABC123', paid: '500', due: '500',
    }
    return (form.template || '').replace(/\{(\w+)\}/g, (m, k) => (k in vars ? vars[k] : m))
})

const usesSender = computed(() => form.url.includes('{sender}'))
const flash = computed(() => '')
const input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/30 sm:text-sm placeholder-slate-500 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400 dark:focus:border-brand-500'
const lbl = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300'
const insertVar = (v) => (form.template = (form.template + ' {' + v + '}').trim())
const when = (d) => new Date(d).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
</script>

<template>
    <Head title="SMS Alerts" />
    <AuthenticatedLayout>
        <div class="w-full space-y-5">
            <!-- Header -->
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-extrabold text-slate-900 sm:text-3xl dark:text-white">SMS Alerts</h1>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                        When you confirm a booking, the customer automatically gets an SMS on the number they booked with.
                    </p>
                </div>
                <span class="inline-flex w-fit items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-bold ring-1"
                    :class="form.enabled ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30' : 'bg-slate-100 text-slate-600 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700'">
                    <span class="h-2 w-2 rounded-full" :class="form.enabled ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                    {{ form.enabled ? 'SMS is ON' : 'SMS is OFF' }}
                </span>
            </div>

            <SmsStats :overview="overview" :history="history" :period="period" @period="showPeriod" />

            <div class="grid items-start gap-5 xl:grid-cols-3">
                <!-- Settings form -->
                <form @submit.prevent="save" class="min-w-0 space-y-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 xl:col-span-2 dark:bg-slate-900 dark:ring-slate-700">
                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
                        <span class="min-w-0">
                            <span class="block text-sm font-bold text-slate-900 dark:text-white">Send SMS on confirm</span>
                            <span class="block text-xs text-slate-600 dark:text-slate-300">{{ form.enabled ? 'ON — customers get an SMS' : 'OFF — no SMS is sent' }}</span>
                        </span>
                        <input v-model="form.enabled" @change="toggleEnabled" type="checkbox" class="h-6 w-11 shrink-0 cursor-pointer appearance-none rounded-full bg-slate-300 transition checked:bg-emerald-600 dark:bg-slate-600" style="background-image: radial-gradient(circle, #fff 45%, transparent 47%); background-size: 24px 24px; background-repeat: no-repeat; background-position: left center;" :style="form.enabled ? 'background-position: right center' : ''" />
                    </label>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="min-w-0">
                            <label :class="lbl">SMS provider</label>
                            <select v-model="form.provider" :class="input">
                                <option v-for="(p, k) in presets" :key="k" :value="k">{{ p.label }}</option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label :class="lbl">API key / token</label>
                            <input v-model="form.api_key" type="password" autocomplete="new-password" :placeholder="config.has_key ? '•••••••• saved (leave blank to keep)' : 'Paste your API key'" :class="input" />
                        </div>
                        <div v-if="usesSender || form.provider === 'custom'" class="min-w-0">
                            <label :class="lbl">Sender ID</label>
                            <input v-model="form.sender_id" type="text" maxlength="40" placeholder="e.g. 8809617XXXXXX" :class="input" />
                        </div>
                        <div v-if="form.provider === 'custom'" class="min-w-0">
                            <label :class="lbl">Method</label>
                            <select v-model="form.method" :class="input"><option>GET</option><option>POST</option></select>
                        </div>
                    </div>

                    <div v-if="form.provider === 'custom'">
                        <label :class="lbl">API URL</label>
                        <input v-model="form.url" type="text" inputmode="url" :class="input" placeholder="https://…?key={api_key}&to={number}&msg={message}" />
                        <p class="mt-1 break-words text-xs text-slate-600 dark:text-slate-300">Use <code>{api_key}</code> <code>{sender}</code> <code>{number}</code> (8801…) <code>{number_local}</code> (01…) <code>{message}</code>.</p>
                    </div>
                    <p v-if="form.errors.url" class="text-sm text-red-600 dark:text-red-400">{{ form.errors.url }}</p>

                    <div>
                        <label :class="lbl">Message</label>
                        <textarea v-model="form.template" rows="4" maxlength="500" :class="input"></textarea>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button v-for="v in ['indoor', 'date', 'start', 'end', 'phone', 'name', 'code', 'paid', 'due']" :key="v" type="button" @click="insertVar(v)"
                                class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-800 hover:bg-emerald-100 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">{{ '{' + v + '}' }}</button>
                        </div>
                        <p v-if="form.errors.template" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.template }}</p>
                    </div>

                    <button type="submit" :disabled="form.processing" class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-brand-700 px-6 text-sm font-semibold text-white shadow-sm hover:bg-brand-600 disabled:opacity-60 sm:w-auto">
                        {{ form.processing ? 'Saving…' : 'Save SMS settings' }}
                    </button>
                </form>

                <!-- Side: preview + test -->
                <div class="min-w-0 space-y-5 xl:sticky xl:top-[calc(5rem+var(--bar,0px))]">
                    <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Live preview</h2>
                        <div class="mt-3 rounded-xl border-l-4 border-emerald-600 bg-emerald-50 p-3 dark:bg-emerald-500/10">
                            <p class="break-words text-sm text-slate-800 dark:text-slate-100">{{ preview || '—' }}</p>
                            <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-300">{{ preview.length }} characters</p>
                        </div>
                    </div>

                    <form @submit.prevent="sendTest" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Send a test SMS</h2>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">Save first, then try it on your own number.</p>
                        <div class="mt-3 flex flex-col gap-2 sm:flex-row xl:flex-col">
                            <input v-model="test.phone" type="tel" inputmode="tel" placeholder="01XXXXXXXXX" :class="input" />
                            <button type="submit" :disabled="test.processing || !test.phone" class="h-11 shrink-0 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-emerald-600 dark:text-white dark:hover:bg-emerald-500 dark:disabled:bg-slate-700 dark:disabled:text-slate-200 dark:disabled:opacity-100">
                                {{ test.processing ? 'Sending…' : 'Send test' }}
                            </button>
                        </div>
                        <p v-if="test.errors.phone" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ test.errors.phone }}</p>
                    </form>
                </div>
            </div>

            <!-- Recent SMS (full width) -->
            <div v-if="logs.total || f.search || f.status" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">SMS log</h2>
                <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto]">
                    <input v-model="f.search" type="search" inputmode="numeric" placeholder="Search phone number" aria-label="Search SMS log" :class="input" />
                    <select v-model="f.status" aria-label="Status" :class="[input, 'pr-9']"><option value="">All SMS</option><option value="sent">Sent</option><option value="failed">Failed</option></select>
                </div>
                <p v-if="!logs.data.length" class="mt-4 text-sm text-slate-600 dark:text-slate-300">No SMS matches this filter.</p>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="l in logs.data" :key="l.id" class="py-3 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <span class="font-semibold text-slate-800 dark:text-slate-100">{{ l.phone }}</span>
                            <span class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                                {{ when(l.created_at) }}
                                <span class="rounded-full px-2 py-0.5 font-bold" :class="l.status === 'sent' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300' : 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-300'">{{ l.status }}</span>
                            </span>
                        </div>
                        <p class="mt-0.5 break-words text-xs text-slate-600 dark:text-slate-300">{{ l.message }}</p>
                        <p v-if="l.status === 'failed' && l.response" class="mt-0.5 break-words text-xs text-red-600 dark:text-red-400">{{ l.response }}</p>
                    </li>
                </ul>
                <Pager :list="logs" :only="['logs', 'filters']" class="mt-3" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
