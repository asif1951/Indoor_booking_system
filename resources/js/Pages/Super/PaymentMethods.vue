<script setup>
import { ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import SuperModal from '@/Components/SuperModal.vue'
import PaymentTabs from '@/Components/PaymentTabs.vue'
import GatewaySettings from '@/Components/GatewaySettings.vue'
import { card, danger, input, primary, secondary } from '@/superUi'

defineProps({ methods: Array, gateways: Object })

const open = ref(false)
const current = ref(null)
const form = useForm({ name: 'bKash', number: '', type: 'Personal', instructions: '', is_active: true })
const edit = (m = null) => {
    current.value = m
    form.clearErrors()
    Object.assign(form, m ? { name: m.name, number: m.number, type: m.type ?? '', instructions: m.instructions ?? '', is_active: m.is_active } : { name: 'bKash', number: '', type: 'Personal', instructions: '', is_active: true })
    open.value = true
}
const save = () => {
    const o = { preserveScroll: true, onSuccess: () => { open.value = false } }
    current.value ? form.put(route('super.payments.methods.update', current.value.id), o) : form.post(route('super.payments.methods.store'), o)
}
const remove = (m) => { if (confirm(`Delete ${m.name} ${m.number}? Clients will not see it any more.`)) router.delete(route('super.payments.methods.destroy', m.id), { preserveScroll: true }) }
</script>

<template>
    <SuperLayout title="Payments" hint="Clients see these in their admin panel, under My Plan.">
        <template #action><button type="button" :class="primary" @click="edit()">Add number</button></template>
        <PaymentTabs active="methods" />

        <section :class="[card, 'p-4 sm:p-5']">
            <h2 class="font-bold text-slate-900 dark:text-white">Your numbers</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The client sends money here and gives you the Transaction ID. You approve it.</p>
            <p v-if="!methods.length" class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Add your bKash, Nagad or bank number so clients can pay.</p>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                <li v-for="m in methods" :key="m.id" class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900 dark:text-white">{{ m.name }}<template v-if="m.type"> ({{ m.type }})</template><span v-if="!m.is_active" class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">Hidden</span></p>
                        <p class="break-all text-base tabular-nums">{{ m.number }}</p>
                        <p v-if="m.instructions" class="break-words text-slate-500 dark:text-slate-400">{{ m.instructions }}</p>
                    </div>
                    <div class="flex gap-2"><button type="button" :class="secondary" @click="edit(m)">Edit</button><button type="button" :class="danger" @click="remove(m)">Delete</button></div>
                </li>
            </ul>
        </section>

        <section :class="[card, 'mt-4 p-4 sm:p-5']">
            <h2 class="font-bold text-slate-900 dark:text-white">Automatic payment (merchant)</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">With a merchant API the client pays online, and the payment and renewal confirm by themselves. In test mode clients do not see it; only you do, from Open panel.</p>
            <div class="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <GatewaySettings v-for="(config, g) in gateways" :key="g" :gateway="g" :config="config" :url="route('super.payments.gateways.update', g)" hint="Needs a merchant account in your own name." />
            </div>
        </section>

        <SuperModal v-if="open" :title="current ? 'Edit number' : 'Add number'" @close="open = false">
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <SuperField label="Name" :error="form.errors.name"><input v-model="form.name" required maxlength="40" list="pay-names" :class="input" /><datalist id="pay-names"><option value="bKash" /><option value="Nagad" /><option value="Rocket" /><option value="Bank" /></datalist></SuperField>
                <SuperField label="Type" hint="Clients are told: Personal = Send Money, Merchant = Payment, Agent = Cash Out. For a bank, write Bank and the branch." :error="form.errors.type"><input v-model="form.type" maxlength="40" :class="input" /></SuperField>
                <SuperField class="sm:col-span-2" label="Number or account" :error="form.errors.number"><input v-model="form.number" required maxlength="60" :class="input" /></SuperField>
                <SuperField class="sm:col-span-2" label="Instructions for the client (optional)" hint="For example: use Send Money, not Cash Out." :error="form.errors.instructions"><textarea v-model="form.instructions" rows="3" maxlength="500" :class="input"></textarea></SuperField>
                <label class="flex items-center gap-2 text-sm font-semibold sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-brand-600 dark:border-slate-600 dark:bg-slate-900" /> Show to clients</label>
                <div class="sm:col-span-2"><button type="submit" :disabled="form.processing" :class="primary">{{ form.processing ? 'Saving…' : 'Save' }}</button></div>
            </form>
        </SuperModal>
    </SuperLayout>
</template>
