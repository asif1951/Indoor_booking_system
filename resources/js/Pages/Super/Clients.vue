<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import SuperModal from '@/Components/SuperModal.vue'
import { card, input, primary, secondary, taka } from '@/superUi'
import { notify } from '@/toast'

const props = defineProps({ clients: Object, filters: Object, plans: Array, baseDomain: String, serverIp: String })

// ---------- filter (backend query) ----------
const f = reactive({ ...props.filters })
let timer = null
const load = () => router.get(route('super.clients.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true, only: ['clients', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(() => [f.plan, f.status], load)

const states = {
    live: ['Running', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'],
    expired: ['Expired', 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
    suspended: ['Off', 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300'],
}
const modal = ref(new URLSearchParams(window.location.search).get('new') ? 'edit' : '')
const current = ref(null)
const close = () => { modal.value = '' }

// ---------- add / edit ----------
const blank = { name: '', slug: '', domain: '', plan_id: props.plans[0]?.id, expires_at: '', owner_name: '', owner_email: '', owner_phone: '', password: '', note: '' }
const form = useForm({ ...blank })
const openEdit = (c = null) => {
    current.value = c
    form.clearErrors()
    Object.keys(blank).forEach((k) => { form[k] = c ? (c[k] ?? '') : blank[k] })
    modal.value = 'edit'
}
const save = () => {
    const o = { preserveScroll: true, onSuccess: close }
    current.value ? form.put(route('super.clients.update', current.value.id), o) : form.post(route('super.clients.store'), o)
}
const makePassword = () => {
    const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789']
    const n = crypto.getRandomValues(new Uint32Array(14))
    return Array.from(n, (v, i) => { const s = sets[i % 3]; return s[v % s.length] }).join('')
}

// ---------- renew ----------
const renew = useForm({ plan_id: null, months: 1, amount: 0, method: 'bKash', note: '' })
const history = ref([])
const price = () => {
    const p = props.plans.find((x) => x.id === renew.plan_id)
    if (!p) return
    const years = Math.floor(renew.months / 12)
    renew.amount = years * p.price_yearly + (renew.months % 12) * p.price_monthly
}
watch(() => [renew.plan_id, renew.months], price)
const openRenew = async (c) => {
    current.value = c
    renew.clearErrors()
    Object.assign(renew, { plan_id: c.plan_id, months: 1, note: '' })
    price()
    history.value = []
    modal.value = 'renew'
    try { history.value = (await window.axios.get(route('super.clients.payments', c.id))).data } catch (e) { notify.error('Could not load the payment history.') }
}
const saveRenew = () => renew.post(route('super.clients.renew', current.value.id), { preserveScroll: true, onSuccess: close })

// ---------- password / on-off / open ----------
const pass = useForm({ password: '' })
const openPass = (c) => { current.value = c; pass.clearErrors(); pass.password = makePassword(); modal.value = 'pass' }
const savePass = () => pass.put(route('super.clients.password', current.value.id), { preserveScroll: true, onSuccess: close })
const toggle = (c) => {
    if (c.status === 'active' && !confirm(`Turn off ${c.name}? Their website and panel will stop. No data is deleted.`)) return
    router.patch(route('super.clients.status', c.id), {}, { preserveScroll: true })
}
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
                <option value="">All status</option><option value="live">Running</option><option value="expiring">Expiring in 10 days</option><option value="expired">Expired</option><option value="suspended">Off</option>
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
                        <a :href="c.url" target="_blank" rel="noopener" class="mt-0.5 block truncate text-sm text-blue-600 hover:underline dark:text-blue-400">{{ c.url.replace(/^https?:\/\//, '') }}</a>
                        <p class="mt-0.5 truncate text-sm text-slate-500 dark:text-slate-400">{{ [c.owner_name, c.owner_phone].filter(Boolean).join(', ') || 'Main site' }}</p>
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
                            <button type="button" :class="secondary" @click="toggle(c)">{{ c.status === 'active' ? 'Turn off' : 'Turn on' }}</button>
                        </template>
                    </div>
                </div>
            </li>
        </ul>

        <nav v-if="clients.last_page > 1" class="mt-5 flex items-center justify-between text-sm" aria-label="Pages">
            <Link v-if="clients.prev_page_url" :href="clients.prev_page_url" preserve-scroll :class="secondary">Previous</Link><span v-else></span>
            <span class="tabular-nums text-slate-500 dark:text-slate-400">Page {{ clients.current_page }} of {{ clients.last_page }}</span>
            <Link v-if="clients.next_page_url" :href="clients.next_page_url" preserve-scroll :class="secondary">Next</Link><span v-else></span>
        </nav>

        <SuperModal v-if="modal === 'edit'" :title="current ? 'Edit ' + current.name : 'Add client'" @close="close">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <SuperField label="Business name" :error="form.errors.name"><input v-model="form.name" required maxlength="120" :class="input" /></SuperField>
                <SuperField label="Plan" :error="form.errors.plan_id"><select v-model="form.plan_id" required :class="input"><option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }} ({{ taka(p.price_monthly) }}/month)</option></select></SuperField>
                <template v-if="!current?.is_main">
                    <SuperField label="Client's domain" hint="Example: myturf.com. You can add it later." :error="form.errors.domain"><input v-model="form.domain" placeholder="myturf.com" autocapitalize="none" :class="input" /></SuperField>
                    <SuperField label="Valid until" hint="Empty means no expiry" :error="form.errors.expires_at"><input v-model="form.expires_at" type="date" :class="input" /></SuperField>
                    <div v-if="form.domain" class="rounded-lg bg-blue-50 p-3 text-sm text-blue-900 sm:col-span-2 dark:bg-blue-500/10 dark:text-blue-200">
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
                <SuperField class="sm:col-span-2" label="Private note" :error="form.errors.note"><input v-model="form.note" maxlength="500" :class="input" /></SuperField>
                <p v-if="current" class="break-all rounded-lg bg-slate-100 p-3 text-sm sm:col-span-2 dark:bg-slate-800">Client login page: <b class="select-all">{{ current.login_url }}</b></p>
                <p v-if="!current" class="text-sm text-slate-500 sm:col-span-2 dark:text-slate-400">The client sets their own logo, site name, contact details, grounds and prices from their panel.</p>
                <div class="sm:col-span-2"><button type="submit" :disabled="form.processing" :class="primary">{{ form.processing ? 'Saving…' : current ? 'Save client' : 'Create client' }}</button></div>
            </form>
        </SuperModal>

        <SuperModal v-if="modal === 'renew'" :title="'Renew ' + current.name" @close="close">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="saveRenew">
                <SuperField label="Plan" :error="renew.errors.plan_id"><select v-model="renew.plan_id" :class="input"><option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option></select></SuperField>
                <SuperField label="Time" :error="renew.errors.months"><select v-model.number="renew.months" :class="input"><option :value="1">1 month</option><option :value="3">3 months</option><option :value="6">6 months</option><option :value="12">1 year</option><option :value="24">2 years</option></select></SuperField>
                <SuperField label="Amount received (৳)" :error="renew.errors.amount"><input v-model="renew.amount" type="number" min="0" step="any" required :class="input" /></SuperField>
                <SuperField label="Paid by" :error="renew.errors.method"><select v-model="renew.method" :class="input"><option>bKash</option><option>Nagad</option><option>Bank</option><option>Cash</option></select></SuperField>
                <SuperField class="sm:col-span-2" label="Note" :error="renew.errors.note"><input v-model="renew.note" maxlength="200" :class="input" /></SuperField>
                <p class="text-sm text-slate-500 sm:col-span-2 dark:text-slate-400">Valid until now: {{ current.expires || 'no expiry' }}. Remaining days are kept.</p>
                <div class="sm:col-span-2"><button type="submit" :disabled="renew.processing" :class="primary">{{ renew.processing ? 'Saving…' : 'Renew' }}</button></div>
            </form>
            <div v-if="history.length" class="mt-6">
                <h3 class="font-bold text-slate-900 dark:text-white">Payment history</h3>
                <ul class="mt-1 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    <li v-for="h in history" :key="h.id" class="flex flex-wrap justify-between gap-2 py-2"><span>{{ h.date }}, {{ h.plan }}, {{ h.months }} month(s), {{ h.method }}</span><span class="font-semibold tabular-nums">{{ taka(h.amount) }}</span></li>
                </ul>
            </div>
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
