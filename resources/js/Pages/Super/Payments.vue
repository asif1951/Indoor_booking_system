<script setup>
import { reactive, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import SuperModal from '@/Components/SuperModal.vue'
import PaymentTabs from '@/Components/PaymentTabs.vue'
import Pager from '@/Components/Pager.vue'
import { card, danger, input, primary, taka } from '@/superUi'

const props = defineProps({ payments: Object, filters: Object })

// ---------- filter (backend query) ----------
const f = reactive({ ...props.filters })
let timer = null
const load = () => router.get(route('super.payments.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true, only: ['payments', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(() => f.status, load)

const states = {
    pending: ['Waiting', 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
    approved: ['Approved', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'],
    rejected: ['Rejected', 'bg-rose-50 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300'],
    initiated: ['Not finished', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
    failed: ['Not paid', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
}
const months = (m) => (m === 1 ? '1 month' : `${m} months`)

const modal = ref('')
const current = ref(null)
const close = () => { modal.value = '' }
const ok = useForm({ months: 1, amount: 0 })
const no = useForm({ note: '' })
const openOk = (p) => { current.value = p; ok.clearErrors(); ok.months = p.months; ok.amount = p.amount; modal.value = 'ok' }
const openNo = (p) => { current.value = p; no.clearErrors(); no.note = 'We could not find this Transaction ID. Please check it and send again.'; modal.value = 'no' }
const approve = () => ok.post(route('super.payments.approve', current.value.id), { preserveScroll: true, onSuccess: close })
const reject = () => no.post(route('super.payments.reject', current.value.id), { preserveScroll: true, onSuccess: close })
</script>

<template>
    <SuperLayout title="Payments" hint="Check the money first, then approve. The client's plan is extended at once.">
        <PaymentTabs active="requests" />
        <div class="mb-4 grid gap-2 sm:grid-cols-[1fr_12rem]">
            <input v-model="f.search" type="search" placeholder="Search client or Transaction ID" aria-label="Search" :class="input" />
            <select v-model="f.status" aria-label="Status" :class="input"><option value="pending">Waiting</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="all">All</option></select>
        </div>

        <p v-if="!payments.data.length" :class="[card, 'p-8 text-center text-sm text-slate-500 dark:text-slate-400']">{{ f.status === 'pending' && !f.search ? 'No payment is waiting for you.' : 'No payment found.' }}</p>
        <div class="space-y-3">
            <article v-for="p in payments.data" :key="p.id" :class="[card, 'flex flex-wrap items-center justify-between gap-x-6 gap-y-3 p-4']">
                <div class="min-w-0 text-sm">
                    <p class="flex flex-wrap items-center gap-2"><b class="break-words text-base text-slate-900 dark:text-white">{{ p.client }}</b>
                        <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', states[p.status][1]]">{{ states[p.status][0] }}</span></p>
                    <p class="mt-1 text-slate-600 dark:text-slate-300">{{ [p.plan, months(p.months), p.method, p.phone].filter(Boolean).join(', ') }}</p>
                    <p v-if="p.trx_id" class="mt-1 text-slate-600 dark:text-slate-300">Transaction ID <b class="select-all break-all text-slate-900 dark:text-white">{{ p.trx_id }}</b><template v-if="p.sender">, sent from {{ p.sender }}</template></p>
                    <p class="mt-1 text-slate-500 dark:text-slate-400">{{ p.date }}<template v-if="p.decided">, {{ p.decided_by === 'Automatic' ? 'confirmed automatically' : 'checked by ' + p.decided_by }} {{ p.decided }}</template></p>
                    <p v-if="p.note" class="mt-1 break-words text-slate-500 dark:text-slate-400">{{ p.note }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="mr-2 text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ taka(p.amount) }}</span>
                    <template v-if="p.status === 'pending'">
                        <button type="button" :class="primary" @click="openOk(p)">Approve</button>
                        <button type="button" :class="danger" @click="openNo(p)">Reject</button>
                    </template>
                </div>
            </article>
        </div>
        <Pager :list="payments" class="mt-4" />

        <SuperModal v-if="modal === 'ok'" :title="'Approve ' + current.client" @close="close">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="approve">
                <p class="text-sm text-slate-600 sm:col-span-2 dark:text-slate-300">First check in {{ current.method }} that Transaction ID <b class="select-all break-all">{{ current.trx_id }}</b> really came.</p>
                <SuperField label="Months to add" :error="ok.errors.months"><input v-model="ok.months" type="number" min="1" max="60" required :class="input" /></SuperField>
                <SuperField label="Amount received (৳)" :error="ok.errors.amount"><input v-model="ok.amount" type="number" min="0" step="0.01" required :class="input" /></SuperField>
                <p class="text-sm text-slate-500 sm:col-span-2 dark:text-slate-400">Valid until now: {{ current.ends || 'no expiry' }}. Remaining days are kept.</p>
                <div class="sm:col-span-2"><button type="submit" :disabled="ok.processing" :class="primary">{{ ok.processing ? 'Approving…' : 'Approve and extend' }}</button></div>
            </form>
        </SuperModal>
        <SuperModal v-if="modal === 'no'" :title="'Reject ' + current.client" @close="close">
            <form class="space-y-4" @submit.prevent="reject">
                <SuperField label="Reason" hint="The client sees this in My Plan." :error="no.errors.note"><textarea v-model="no.note" rows="3" maxlength="200" required :class="input"></textarea></SuperField>
                <button type="submit" :disabled="no.processing" :class="danger">{{ no.processing ? 'Rejecting…' : 'Reject payment' }}</button>
            </form>
        </SuperModal>
    </SuperLayout>
</template>
