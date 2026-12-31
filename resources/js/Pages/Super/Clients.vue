<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import SuperModal from '@/Components/SuperModal.vue'
import SuperHistory from '@/Components/SuperHistory.vue'
import Pager from '@/Components/Pager.vue'
import { card, danger, input, primary, secondary, taka } from '@/superUi'
import { notify } from '@/toast'

const props = defineProps({ clients: Object, filters: Object, plans: Array, features: Array, blockReasons: Object, baseDomain: String, serverIp: String })

// ---------- filter (backend query) ----------
const f = reactive({ ...props.filters })
let timer = null
const load = () => router.get(route('super.clients.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true, only: ['clients', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(() => [f.plan, f.status], load)

const states = {
    live: ['Running', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'],
    expired: ['Expired', 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
    suspended: ['Blocked', 'bg-rose-50 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300'],
}
const modal = ref(new URLSearchParams(window.location.search).get('new') ? 'edit' : '')
const current = ref(null)
const close = () => { modal.value = '' }
// bondho plan notun kore dewa jay na (backend o check kore); client er nijer plan thake
const usable = computed(() => props.plans.filter((p) => p.is_active || p.id === current.value?.plan_id))
const firstPlan = () => props.plans.find((p) => p.is_active)?.id ?? ''

// ---------- add / edit ----------
const blank = { name: '', slug: '', domain: '', plan_id: firstPlan(), expires_at: '', owner_name: '', owner_email: '', owner_phone: '', password: '', note: '', extra_features: [], discount_type: null, discount_value: null }
const form = useForm({ ...blank })
const openEdit = (c = null) => {
    current.value = c
    form.clearErrors()
    Object.keys(blank).forEach((k) => { form[k] = c ? (c[k] ?? '') : blank[k] })
    form.extra_features = [...(c?.extra_features ?? [])]
    form.discount_type = c?.discount_type ?? null
    if (!c) form.plan_id = firstPlan()
    modal.value = 'edit'
}
const save = () => {
    const o = { preserveScroll: true, onSuccess: close }
    current.value ? form.put(route('super.clients.update', current.value.id), o) : form.post(route('super.clients.store'), o)
}
// plan e ja ache ta bad diye extra dewa jay
const planHas = computed(() => props.plans.find((p) => p.id === form.plan_id)?.features ?? [])
const extraCount = computed(() => form.extra_features.filter((k) => !planHas.value.includes(k)).length)
const extras = (c) => { const has = props.plans.find((p) => p.id === c.plan_id)?.features ?? []; return props.features.filter((x) => c.extra_features.includes(x.key) && !has.includes(x.key)).map((x) => x.label) }
const dealText = (d) => (d.discount_type === 'percent' ? `${Number(d.discount_value)}% off` : `${taka(d.discount_value)} off per month`)
// discount bad diye dam
const deal = (total, months, d) => {
    const off = d.discount_type === 'percent' ? (total * d.discount_value) / 100 : d.discount_type === 'fixed' ? d.discount_value * months : 0
    return Math.max(0, Math.round((total - off) * 100) / 100)
}
const monthly = computed(() => props.plans.find((p) => p.id === form.plan_id)?.price_monthly ?? 0)
const makePassword = () => {
    const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789']
    const n = crypto.getRandomValues(new Uint32Array(14))
    return Array.from(n, (v, i) => { const s = sets[i % 3]; return s[v % s.length] }).join('')
}

// ---------- renew ----------
const renew = useForm({ plan_id: null, months: 1, amount: 0, method: 'bKash', note: '' })
const listPrice = ref(0)
const price = () => {
    const p = props.plans.find((x) => x.id === renew.plan_id)
    if (!p) return
    const years = Math.floor(renew.months / 12)
    listPrice.value = years * p.price_yearly + (renew.months % 12) * p.price_monthly
    renew.amount = deal(listPrice.value, renew.months, current.value)
}
watch(() => [renew.plan_id, renew.months], price)
const openRenew = (c) => {
    current.value = c
    renew.clearErrors()
    Object.assign(renew, { plan_id: c.plan_id, months: 1, note: '' })
    price()
    modal.value = 'renew'
}
const saveRenew = () => renew.post(route('super.clients.renew', current.value.id), { preserveScroll: true, onSuccess: close })

// ---------- block / unblock ----------
const messages = {
    payment: 'Your subscription payment is overdue. Please pay to turn your website on again.',
    terms: 'Your account is blocked because our terms were not followed.',
    security: 'Your account is blocked for now because of a security problem.',
    request: 'Your website is turned off, as you asked.',
    other: '',
}
const blockForm = useForm({ reason: 'payment', message: '', note: '' })
const openBlock = (c) => {
    current.value = c
    blockForm.clearErrors()
    Object.assign(blockForm, { reason: 'payment', message: messages.payment, note: '' })
    modal.value = 'block'
}
// message hate na bodlale karon onujayi nije boshe
watch(() => blockForm.reason, (now, old) => { if (!blockForm.message || blockForm.message === messages[old]) blockForm.message = messages[now] })
const saveBlock = () => blockForm.post(route('super.clients.block', current.value.id), { preserveScroll: true, onSuccess: close })
const unblock = (c) => {
    if (confirm(`Unblock ${c.name}? Their website and panel will work again.`)) router.post(route('super.clients.unblock', c.id), {}, { preserveScroll: true, onSuccess: close })
}

// ---------- permanent delete ----------
const del = useForm({ confirm_name: '', current_password: '' })
const openDelete = (c) => { current.value = c; del.reset(); del.clearErrors(); modal.value = 'delete' }
const saveDelete = () => del.delete(route('super.clients.destroy', current.value.id), { onSuccess: close, onError: () => { del.current_password = '' } })

// ---------- password / open ----------
const pass = useForm({ password: '' })
const openPass = (c) => { current.value = c; pass.clearErrors(); pass.password = makePassword(); modal.value = 'pass' }
const savePass = () => pass.put(route('super.clients.password', current.value.id), { preserveScroll: true, onSuccess: close })
const openPanel = (c) => router.post(route('super.clients.open', c.id), {}, { onError: (e) => notify.error(Object.values(e)[0]) })
const hasFilter = computed(() => f.search || f.plan || f.status)
</script>

<template>
    <SuperLayout title="Clients" :hint="clients.total.toLocaleString('en-US') + ' client(s)'">
        <template #action><button type="button" :class="primary" @click="openEdit()">Add client</button></template>

        <div class="mb-4 grid gap-2 sm:grid-cols-[1fr_auto_auto]">
            <input v-model="f.search" type="search" placeholder="Search name, domain or phone" aria-label="Search clients" :class="input" />
            <select v-model="f.plan" aria-label="Plan" :class="[input, 'pr-9']"><option value="">All plans</option><option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option></select>
            <select v-model="f.status" aria-label="Status" :class="[input, 'pr-9']">
                <option value="">All status</option><option value="live">Running</option><option value="expiring">Expiring in 10 days</option><option value="expired">Expired</option><option value="suspended">Blocked</option>
            </select>
        </div>

        <p v-if="!clients.data.length" :class="[card, 'p-8 text-center text-sm text-slate-500 dark:text-slate-400']">{{ hasFilter ? 'No client matches this filter.' : 'No clients yet. Add your first one.' }}</p>
        <ul class="space-y-3">
            <li v-for="c in clients.data" :key="c.id" :class="[card, 'p-4']">
                <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                    <div class="min-w-0 flex-1 basis-60">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-bold text-slate-900 dark:text-white">{{ c.name }}</h2>
                            <span class="rounded-md px-2 py-0.5 text-xs font-semibold" :class="states[c.state][1]">{{ states[c.state][0] }}</span>
                        </div>
                        <a :href="c.url" target="_blank" rel="noopener" class="mt-0.5 block truncate text-sm text-brand-600 hover:underline dark:text-brand-400">{{ c.url.replace(/^https?:\/\//, '') }}</a>
                        <p class="mt-0.5 truncate text-sm text-slate-500 dark:text-slate-400">{{ [c.owner_name, c.owner_phone].filter(Boolean).join(', ') || 'Main site' }}</p>
                        <p v-if="c.discount_type || extras(c).length" class="mt-1 flex flex-wrap gap-1.5 text-xs font-semibold">
                            <span v-if="c.discount_type" class="rounded-md bg-emerald-50 px-2 py-0.5 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300">{{ dealText(c) }}</span>
                            <span v-if="extras(c).length" class="rounded-md bg-brand-50 px-2 py-0.5 text-brand-800 dark:bg-brand-500/15 dark:text-brand-200">Extra: {{ extras(c).join(', ') }}</span>
                        </p>
                        <p v-if="c.block" class="mt-1 break-words text-sm text-rose-700 dark:text-rose-300">{{ [c.block.reason || 'Blocked', c.block.since && 'since ' + c.block.since].filter(Boolean).join(', ') }}</p>
                    </div>
                    <dl class="grid grid-cols-[5.5rem_6.5rem_4rem] gap-3 text-sm">
                        <div><dt class="text-slate-500 dark:text-slate-400">Plan</dt><dd class="font-semibold">{{ c.plan }}</dd></div>
                        <div><dt class="text-slate-500 dark:text-slate-400">Valid until</dt><dd class="font-semibold">{{ c.expires || 'No expiry' }}</dd></div>
                        <div><dt class="text-slate-500 dark:text-slate-400">Grounds</dt><dd class="font-semibold tabular-nums">{{ c.grounds }}</dd></div>
                    </dl>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" :class="secondary" @click="openPanel(c)">Open panel</button>
                        <button type="button" :class="secondary" @click="openEdit(c)">Edit</button>
                        <template v-if="!c.is_main">
                            <button type="button" :class="secondary" @click="openRenew(c)">Renew</button>
                            <button type="button" :class="secondary" @click="openPass(c)">Password</button>
                            <button type="button" :class="c.block ? secondary : danger" @click="openBlock(c)">{{ c.block ? 'Blocked: details' : 'Block' }}</button>
                            <button type="button" :class="danger" @click="openDelete(c)">Delete</button>
                        </template>
                    </div>
                </div>
            </li>
        </ul>

        <Pager :list="clients" :only="['clients', 'filters']" class="mt-5" />

        <SuperModal v-if="modal === 'edit'" :title="current ? 'Edit ' + current.name : 'Add client'" @close="close">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <SuperField label="Business name" :error="form.errors.name"><input v-model="form.name" required maxlength="120" :class="input" /></SuperField>
                <SuperField label="Plan" :error="form.errors.plan_id"><select v-model="form.plan_id" required :class="input"><option v-for="p in usable" :key="p.id" :value="p.id">{{ p.name }} ({{ taka(p.price_monthly) }}/month)</option></select></SuperField>
                <template v-if="!current?.is_main">
                    <SuperField class="sm:col-span-2" label="Site link" :hint="current ? 'If you change it, the old link still opens the new one. The client must log in again.' : 'Leave it empty to make it from the business name.'" :error="form.errors.slug">
                        <span class="flex items-center gap-2"><input v-model="form.slug" maxlength="50" autocapitalize="none" autocomplete="off" spellcheck="false" placeholder="green-turf" :class="[input, 'min-w-0 flex-1']" /><span class="min-w-0 break-all text-slate-500 dark:text-slate-400">.{{ baseDomain }}</span></span>
                    </SuperField>
                    <SuperField label="Client's domain" hint="Example: myturf.com. You can add it later." :error="form.errors.domain"><input v-model="form.domain" placeholder="myturf.com" autocapitalize="none" :class="input" /></SuperField>
                    <SuperField label="Valid until" hint="Empty means no expiry" :error="form.errors.expires_at"><input v-model="form.expires_at" type="date" :class="input" /></SuperField>
                    <div v-if="form.domain" class="rounded-lg bg-brand-50 p-3 text-sm text-brand-900 sm:col-span-2 dark:bg-brand-500/10 dark:text-brand-200">
                        To connect the domain: at the domain seller, set an <b>A record</b> for <b>@</b> and <b>www</b> to <b>{{ serverIp || 'your server IP' }}</b>. Then add the domain in cPanel, using the same folder as this site.
                    </div>
                </template>
                <SuperField label="Owner name" :error="form.errors.owner_name"><input v-model="form.owner_name" required maxlength="120" :class="input" /></SuperField>
                <SuperField label="Owner phone" :error="form.errors.owner_phone"><input v-model="form.owner_phone" type="tel" maxlength="30" :class="input" /></SuperField>
                <template v-if="!current">
                    <SuperField label="Login email" :error="form.errors.owner_email"><input v-model="form.owner_email" type="email" required autocomplete="off" :class="input" /></SuperField>
                    <SuperField label="Login password" hint="At least 10 characters with capital, small and number" :error="form.errors.password">
                        <span class="flex gap-2"><input v-model="form.password" required autocomplete="off" :class="input" /><button type="button" :class="secondary" @click="form.password = makePassword()">Make</button></span>
                    </SuperField>
                </template>
                <fieldset v-if="!current?.is_main" class="rounded-xl border border-slate-200 p-4 sm:col-span-2 dark:border-slate-700">
                    <legend class="px-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Special discount</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <select v-model="form.discount_type" aria-label="Discount type" :class="input"><option :value="null">No discount</option><option value="percent">Percent (%)</option><option value="fixed">Amount per month (৳)</option></select>
                        <input v-if="form.discount_type" v-model="form.discount_value" type="number" min="0" :max="form.discount_type === 'percent' ? 100 : undefined" step="any" required aria-label="Discount" :placeholder="form.discount_type === 'percent' ? '20' : '300'" :class="input" />
                    </div>
                    <p v-if="form.errors.discount_value" class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ form.errors.discount_value }}</p>
                    <p v-else-if="form.discount_type && form.discount_value" class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ taka(monthly) }} becomes <b>{{ taka(deal(monthly, 1, form)) }}</b> per month. It is taken off each time you renew this client.</p>
                </fieldset>
                <fieldset class="rounded-xl border border-slate-200 p-4 sm:col-span-2 dark:border-slate-700">
                    <legend class="px-1 text-sm font-semibold text-slate-700 dark:text-slate-300">Extra features<template v-if="extraCount"> ({{ extraCount }})</template></legend>
                    <p class="mb-2 text-sm text-slate-500 dark:text-slate-400">Give this client more than their plan, at no extra price. Other clients are not changed.</p>
                    <div class="grid gap-x-3 sm:grid-cols-2">
                        <label v-for="x in features" :key="x.key" class="flex items-center gap-3 rounded-lg p-2 text-sm" :class="planHas.includes(x.key) ? 'text-slate-500 dark:text-slate-400' : 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800'">
                            <input v-if="planHas.includes(x.key)" type="checkbox" checked disabled class="h-5 w-5 rounded border-slate-300 text-slate-400 dark:border-slate-600" />
                            <input v-else v-model="form.extra_features" type="checkbox" :value="x.key" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-600 dark:border-slate-600 dark:bg-slate-800" />
                            <span>{{ x.label }}<span v-if="planHas.includes(x.key)" class="text-xs"> (in plan)</span></span>
                        </label>
                    </div>
                </fieldset>
                <SuperField class="sm:col-span-2" label="Private note" :error="form.errors.note"><input v-model="form.note" maxlength="500" :class="input" /></SuperField>
                <p v-if="current" class="break-all rounded-lg bg-slate-100 p-3 text-sm sm:col-span-2 dark:bg-slate-800">Client login page: <b class="select-all">{{ current.login_url }}</b></p>
                <p v-if="!current" class="text-sm text-slate-500 sm:col-span-2 dark:text-slate-400">The client sets their own logo, site name, contact details, grounds and prices from their panel.</p>
                <div class="sm:col-span-2"><button type="submit" :disabled="form.processing" :class="primary">{{ form.processing ? 'Saving…' : current ? 'Save client' : 'Create client' }}</button></div>
            </form>
        </SuperModal>

        <SuperModal v-if="modal === 'renew'" :title="'Renew ' + current.name" @close="close">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="saveRenew">
                <SuperField label="Plan" :error="renew.errors.plan_id"><select v-model="renew.plan_id" :class="input"><option v-for="p in usable" :key="p.id" :value="p.id">{{ p.name }}</option></select></SuperField>
                <SuperField label="Time" :error="renew.errors.months"><select v-model.number="renew.months" :class="input"><option :value="1">1 month</option><option :value="3">3 months</option><option :value="6">6 months</option><option :value="12">1 year</option><option :value="24">2 years</option></select></SuperField>
                <SuperField label="Amount received (৳)" :error="renew.errors.amount"><input v-model="renew.amount" type="number" min="0" step="any" required :class="input" /></SuperField>
                <SuperField label="Paid by" :error="renew.errors.method"><select v-model="renew.method" :class="input"><option>bKash</option><option>Nagad</option><option>Bank</option><option>Cash</option></select></SuperField>
                <p v-if="current.discount_type" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900 sm:col-span-2 dark:bg-emerald-500/10 dark:text-emerald-200">Normal price {{ taka(listPrice) }}, {{ dealText(current) }}: <b>{{ taka(deal(listPrice, renew.months, current)) }}</b>. You can still change the amount.</p>
                <SuperField class="sm:col-span-2" label="Note" :error="renew.errors.note"><input v-model="renew.note" maxlength="200" :class="input" /></SuperField>
                <p class="text-sm text-slate-500 sm:col-span-2 dark:text-slate-400">Valid until now: {{ current.expires || 'no expiry' }}. Remaining days are kept.<template v-if="current.block"> A client blocked for an overdue payment is unblocked too.</template></p>
                <div class="sm:col-span-2"><button type="submit" :disabled="renew.processing" :class="primary">{{ renew.processing ? 'Saving…' : 'Renew' }}</button></div>
            </form>
            <SuperHistory :url="route('super.clients.payments', current.id)" title="Payment history" empty="No payments yet.">
                <template #default="{ row: h }"><div class="flex flex-wrap justify-between gap-2"><span>{{ [h.date, h.plan, h.months + ' month(s)', h.method].filter(Boolean).join(', ') }}</span><span class="font-semibold tabular-nums">{{ taka(h.amount) }}</span></div></template>
            </SuperHistory>
        </SuperModal>

        <SuperModal v-if="modal === 'block'" :title="(current.block ? 'Blocked: ' : 'Block ') + current.name" @close="close">
            <div v-if="current.block" class="space-y-3 text-sm">
                <p><b>{{ current.block.reason || 'Blocked' }}</b><template v-if="current.block.since">, since {{ current.block.since }}</template></p>
                <p v-if="current.block.message" class="break-words rounded-lg bg-slate-100 p-3 dark:bg-slate-800">{{ current.block.message }}</p>
                <button type="button" :class="primary" @click="unblock(current)">Unblock client</button>
            </div>
            <form v-else class="space-y-4" @submit.prevent="saveBlock">
                <p class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900 dark:bg-rose-500/10 dark:text-rose-200">Their website, online booking and admin panel stop at once. No data is deleted, and you can unblock them any time.</p>
                <SuperField label="Reason" :error="blockForm.errors.reason"><select v-model="blockForm.reason" :class="input"><option v-for="(label, key) in blockReasons" :key="key" :value="key">{{ label }}</option></select></SuperField>
                <SuperField label="Message to the client" hint="Shown to the client on their login page. Their customers do not see it." :error="blockForm.errors.message"><textarea v-model="blockForm.message" rows="3" maxlength="300" :class="input"></textarea></SuperField>
                <SuperField label="Private note" hint="Only you can see this" :error="blockForm.errors.note"><input v-model="blockForm.note" maxlength="300" :class="input" /></SuperField>
                <button type="submit" :disabled="blockForm.processing" class="inline-flex items-center justify-center rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60">{{ blockForm.processing ? 'Blocking…' : 'Block client' }}</button>
            </form>
            <SuperHistory :url="route('super.clients.blocks', current.id)" title="Block history" empty="Never blocked before.">
                <template #default="{ row: b }">
                    <p class="font-semibold">{{ b.reason }}</p>
                    <p class="text-slate-600 dark:text-slate-300">Blocked {{ [b.from, b.by && 'by ' + b.by].filter(Boolean).join(' ') }}</p>
                    <p class="text-slate-600 dark:text-slate-300">{{ b.to ? 'Unblocked ' + [b.to, b.to_by && 'by ' + b.to_by].filter(Boolean).join(' ') : 'Still blocked' }}</p>
                    <p v-if="b.note" class="break-words text-slate-500 dark:text-slate-400">Note: {{ b.note }}</p>
                </template>
            </SuperHistory>
        </SuperModal>

        <SuperModal v-if="modal === 'delete'" :title="'Delete ' + current.name" @close="close">
            <form class="space-y-4" autocomplete="off" @submit.prevent="saveDelete">
                <div class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900 dark:bg-rose-500/10 dark:text-rose-200">
                    <p class="font-semibold">This is permanent. You cannot undo it.</p>
                    <p class="mt-1">Their website, link, logins, bookings, customers, accounts, shop and photos are all deleted. Payments you received stay in your own income. To stop the site for now, use Block.</p>
                </div>
                <p v-if="current.domain" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">After this, remove <b>{{ current.domain }}</b> from cPanel, Domains.</p>
                <SuperField :label="'Type the business name: ' + current.name" :error="del.errors.confirm_name"><input v-model="del.confirm_name" required autocomplete="off" :class="input" /></SuperField>
                <SuperField label="Your super admin password" :error="del.errors.current_password"><input v-model="del.current_password" type="password" required autocomplete="current-password" :class="input" /></SuperField>
                <button type="submit" :disabled="del.processing || del.confirm_name.trim() !== current.name.trim() || !del.current_password" class="inline-flex items-center justify-center rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60">{{ del.processing ? 'Deleting…' : 'Delete permanently' }}</button>
            </form>
        </SuperModal>

        <SuperModal v-if="modal === 'pass'" :title="'New password for ' + current.name" @close="close">
            <form class="space-y-4" @submit.prevent="savePass">
                <p class="break-all rounded-lg bg-slate-100 p-3 text-sm sm:col-span-2 dark:bg-slate-800">Client login page: <b class="select-all">{{ current.login_url }}</b></p>
                <SuperField label="New password" hint="Copy it now and give it to the client. It is not shown again." :error="pass.errors.password"><input v-model="pass.password" required autocomplete="off" :class="input" /></SuperField>
                <button type="submit" :disabled="pass.processing" :class="primary">Save password</button>
            </form>
        </SuperModal>
    </SuperLayout>
</template>
