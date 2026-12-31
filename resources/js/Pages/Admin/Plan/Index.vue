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
const monthText = (m) => (m === 12 ? '1 year' : m === 1 ? '1 month' : `${m} months`)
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
const picked = computed(() => props.options.find((o) => o.months === form.months))
const method = computed(() => props.methods.find((m) => m.id === form.method_id))
const canPay = computed(() => props.state.days !== null && picked.value.amount > 0)
const pay = () => form.post(route('admin.plan.pay'), { preserveScroll: true, onSuccess: () => form.reset('trx_id', 'sender') })
const payOnline = (g) => { form.gateway = g; form.post(route('admin.plan.online'), { preserveScroll: true }) }

const copied = ref(false)
const copy = async (text) => {
    try {
        await navigator.clipboard.writeText(text)
        copied.value = true
        setTimeout(() => { copied.value = false }, 1500)
    } catch { notify.error('Could not copy. Please select the number and copy it.') }
}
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
                            <h2 class="mt-0.5 break-words text-2xl font-bold text-slate-900 dark:text-white">{{ plan.name }}</h2>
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
                        <fieldset class="mt-3">
                            <legend class="text-sm font-semibold text-slate-700 dark:text-slate-300">How long?</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <label v-for="o in options" :key="o.months" class="cursor-pointer rounded-xl border p-3 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
                                    :class="form.months === o.months ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/15' : 'border-slate-200 hover:border-slate-400 dark:border-slate-600'">
                                    <input v-model="form.months" type="radio" :value="o.months" class="sr-only" />
                                    <span class="block text-sm font-semibold text-slate-700 dark:text-slate-200">{{ monthText(o.months) }}</span>
                                    <span class="block text-lg font-bold tabular-nums text-slate-900 dark:text-white">{{ taka(o.amount) }}</span>
                                    <s v-if="o.list > o.amount" class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ taka(o.list) }}</s>
                                </label>
                            </div>
                            <p v-if="form.errors.months" :class="err">{{ form.errors.months }}</p>
                            <p :class="['mt-2', muted]">New end date: <b class="text-slate-800 dark:text-slate-100">{{ picked.until }}</b>. Days you still have are kept.</p>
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
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">{{ gateways.length ? 'Or send the money yourself' : 'Send the money' }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <label v-for="m in methods" :key="m.id" class="cursor-pointer rounded-lg border px-3.5 py-2 text-sm font-semibold transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
                                    :class="form.method_id === m.id ? 'border-brand-600 bg-brand-50 text-brand-700 dark:border-brand-400 dark:bg-brand-500/15 dark:text-brand-300' : 'border-slate-200 text-slate-700 hover:border-slate-400 dark:border-slate-600 dark:text-slate-200'">
                                    <input v-model="form.method_id" type="radio" :value="m.id" class="sr-only" />{{ m.name }}
                                </label>
                            </div>
                            <div v-if="method" class="mt-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-900">
                                <p :class="muted">1. Send <b class="text-slate-900 dark:text-white">{{ taka(picked.amount) }}</b> to this {{ method.name }}{{ method.type ? ` (${method.type})` : '' }} number</p>
                                <div class="mt-1 flex flex-wrap items-center gap-3">
                                    <span class="select-all break-all text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ method.number }}</span>
                                    <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-white dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800" @click="copy(method.number)">{{ copied ? 'Copied' : 'Copy' }}</button>
                                </div>
                                <p v-if="method.instructions" class="mt-2 whitespace-pre-line break-words text-sm text-slate-600 dark:text-slate-300">{{ method.instructions }}</p>
                            </div>
                            <p :class="['mt-4', muted]">2. Write the Transaction ID you got</p>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                <label class="block text-sm"><span class="mb-1 block font-semibold text-slate-700 dark:text-slate-300">Transaction ID</span>
                                    <input v-model="form.trx_id" required maxlength="64" autocomplete="off" placeholder="9A7B6C5D4E" :class="[input, 'uppercase placeholder:normal-case']" />
                                    <span v-if="form.errors.trx_id" :class="['block', err]">{{ form.errors.trx_id }}</span></label>
                                <label class="block text-sm"><span class="mb-1 block font-semibold text-slate-700 dark:text-slate-300">Number you sent from (optional)</span>
                                    <input v-model="form.sender" type="tel" maxlength="30" placeholder="01XXXXXXXXX" :class="input" />
                                    <span v-if="form.errors.sender" :class="['block', err]">{{ form.errors.sender }}</span></label>
                            </div>
                            <p v-if="form.errors.method_id" :class="err">{{ form.errors.method_id }}</p>
                            <button type="submit" :disabled="form.processing" class="mt-4 w-full rounded-xl bg-brand-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-brand-700 disabled:opacity-60 sm:w-auto">{{ form.processing && !form.gateway ? 'Sending…' : 'Send for approval' }}</button>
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
