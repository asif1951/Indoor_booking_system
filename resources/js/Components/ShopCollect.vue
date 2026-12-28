<script setup>
// Shop er baki joma newar popup (Dues page ar Shop > Dues duitai use kore)
import { watch } from 'vue'
import { useForm } from '@inertiajs/vue3'

const props = defineProps({ target: { type: Object, default: null } }) // { name, phone, due }
const emit = defineEmits(['close'])

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const pay = useForm({ phone: '', amount: '', payment_method: 'cash' })
watch(() => props.target, (d) => {
  if (!d) return
  pay.clearErrors()
  Object.assign(pay, { phone: d.phone, amount: d.due, payment_method: 'cash' })
}, { immediate: true })
const submit = () => pay.post(route('admin.shop.collect'), { preserveScroll: true, onSuccess: () => emit('close') })
</script>

<template>
  <div v-if="target" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="emit('close')">
    <form class="w-full max-w-sm space-y-3 rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-900" @submit.prevent="submit">
      <div>
        <h3 class="text-lg font-extrabold text-stone-900 dark:text-white">Collect shop due</h3>
        <p class="text-sm text-stone-500 dark:text-slate-400">{{ target.name }} · {{ target.phone }} · due {{ money(target.due) }}</p>
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold uppercase text-stone-500 dark:text-slate-400">Amount received (৳)</label>
        <input v-model="pay.amount" type="number" min="1" :max="target.due" step="any" required class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100" />
        <p v-if="pay.errors.amount" class="mt-1 text-xs text-red-500">{{ pay.errors.amount }}</p>
      </div>
      <div class="grid grid-cols-3 gap-2">
        <button v-for="m in ['cash', 'bkash', 'nagad']" :key="m" type="button" @click="pay.payment_method = m" class="rounded-lg border px-2 py-2 text-xs font-bold capitalize" :class="pay.payment_method === m ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-stone-200 text-stone-600 dark:border-slate-600 dark:text-slate-300'">{{ m }}</button>
      </div>
      <div class="flex gap-2 pt-1">
        <button type="button" @click="emit('close')" class="flex-1 rounded-xl bg-stone-100 py-2.5 text-sm font-semibold text-stone-800 dark:bg-slate-800 dark:text-slate-100">Cancel</button>
        <button type="submit" :disabled="pay.processing" class="flex-1 rounded-xl bg-emerald-600 py-2.5 text-sm font-bold text-white disabled:opacity-60">Collect</button>
      </div>
    </form>
  </div>
</template>
