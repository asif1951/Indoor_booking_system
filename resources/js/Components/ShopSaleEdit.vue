<script setup>
// Bhul shop sale thik kora (admin only)
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'

const props = defineProps({
    sale: { type: Object, required: true },
    products: { type: Array, default: () => [] },
})
const emit = defineEmits(['close'])

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 })
const round2 = (n) => Math.round(n * 100) / 100

const form = useForm({
    items: props.sale.lines.map((l) => ({ ...l })),
    discount: props.sale.discount,
    payment_method: props.sale.method,
    paid: props.sale.paid,
    customer_name: props.sale.customer || '',
    customer_phone: props.sale.phone || '',
    note: '',
})

const addable = computed(() => props.products.filter((p) => p.is_active && p.stock !== 0 && !form.items.some((i) => i.id === p.id)))
const picked = ref('')
const add = () => {
    const p = props.products.find((x) => x.id === picked.value)
    if (p) form.items.push({ id: p.id, name: p.name, price: Number(p.price), qty: 1 })
    picked.value = ''
}

const subtotal = computed(() => round2(form.items.reduce((s, l) => s + l.price * (Number(l.qty) || 0), 0)))
const total = computed(() => round2(subtotal.value - (Number(form.discount) || 0)))
const isDue = computed(() => form.payment_method === 'due')
const paid = computed(() => (isDue.value ? Number(form.paid) || 0 : total.value))
const due = computed(() => round2(total.value - paid.value))
const back = computed(() => round2(props.sale.paid - paid.value))
const invalid = computed(() => total.value < 0 || due.value < 0 || !form.items.some((i) => Number(i.qty) > 0))
const error = computed(() => Object.values(form.errors)[0])
const submit = () => form.put(route('admin.shop.sales.update', props.sale.id), { preserveScroll: true, onSuccess: () => emit('close') })

const input = 'w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-base text-slate-800 focus:border-brand-500 focus:ring-brand-500 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white dark:placeholder-slate-500'
const label = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-300'
const step = 'h-8 w-8 shrink-0 rounded-lg border border-slate-300 font-bold dark:border-slate-600 dark:text-white'
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/60 sm:items-center sm:p-4" @click.self="emit('close')">
        <form class="max-h-[92dvh] w-full space-y-3 overflow-y-auto rounded-t-3xl bg-white p-5 text-slate-700 sm:max-w-md sm:rounded-2xl dark:bg-slate-800 dark:text-slate-200" @submit.prevent="submit">
            <div>
                <h2 class="font-bold text-slate-800 dark:text-white">Edit sale</h2>
                <p class="text-xs text-slate-500 dark:text-slate-300">{{ sale.time }} · set quantity to 0 to remove an item</p>
            </div>

            <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-600">
                <div v-for="l in form.items" :key="l.id" class="flex items-center justify-between gap-2 text-sm">
                    <span class="min-w-0 flex-1 truncate font-semibold" :class="Number(l.qty) ? '' : 'line-through opacity-50'">{{ l.name }} <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ money(l.price) }}</span></span>
                    <button type="button" :class="step" aria-label="Less" @click="l.qty = Math.max(0, Number(l.qty) - 1)">−</button>
                    <input v-model.number="l.qty" type="number" min="0" max="1000" step="1" aria-label="Quantity" :class="[input, '!w-16 !py-1 text-center']" />
                    <button type="button" :class="step" aria-label="More" @click="l.qty = Number(l.qty) + 1">+</button>
                </div>
                <select v-if="addable.length" v-model="picked" :class="input" aria-label="Add a product" @change="add">
                    <option value="">+ Add another product…</option>
                    <option v-for="p in addable" :key="p.id" :value="p.id">{{ p.name }} · {{ money(p.price) }}</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label :class="label">Discount (৳)</label>
                    <input v-model="form.discount" type="number" min="0" :max="subtotal" step="any" required :class="input" />
                </div>
                <div>
                    <label :class="label">Paid (৳)</label>
                    <input v-if="isDue" v-model="form.paid" type="number" min="0" :max="total" step="any" required :class="input" />
                    <input v-else :value="total" type="text" disabled :class="[input, 'opacity-60']" />
                </div>
            </div>

            <div class="grid grid-cols-4 gap-1.5">
                <button v-for="m in ['cash', 'bkash', 'nagad', 'due']" :key="m" type="button" @click="form.payment_method = m" class="rounded-lg border px-2 py-2 text-xs font-bold capitalize"
                    :class="form.payment_method === m ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 text-slate-600 dark:border-slate-600 dark:text-slate-300'">{{ m }}</button>
            </div>

            <div v-if="isDue" class="grid grid-cols-2 gap-2">
                <input v-model="form.customer_name" type="text" maxlength="100" required placeholder="Customer name *" aria-label="Customer name" :class="input" />
                <input v-model="form.customer_phone" type="tel" inputmode="numeric" maxlength="11" required placeholder="01XXXXXXXXX *" aria-label="Mobile number" :class="input" />
            </div>

            <input v-model="form.note" type="text" maxlength="200" placeholder="Reason (optional)" aria-label="Reason" :class="input" />

            <div class="rounded-xl bg-slate-50 p-3 text-sm font-bold dark:bg-slate-900">
                <div class="flex justify-between"><span>New total</span><span>{{ money(total) }}</span></div>
                <div class="flex justify-between" :class="due > 0 ? 'text-rose-600 dark:text-rose-400' : ''"><span>Due</span><span>{{ money(due) }}</span></div>
                <p v-if="back > 0" class="mt-1 text-xs text-amber-700 dark:text-amber-400">Paid goes down by {{ money(back) }}. If you already took this money, give it back.</p>
            </div>
            <p v-if="error" class="text-xs text-red-500">{{ error }}</p>

            <div class="flex gap-2 pt-1">
                <button type="button" @click="emit('close')" class="flex-1 rounded-xl border border-slate-200 py-2.5 text-sm font-bold text-slate-600 dark:border-slate-600 dark:text-slate-300">Cancel</button>
                <button type="submit" :disabled="form.processing || invalid" class="flex-1 rounded-xl bg-brand-600 py-2.5 text-sm font-bold text-white disabled:opacity-50">Save changes</button>
            </div>
        </form>
    </div>
</template>
