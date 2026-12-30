<script setup>
import { useForm } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import { card, input, primary } from '@/superUi'

const props = defineProps({ plans: Array, features: Array })
const always = 'Website, online booking, voucher, slots, grounds, dashboard, users, logo and settings are in every plan.'
const forms = props.plans.map((p) => ({
    id: p.id,
    clients: p.clients,
    form: useForm({
        name: p.name, description: p.description || '', price_monthly: p.price_monthly, price_yearly: p.price_yearly,
        max_grounds: p.max_grounds, max_users: p.max_users, features: [...p.features],
    }),
}))
const save = (f) => f.form
    .transform((d) => ({ ...d, max_grounds: d.max_grounds || null, max_users: d.max_users || null }))
    .put(route('super.plans.update', f.id), { preserveScroll: true, onSuccess: () => f.form.defaults() })
</script>

<template>
    <SuperLayout title="Plans" :hint="always">
        <div class="grid gap-4 lg:grid-cols-2">
            <form v-for="f in forms" :key="f.id" :class="[card, 'p-4 sm:p-6']" @submit.prevent="save(f)">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ f.form.name || 'Plan' }}</h2>
                    <span class="text-sm text-slate-500 dark:text-slate-400">{{ Number(f.clients).toLocaleString('en-US') }} client(s)</span>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <SuperField label="Plan name" :error="f.form.errors.name"><input v-model="f.form.name" required maxlength="60" :class="input" /></SuperField>
                    <SuperField label="Short description" :error="f.form.errors.description"><input v-model="f.form.description" maxlength="200" :class="input" /></SuperField>
                    <SuperField label="Monthly price (৳)" :error="f.form.errors.price_monthly"><input v-model="f.form.price_monthly" type="number" min="0" step="any" required :class="input" /></SuperField>
                    <SuperField label="Yearly price (৳)" :error="f.form.errors.price_yearly"><input v-model="f.form.price_yearly" type="number" min="0" step="any" required :class="input" /></SuperField>
                    <SuperField label="Maximum grounds" hint="Empty means no limit" :error="f.form.errors.max_grounds"><input v-model="f.form.max_grounds" type="number" min="1" :class="input" /></SuperField>
                    <SuperField label="Maximum users" hint="Empty means no limit" :error="f.form.errors.max_users"><input v-model="f.form.max_users" type="number" min="1" :class="input" /></SuperField>
                </div>
                <fieldset class="mt-5">
                    <div class="flex items-center justify-between gap-3">
                        <legend class="float-left text-sm font-semibold text-slate-700 dark:text-slate-300">Features ({{ f.form.features.length }} of {{ features.length }})</legend>
                        <button type="button" class="text-sm font-semibold text-blue-600 hover:underline dark:text-blue-400" @click="f.form.features = f.form.features.length === features.length ? [] : features.map((x) => x.key)">
                            {{ f.form.features.length === features.length ? 'Clear all' : 'Select all' }}
                        </button>
                    </div>
                    <div class="clear-both mt-2 grid gap-x-4 sm:grid-cols-2">
                        <label v-for="x in features" :key="x.key" class="flex cursor-pointer items-start gap-3 rounded-lg p-2 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <input v-model="f.form.features" type="checkbox" :value="x.key" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-blue-600 focus:ring-blue-600 dark:border-slate-600 dark:bg-slate-800" />
                            <span class="text-sm"><span class="block font-semibold">{{ x.label }}</span><span class="block text-slate-500 dark:text-slate-400">{{ x.hint }}</span></span>
                        </label>
                    </div>
                </fieldset>
                <div class="mt-5 flex items-center gap-3">
                    <button type="submit" :disabled="f.form.processing" :class="primary">{{ f.form.processing ? 'Saving…' : 'Save plan' }}</button>
                    <span v-if="f.form.isDirty" class="text-sm text-amber-700 dark:text-amber-400">Not saved yet</span>
                </div>
            </form>
        </div>
    </SuperLayout>
</template>
