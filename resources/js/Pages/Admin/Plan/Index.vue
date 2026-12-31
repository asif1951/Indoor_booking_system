<script setup>
import { computed, ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import Pager from '@/Components/Pager.vue'
import { notify } from '@/toast'
import { taka } from '@/superUi'

const props = defineProps({ plan: Object, state: Object, discount: Object, options: Array, methods: Array, gateways: Array, requests: Array, payments: Object })

const card = 'rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800'
const input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 focus:border-brand-600 focus:ring-1 focus:ring-brand-600 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white'
const muted = 'text-sm text-slate-500 dark:text-slate-400'
const err = 'mt-1 text-sm text-rose-600 dark:text-rose-400'

const title = (g) => (g === 'bkash' ? 'bKash' : 'Nagad')
const count = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`
const monthText = (m) => [m >= 12 && count(Math.floor(m / 12), 'year'), m % 12 && count(m % 12, 'month')].filter(Boolean).join(' ')
const dayText = computed(() => {
    const d = props.state.days
    if (d === null) return 'No end date'
    if (d < 0) return 'Ended'
    return d === 0 ? 'Ends today' : `${d} ${d === 1 ? 'day' : 'days'} left`
})
const tone = computed(() => {
    if (props.state.ended) return 'bg-rose-50 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300'
    return props.state.days !== null && props.state.days <= 7 ? 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'
})
const dealText = computed(() => props.discount && (props.discount.type === 'percent' ? `${Number(props.discount.value)}% off` : `${taka(props.discount.value)} off per month`))

// ---------- taka dewa ----------
const form = useForm({ months: 1, method_id: props.methods[0]?.id ?? null, trx_id: '', sender: '', gateway: '' })
const picked = computed(() => props.options[form.months - 1])   // 1 mash theke pore pore shajano
const quick = computed(() => props.options.filter((o) => [1, 3, 6, 12].includes(o.months)))
const setMonths = (n) => { form.months = Math.min(props.options.length, Math.max(1, Math.trunc(Number(n)) || 1)) }
const typeMonths = (e) => { if (Number(e.target.value) >= 1) setMonths(e.target.value) }
const fixMonths = (e) => { setMonths(e.target.value); e.target.value = form.months }
// bochorer dam kom hole: beshi mash, kintu taka soman ba kom
const better = computed(() => props.options.filter((o) => o.months > form.months && o.months <= form.months + 12 && o.amount <= picked.value.amount)
    .reduce((best, o) => (!best || o.amount <= best.amount ? o : best), null))
const waiting = computed(() => props.requests.some((r) => r.status === 'pending'))
const method = computed(() => props.methods.find((m) => m.id === form.method_id))
const canPay = computed(() => props.state.days !== null && picked.value.amount > 0)
const pay = () => form.post(route('admin.plan.pay'), { preserveScroll: true, onSuccess: () => form.reset('trx_id', 'sender') })
const payOnline = (g) => { form.gateway = g; form.post(route('admin.plan.online'), { preserveScroll: true }) }

const NOT = { 'Send Money': 'Do not use Payment or Cash Out.', Payment: 'Do not use Send Money or Cash Out.', 'Cash Out': 'Do not use Send Money or Payment.' }
const copied = ref('')
const copy = async (text, what) => {
    try {
        await navigator.clipboard.writeText(String(text))
        copied.value = what
        setTimeout(() => { copied.value = '' }, 1500)
    } catch { notify.error('Could not copy. Please select it and copy.') }
}

const step = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300'
const stepTitle = 'pt-0.5 text-sm font-medium text-slate-900 dark:text-white'
const copyBtn = 'min-h-[36px] shrink-0 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700'
const stepBtn = 'h-10 w-10 shrink-0 rounded-lg border border-slate-300 text-lg font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700'
</script>

<template>
    <Head title="My Plan" />
    <AuthenticatedLayout>
        <div class="w-full space-y-5">
            <div>
                <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">My Plan</h1>
                <p :class="['mt-1', muted]">Your subscription, payments and renewal.</p>
            </div>

            <p v-if="state.message" class="break-words rounded-2xl bg-rose-50 p-4 text-sm font-medium text-rose-900 dark:bg-rose-500/10 dark:text-rose-200">{{ state.message }}</p>

            <div class="grid items-start gap-5 lg:grid-cols-[1fr_1.5fr]">
                <section :class="card">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p :class="muted">Current plan</p>
                            <h2 class="mt-0.5 break-words text-xl font-bold text-slate-900 dark:text-white">{{ plan.name }}</h2>
                        </div>
                        <span :class="['shrink-0 rounded-full px-3 py-1 text-sm font-semibold', tone]">{{ dayText }}</span>
                    </div>
                    <dl class="mt-4 divide-y divide-slate-100 text-sm dark:divide-slate-700">
                        <div class="flex justify-between gap-3 py-2.5"><dt class="text-slate-500 dark:text-slate-400">Monthly price</dt>
                            <dd class="text-right font-semibold tabular-nums text-slate-900 dark:text-white"><s v-if="options[0].list > options[0].amount" class="mr-1.5 font-normal text-slate-500 dark:text-slate-400">{{ taka(options[0].list) }}</s>{{ taka(options[0].amount) }}</dd></div>
                        <div v-if="dealText" class="flex justify-between gap-3 py-2.5"><dt class="text-slate-500 dark:text-slate-400">Your discount</dt><dd class="font-semibold text-emerald-700 dark:text-emerald-300">{{ dealText }}</dd></div>
                        <div class="flex justify-between gap-3 py-2.5"><dt class="text-slate-500 dark:text-slate-400">Valid until</dt><dd class="font-semibold text-slate-900 dark:text-white">{{ state.until || 'No end date' }}</dd></div>
                        <div class="flex justify-between gap-3 py-2.5"><dt class="text-slate-500 dark:text-slate-400">Grounds</dt><dd class="font-semibold text-slate-900 dark:text-white">{{ plan.max_grounds ? 'Up to ' + plan.max_grounds : 'Unlimited' }}</dd></div>
                    </dl>
                    <details v-if="plan.features.length" class="mt-2 text-sm">
                        <summary class="cursor-pointer font-semibold text-brand-700 dark:text-brand-300">What you get ({{ plan.features.length }})</summary>
                        <p class="mt-2 leading-relaxed text-slate-600 dark:text-slate-300">{{ plan.features.join(', ') }}</p>
                    </details>
                </section>

                <section id="pay" :class="card">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Renew</h2>
                    <p v-if="state.days === null" :class="['mt-2', muted]">Your plan has no end date, so there is nothing to pay.</p>
                    <template v-else>
                        <p v-if="waiting" class="mt-3 rounded-xl bg-amber-50 p-3 text-sm font-medium text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Your last payment is waiting for approval. You do not need to pay again for it.</p>
                        <fieldset class="mt-3">
                            <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">How many months do you want to pay for?</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <label v-for="o in quick" :key="o.months" class="cursor-pointer rounded-xl border p-3 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
                                    :class="form.months === o.months ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/15' : 'border-slate-200 hover:border-slate-400 dark:border-slate-600'">
                                    <input v-model="form.months" type="radio" :value="o.months" class="sr-only" />
                                    <span class="block text-xs font-medium text-slate-600 dark:text-slate-300">{{ monthText(o.months) }}</span>
                                    <span class="mt-0.5 block text-base font-semibold tabular-nums text-slate-900 dark:text-white">{{ taka(o.amount) }}</span>
                                    <s v-if="o.list > o.amount" class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ taka(o.list) }}</s>
                                </label>
                            </div>
                            <p v-if="form.errors.months" :class="err">{{ form.errors.months }}</p>
                            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                                <label for="plan-months" class="text-sm font-semibold text-slate-700 dark:text-slate-300">Or any number of months</label>
                                <div class="flex items-center gap-2">
                                    <button type="button" :class="stepBtn" :disabled="form.months <= 1" aria-label="One month less" @click="setMonths(form.months - 1)">−</button>
                                    <input id="plan-months" :value="form.months" type="number" inputmode="numeric" min="1" :max="options.length" class="h-10 w-16 rounded-lg border border-slate-300 bg-white text-center text-base font-semibold tabular-nums text-slate-900 focus:border-brand-600 focus:ring-1 focus:ring-brand-600 dark:border-slate-600 dark:bg-slate-900 dark:text-white" @input="typeMonths" @change="fixMonths" @keydown.enter.prevent="fixMonths" />
                                    <button type="button" :class="stepBtn" :disabled="form.months >= options.length" aria-label="One month more" @click="setMonths(form.months + 1)">+</button>
                                </div>
                            </div>
                            <div class="mt-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-2 rounded-xl bg-brand-50 px-4 py-3 dark:bg-brand-500/15" aria-live="polite">
                                <div>
                                    <p class="text-xs text-slate-600 dark:text-slate-300">You pay for {{ monthText(picked.months) }}</p>
                                    <p class="mt-0.5 text-lg font-bold tabular-nums text-slate-900 dark:text-white">{{ taka(picked.amount) }} <s v-if="picked.list > picked.amount" class="text-sm font-normal text-slate-500 dark:text-slate-400">{{ taka(picked.list) }}</s></p>
                                </div>
                                <div class="sm:text-right">
                                    <p class="text-xs text-slate-600 dark:text-slate-300">New end date</p>
                                    <p class="mt-0.5 text-base font-semibold text-slate-900 dark:text-white">{{ picked.until }}</p>
                                </div>
                            </div>
                            <button v-if="better && canPay" type="button" class="mt-2 w-full rounded-xl bg-emerald-50 p-3 text-left text-sm font-medium text-emerald-900 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-200 dark:hover:bg-emerald-500/20" @click="setMonths(better.months)">
                                {{ monthText(better.months) }} costs {{ better.amount < picked.amount ? 'only' : 'the same,' }} {{ taka(better.amount) }}. <b class="underline">Choose {{ monthText(better.months) }}</b>
                            </button>
                            <p v-if="state.days > 0 && !state.ended" :class="['mt-2', muted]">The days you still have are kept.</p>
                        </fieldset>

                        <div v-if="canPay && gateways.length" class="mt-5 border-t border-slate-100 pt-5 dark:border-slate-700">
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Pay online, renews at once</p>
                            <div class="mt-2 flex flex-wrap gap-2.5">
                                <button v-for="g in gateways" :key="g" type="button" :disabled="form.processing" class="rounded-xl bg-brand-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-brand-700 disabled:opacity-60" @click="payOnline(g)">
                                    {{ form.processing && form.gateway === g ? 'Opening…' : `Pay ${taka(picked.amount)} with ${title(g)}` }}
                                </button>
                            </div>
                            <p v-if="form.errors.gateway" :class="err">{{ form.errors.gateway }}</p>
                        </div>

                        <form v-if="canPay && methods.length" class="mt-5 border-t border-slate-100 pt-5 dark:border-slate-700" @submit.prevent="pay">
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ gateways.length ? 'Or pay by yourself' : 'How to pay' }}</h3>
                            <div v-if="methods.length > 1" class="mt-2 flex flex-wrap gap-2">
                                <label v-for="m in methods" :key="m.id" class="cursor-pointer rounded-lg border px-3.5 py-2 text-sm font-semibold transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
                                    :class="form.method_id === m.id ? 'border-brand-600 bg-brand-50 text-brand-700 dark:border-brand-400 dark:bg-brand-500/15 dark:text-brand-300' : 'border-slate-200 text-slate-700 hover:border-slate-400 dark:border-slate-600 dark:text-slate-200'">
                                    <input v-model="form.method_id" type="radio" :value="m.id" class="sr-only" />{{ m.name }}
                                </label>
                            </div>
                            <ol v-if="method" class="mt-3 space-y-4">
                                <li class="flex gap-3">
                                    <span :class="step" aria-hidden="true">1</span>
                                    <div class="min-w-0 flex-1">
                                        <template v-if="method.action">
                                            <p :class="stepTitle">Open {{ method.name }} and choose <b class="text-base font-bold text-brand-700 dark:text-brand-300">{{ method.action }}</b></p>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">This is a {{ method.type }} number. <span v-if="NOT[method.action]" class="font-medium text-rose-700 dark:text-rose-300">{{ NOT[method.action] }}</span></p>
                                        </template>
                                        <p v-else :class="stepTitle">Open {{ method.name }}{{ method.type ? ` (${method.type})` : '' }}</p>
                                        <p v-if="method.instructions" class="mt-2 whitespace-pre-line break-words text-sm text-slate-600 dark:text-slate-300">{{ method.instructions }}</p>
                                    </div>
                                </li>
                                <li class="flex gap-3">
                                    <span :class="step" aria-hidden="true">2</span>
                                    <div class="min-w-0 flex-1">
                                        <p :class="stepTitle">Pay this amount to this number</p>
                                        <dl class="mt-2 divide-y divide-slate-200 rounded-xl bg-slate-50 px-4 dark:divide-slate-700 dark:bg-slate-900">
                                            <div v-for="r in [{ key: 'number', label: 'Number', show: method.number, value: method.number }, { key: 'amount', label: 'Amount', show: taka(picked.amount), value: picked.amount }]" :key="r.key" class="flex items-center justify-between gap-3 py-2">
                                                <div class="min-w-0"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ r.label }}</dt><dd class="select-all break-all text-base font-semibold tabular-nums text-slate-900 dark:text-white">{{ r.show }}</dd></div>
                                                <button type="button" :class="copyBtn" :aria-label="`Copy ${r.label.toLowerCase()}`" @click="copy(r.value, r.key)">{{ copied === r.key ? 'Copied' : 'Copy' }}</button>
                                            </div>
                                        </dl>
                                    </div>
                                </li>
                                <li class="flex gap-3">
                                    <span :class="step" aria-hidden="true">3</span>
                                    <div class="min-w-0 flex-1">
                                        <p :class="stepTitle">Write the Transaction ID (TrxID) you got</p>
                                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                            <label class="block text-sm"><span class="mb-1 block font-semibold text-slate-700 dark:text-slate-300">Transaction ID</span>
                                                <input v-model="form.trx_id" required maxlength="64" autocomplete="off" placeholder="Example: 9A7B6C5D4E" :class="[input, 'uppercase placeholder:normal-case']" />
                                                <span v-if="form.errors.trx_id" :class="['block', err]">{{ form.errors.trx_id }}</span></label>
                                            <label class="block text-sm"><span class="mb-1 block font-semibold text-slate-700 dark:text-slate-300">Your number (optional)</span>
                                                <input v-model="form.sender" type="tel" maxlength="30" placeholder="01XXXXXXXXX" :class="input" />
                                                <span v-if="form.errors.sender" :class="['block', err]">{{ form.errors.sender }}</span></label>
                                        </div>
                                    </div>
                                </li>
                            </ol>
                            <p v-if="form.errors.method_id" :class="err">{{ form.errors.method_id }}</p>
                            <button type="submit" :disabled="form.processing" class="mt-5 w-full rounded-xl bg-brand-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-700 disabled:opacity-60">{{ form.processing && !form.gateway ? 'Sending…' : `I have paid ${taka(picked.amount)}, send for approval` }}</button>
                            <p class="mt-2 text-center text-xs text-slate-500 dark:text-slate-400">Your plan is extended after we check the payment.</p>
                        </form>
                        <p v-if="!canPay" :class="['mt-4', muted]">Nothing to pay for this plan. Please contact your service provider to renew it.</p>
                        <p v-else-if="!methods.length && !gateways.length" class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Please contact your service provider to pay.</p>
                    </template>
                </section>
            </div>

            <section v-if="requests.length" :class="card">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Payments you sent</h2>
                <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-700">
                    <li v-for="r in requests" :key="r.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ taka(r.amount) }}, {{ monthText(r.months) }}</p>
                            <p class="break-all text-slate-500 dark:text-slate-400">{{ r.date }}, {{ r.method }}, {{ r.trx_id }}</p>
                            <p v-if="r.status === 'rejected' && r.note" class="break-words text-rose-700 dark:text-rose-300">{{ r.note }}</p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="r.status === 'pending' ? 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-rose-50 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300'">{{ r.status === 'pending' ? 'Waiting for approval' : 'Not accepted' }}</span>
                    </li>
                </ul>
            </section>

            <section :class="card">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Payment history</h2>
                <p v-if="!payments.data.length" :class="['mt-2', muted]">No payments yet.</p>
                <ul v-else class="mt-2 divide-y divide-slate-100 dark:divide-slate-700">
                    <li v-for="p in payments.data" :key="p.id" class="flex justify-between gap-4 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ p.plan }}, {{ monthText(p.months) }}</p>
                            <p class="text-slate-500 dark:text-slate-400">{{ [p.date, p.method, p.until && 'valid until ' + p.until].filter(Boolean).join(', ') }}</p>
                        </div>
                        <span class="shrink-0 font-bold tabular-nums text-slate-900 dark:text-white">{{ taka(p.amount) }}</span>
                    </li>
                </ul>
                <Pager :list="payments" :only="['payments']" class="mt-4" />
            </section>
        </div>
    </AuthenticatedLayout>
</template>
