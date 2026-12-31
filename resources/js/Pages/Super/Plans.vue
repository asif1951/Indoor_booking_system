<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import SuperModal from '@/Components/SuperModal.vue'
import Pager from '@/Components/Pager.vue'
import { card, danger, input, primary, secondary, taka } from '@/superUi'

const props = defineProps({ plans: Object, features: Array, filters: Object })
const always = 'Website, online booking, voucher, slots, grounds, dashboard, users, logo and settings are in every plan.'
const labels = computed(() => Object.fromEntries(props.features.map((f) => [f.key, f.label])))
const limit = (n, word) => (n ? `${n} ${word}${n > 1 ? 's' : ''}` : `Unlimited ${word}s`)

// ---------- filter (backend query) ----------
const f = reactive({ ...props.filters })
let timer = null
const load = () => router.get(route('super.plans.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true, only: ['plans', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(() => f.status, load)

// ---------- add / edit / copy ----------
const open = ref(false)
const current = ref(null)
const blank = { name: '', description: '', price_monthly: '', price_yearly: '', max_grounds: '', max_users: '', features: [] }
const form = useForm({ ...blank })
const openForm = (plan = null, copy = false) => {
    current.value = copy ? null : plan
    form.clearErrors()
    Object.keys(blank).forEach((k) => { form[k] = plan?.[k] ?? blank[k] })
    form.features = [...(plan?.features || [])]
    if (copy) form.name = `${plan.name} copy`.slice(0, 60)
    open.value = true
}
const close = () => { open.value = false }
const allOn = computed(() => form.features.length === props.features.length)
const save = () => {
    const o = { preserveScroll: true, onSuccess: close }
    form.transform((d) => ({ ...d, max_grounds: d.max_grounds || null, max_users: d.max_users || null }))
    current.value ? form.put(route('super.plans.update', current.value.id), o) : form.post(route('super.plans.store'), o)
}
const toggle = (p) => router.patch(route('super.plans.toggle', p.id), {}, { preserveScroll: true })
const remove = (p) => { if (confirm(`Delete the ${p.name} plan?`)) router.delete(route('super.plans.destroy', p.id), { preserveScroll: true }) }
</script>

<template>
    <SuperLayout title="Plans" :hint="always">
        <template #action><button type="button" :class="primary" @click="openForm()">Add plan</button></template>

        <div class="mb-4 grid gap-2 sm:grid-cols-[1fr_auto]">
            <input v-model="f.search" type="search" placeholder="Search plan name" aria-label="Search plans" :class="input" />
            <select v-model="f.status" aria-label="Status" :class="[input, 'pr-9']"><option value="">All plans</option><option value="on">On</option><option value="off">Off</option></select>
        </div>

        <p v-if="!plans.data.length" :class="[card, 'p-8 text-center text-sm text-slate-500 dark:text-slate-400']">{{ f.search || f.status ? 'No plan matches this filter.' : 'No plans yet. Add your first one.' }}</p>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article v-for="p in plans.data" :key="p.id" :class="[card, 'flex flex-col p-5']">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="min-w-0 break-words text-lg font-bold text-slate-900 dark:text-white">{{ p.name }}</h2>
                    <span class="shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold" :class="p.is_active ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300'">{{ p.is_active ? 'On' : 'Off' }}</span>
                </div>
                <p v-if="p.description" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ p.description }}</p>
                <p class="mt-3 text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ taka(p.price_monthly) }}<span class="text-sm font-medium text-slate-500 dark:text-slate-400"> a month</span></p>
                <p class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ taka(p.price_yearly) }} a year</p>
                <p class="mt-3 text-sm font-semibold">{{ limit(p.max_grounds, 'ground') }}, {{ limit(p.max_users, 'user').toLowerCase() }}</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                    <b>{{ p.features.length }} of {{ features.length }} features</b><template v-if="p.features.length && p.features.length < features.length">: {{ p.features.map((k) => labels[k]).filter(Boolean).join(', ') }}</template>
                </p>
                <Link :href="route('super.clients.index', { plan: p.id })" class="mt-3 w-fit text-sm font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ Number(p.clients).toLocaleString('en-US') }} client{{ p.clients === 1 ? '' : 's' }}</Link>
                <div class="mt-auto flex flex-wrap gap-2 pt-4">
                    <button type="button" :class="secondary" @click="openForm(p)">Edit</button>
                    <button type="button" :class="secondary" @click="openForm(p, true)">Copy</button>
                    <button type="button" :class="secondary" @click="toggle(p)">{{ p.is_active ? 'Turn off' : 'Turn on' }}</button>
                    <button v-if="p.can_delete" type="button" :class="danger" @click="remove(p)">Delete</button>
                </div>
            </article>
        </div>
        <Pager :list="plans" :only="['plans', 'filters']" class="mt-5" />

        <SuperModal v-if="open" :title="current ? 'Edit ' + current.name : 'Add plan'" @close="close">
            <form @submit.prevent="save">
                <p v-if="current?.clients" class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ current.clients }} client(s) use this plan. Feature and limit changes reach them at once.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <SuperField label="Plan name" :error="form.errors.name"><input v-model="form.name" required maxlength="60" :class="input" /></SuperField>
                    <SuperField label="Short description" :error="form.errors.description"><input v-model="form.description" maxlength="200" :class="input" /></SuperField>
                    <SuperField label="Monthly price (৳)" :error="form.errors.price_monthly"><input v-model="form.price_monthly" type="number" min="0" step="any" required :class="input" /></SuperField>
                    <SuperField label="Yearly price (৳)" :error="form.errors.price_yearly"><input v-model="form.price_yearly" type="number" min="0" step="any" required :class="input" /></SuperField>
                    <SuperField label="Maximum grounds" hint="Empty means no limit" :error="form.errors.max_grounds"><input v-model="form.max_grounds" type="number" min="1" max="1000" :class="input" /></SuperField>
                    <SuperField label="Maximum users" hint="Empty means no limit" :error="form.errors.max_users"><input v-model="form.max_users" type="number" min="1" max="1000" :class="input" /></SuperField>
                </div>
                <fieldset class="mt-5">
                    <div class="flex items-center justify-between gap-3">
                        <legend class="float-left text-sm font-semibold text-slate-700 dark:text-slate-300">Features ({{ form.features.length }} of {{ features.length }})</legend>
                        <button type="button" class="text-sm font-semibold text-brand-600 hover:underline dark:text-brand-400" @click="form.features = allOn ? [] : features.map((x) => x.key)">{{ allOn ? 'Clear all' : 'Select all' }}</button>
                    </div>
                    <div class="clear-both mt-2 grid gap-x-4 sm:grid-cols-2">
                        <label v-for="x in features" :key="x.key" class="flex cursor-pointer items-start gap-3 rounded-lg p-2 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <input v-model="form.features" type="checkbox" :value="x.key" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-600 dark:border-slate-600 dark:bg-slate-800" />
                            <span class="text-sm"><span class="block font-semibold">{{ x.label }}</span><span class="block text-slate-500 dark:text-slate-400">{{ x.hint }}</span></span>
                        </label>
                    </div>
                </fieldset>
                <button type="submit" :disabled="form.processing" :class="[primary, 'mt-5']">{{ form.processing ? 'Saving…' : current ? 'Save plan' : 'Create plan' }}</button>
            </form>
        </SuperModal>
    </SuperLayout>
</template>
