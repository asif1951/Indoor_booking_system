<script setup>
// Collect kora booking er list + payment edit (admin only)
import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'

defineProps({ list: { type: Object, required: true } })

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const t12 = (t) => {
    if (!t) return ''
    const [h, m] = String(t).split(':').map(Number)
    return `${h % 12 || 12}:${String(m || 0).padStart(2, '0')} ${h >= 12 && h < 24 ? 'PM' : 'AM'}`
}
const dateFmt = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
const round2 = (n) => Math.round(n * 100) / 100

const target = ref(null)
const form = useForm({ discount: 0, paid: 0, note: '' })
const open = (d) => {
    target.value = d
    form.clearErrors()
    Object.assign(form, { discount: d.discount, paid: d.paid, note: '' })
}
const close = () => { target.value = null }
const due = computed(() => round2((target.value?.total || 0) - (Number(form.discount) || 0) - (Number(form.paid) || 0)))
const refund = computed(() => round2((target.value?.paid || 0) - (Number(form.paid) || 0)))
const changed = computed(() => !!target.value && (Number(form.discount) !== target.value.discount || Number(form.paid) !== target.value.paid))
const submit = () => form.put(route('admin.dues.adjust', target.value.id), { preserveScroll: true, onSuccess: close })

const input = 'w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-500'
const lbl = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-slate-400'
const muted = 'text-xs text-stone-500 dark:text-slate-400'
</script>

<template>
    <div class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700">
        <table class="w-full min-w-[820px] text-left text-sm">
            <thead class="bg-stone-50 text-xs uppercase tracking-wider text-stone-500 dark:bg-slate-800 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3">Customer</th><th class="px-4 py-3">Booking</th>
                    <th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Discount</th>
                    <th class="px-4 py-3 text-right">Paid</th><th class="px-4 py-3 text-right">Due</th><th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100 dark:divide-slate-800">
                <tr v-for="d in list.data" :key="d.id" class="align-top text-stone-800 dark:text-slate-100">
                    <td class="px-4 py-3">
                        <div class="font-bold">{{ d.name }}</div>
                        <div :class="muted">{{ d.phone }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div>{{ dateFmt(d.date) }} · {{ t12(d.start) }} – {{ t12(d.end) }}</div>
                        <div :class="muted">{{ d.ground || '—' }}</div>
                        <div v-if="d.edit" class="mt-1 text-xs text-amber-700 dark:text-amber-400">
                            Edited by {{ d.edit.by }}, {{ d.edit.at }}:
                            paid {{ money(d.edit.old_paid) }} → {{ money(d.edit.new_paid) }},
                            discount {{ money(d.edit.old_discount) }} → {{ money(d.edit.new_discount) }}<template v-if="d.edit.note"> · {{ d.edit.note }}</template>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ money(d.total) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-amber-600 dark:text-amber-400">{{ d.discount > 0 ? money(d.discount) : '—' }}</td>
                    <td class="px-4 py-3 text-right tabular-nums text-emerald-600 dark:text-emerald-400">{{ money(d.paid) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums" :class="d.due > 0 ? 'font-bold text-rose-600 dark:text-rose-400' : ''">{{ money(d.due) }}</td>
                    <td class="px-4 py-3 text-right">
                        <button type="button" @click="open(d)" class="rounded-lg px-3 py-1.5 text-xs font-bold text-stone-700 ring-1 ring-stone-300 hover:bg-stone-50 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-800">Edit</button>
                    </td>
                </tr>
                <tr v-if="!list.data.length">
                    <td colspan="7" class="px-4 py-10 text-center text-stone-500 dark:text-slate-400">No collected payments found.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <nav v-if="list.last_page > 1" class="flex flex-wrap gap-1.5">
        <template v-for="l in list.links" :key="l.label">
            <Link v-if="l.url" :href="l.url" preserve-scroll class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-stone-200 dark:ring-slate-700"
                :class="l.active ? 'bg-emerald-600 text-white ring-emerald-600' : 'bg-white text-stone-700 hover:bg-stone-50 dark:bg-slate-900 dark:text-slate-200'" v-html="l.label" />
            <span v-else class="rounded-lg px-3 py-1.5 text-sm text-stone-400 ring-1 ring-stone-200 dark:ring-slate-700" v-html="l.label" />
        </template>
    </nav>

    <div v-if="target" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="close">
        <form @submit.prevent="submit" class="max-h-full w-full max-w-sm space-y-4 overflow-y-auto rounded-2xl bg-white p-5 text-stone-800 shadow-xl dark:bg-slate-900 dark:text-slate-100 dark:ring-1 dark:ring-slate-700">
            <div>
                <h3 class="text-lg font-extrabold text-stone-900 dark:text-white">Edit payment</h3>
                <p class="text-sm text-stone-500 dark:text-slate-400">{{ target.name }} · {{ target.phone }}</p>
            </div>
            <div class="flex justify-between rounded-xl bg-stone-50 p-3 text-sm text-stone-700 dark:bg-slate-800 dark:text-slate-200">
                <span>Booking total</span><b>{{ money(target.total) }}</b>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label :class="lbl">Discount (৳)</label>
                    <input v-model="form.discount" type="number" min="0" :max="target.total" step="any" required :class="input" />
                </div>
                <div>
                    <label :class="lbl">Paid (৳)</label>
                    <input v-model="form.paid" type="number" min="0" :max="target.total" step="any" required :class="input" />
                </div>
            </div>
            <p v-if="form.errors.discount || form.errors.paid" class="text-xs text-red-500">{{ form.errors.discount || form.errors.paid }}</p>
            <div>
                <label :class="lbl">Reason (optional)</label>
                <input v-model="form.note" type="text" maxlength="200" placeholder="e.g. discount was missed" :class="input" />
            </div>
            <div class="text-sm font-bold">
                <p :class="due > 0 ? 'text-rose-600 dark:text-rose-400' : due < 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400'">
                    {{ due < 0 ? 'Paid + discount is more than the total' : 'Due after saving: ' + money(due) }}
                </p>
                <p v-if="refund > 0" class="mt-1 text-xs text-amber-700 dark:text-amber-400">Paid goes down by {{ money(refund) }}. If you already took this money, give it back.</p>
            </div>
            <div class="flex gap-2">
                <button type="button" @click="close" class="flex-1 rounded-xl bg-stone-100 px-4 py-2.5 text-sm font-semibold text-stone-800 dark:bg-slate-800 dark:text-slate-100">Cancel</button>
                <button type="submit" :disabled="form.processing || !changed || due < 0" class="flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-50">Save changes</button>
            </div>
        </form>
    </div>
</template>
