<script setup>
// Shop er baki (paani / cold drinks) — Dues page e dekhay, ekhan thekei taka joma
import { ref } from 'vue'
import ShopCollect from '@/Components/ShopCollect.vue'
import Pager from '@/Components/Pager.vue'

defineProps({
  dues: { type: Object, required: true },
  total: { type: Number, default: 0 },
})

const money = (n) => '৳' + Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })
const target = ref(null)
</script>

<template>
  <section v-if="dues.data.length" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700">
    <div class="flex items-center justify-between gap-3">
      <h2 class="text-base font-extrabold text-stone-900 dark:text-white">🥤 Shop dues</h2>
      <span class="text-base font-extrabold text-rose-600 dark:text-rose-400">{{ money(total) }}</span>
    </div>
    <ul class="mt-2 divide-y divide-stone-100 dark:divide-slate-800">
      <li v-for="d in dues.data" :key="d.phone" class="flex flex-wrap items-center justify-between gap-2 py-3">
        <div class="min-w-0 flex-1 basis-48">
          <p class="truncate text-sm font-bold text-stone-800 dark:text-slate-100">{{ d.name }} <span class="font-medium text-stone-500 dark:text-slate-400">· {{ d.phone }}</span></p>
          <p class="break-words text-xs text-stone-500 dark:text-slate-400">{{ d.items }} · since {{ d.since }}</p>
        </div>
        <div class="flex items-center gap-3">
          <span class="text-sm font-extrabold text-rose-600 dark:text-rose-400">{{ money(d.due) }}</span>
          <button type="button" @click="target = d" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Collect</button>
        </div>
      </li>
    </ul>
    <Pager :list="dues" class="mt-3" />

    <ShopCollect :target="target" @close="target = null" />
  </section>
</template>
