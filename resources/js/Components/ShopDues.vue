<script setup>
// Shop er baki (paani / cold drinks) — Dues page e dekhay, ekhan thekei taka joma
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'

defineProps({
  dues: { type: Array, default: () => [] },
  total: { type: Number, default: 0 },
})

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const target = ref(null)
const pay = useForm({ phone: '', amount: '', payment_method: 'cash' })
const open = (d) => {
  target.value = d
  pay.clearErrors()
  Object.assign(pay, { phone: d.phone, amount: d.due, payment_method: 'cash' })
}
const close = () => { target.value = null }
const submit = () => pay.post(route('admin.shop.collect'), { preserveScroll: true, onSuccess: close })
</script>

<template>
  <section v-if="dues.length" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700">
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-extrabold text-stone-900 dark:text-white">🥤 Shop dues</h2>
      <span class="text-base font-extrabold text-rose-600 dark:text-rose-400">{{ money(total) }}</span>
    </div>
    <ul class="mt-2 divide-y divide-stone-100 dark:divide-slate-800">
      <li v-for="d in dues" :key="d.phone" class="flex flex-wrap items-center justify-between gap-2 py-3">
        <div class="min-w-0 flex-1 basis-48">
          <p class="truncate text-sm font-bold text-stone-800 dark:text-slate-100">{{ d.name }} <span class="font-medium text-stone-500 dark:text-slate-400">· {{ d.phone }}</span></p>
          <p class="break-words text-xs text-stone-500 dark:text-slate-400">{{ d.items }} · {{ d.date }}</p>
        </div>
        <div class="flex items-center gap-3">
          <span class="text-sm font-extrabold text-rose-600 dark:text-rose-400">{{ money(d.due) }}</span>
          <button type="button" @click="open(d)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Collect</button>
        </div>
      </li>
    </ul>

    <div v-if="target" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="close">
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
          <button type="button" @click="close" class="flex-1 rounded-xl bg-stone-100 py-2.5 text-sm font-semibold text-stone-800 dark:bg-slate-800 dark:text-slate-100">Cancel</button>
          <button type="submit" :disabled="pay.processing" class="flex-1 rounded-xl bg-emerald-600 py-2.5 text-sm font-bold text-white disabled:opacity-60">Collect</button>
        </div>
      </form>
    </div>
  </section>
</template>
