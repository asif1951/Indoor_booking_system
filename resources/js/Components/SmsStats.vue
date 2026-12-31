<script setup>
import { computed } from 'vue'

// Koyta SMS gelo (client admin ar super admin duto page ei)
const props = defineProps({ overview: { type: Object, required: true }, history: { type: Array, default: () => [] }, period: { type: String, default: 'month' } })
const emit = defineEmits(['period'])
const names = { day: ['Today', 'Daily'], week: ['This week', 'Weekly'], month: ['This month', 'Monthly'], year: ['This year', 'Yearly'] }
const num = (n) => Number(n || 0).toLocaleString('en-US')
const max = computed(() => Math.max(1, ...props.history.map((h) => h.sent)))
</script>

<template>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 text-slate-800 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">SMS sent</h2>
        <div class="mt-3 grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
            <button v-for="(n, key) in names" :key="key" type="button" :aria-pressed="period === key"
                class="rounded-xl border p-3 text-left transition-colors sm:p-4"
                :class="period === key ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/20' : 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700'"
                @click="emit('period', key)">
                <span class="block text-sm text-slate-600 dark:text-slate-300">{{ n[0] }}</span>
                <span class="mt-1 block text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ num(overview[key]?.sent) }}</span>
                <span class="block text-sm text-slate-600 dark:text-slate-300">{{ num(overview[key]?.failed) }} failed</span>
            </button>
        </div>
        <h3 class="mt-5 text-sm font-bold text-slate-700 dark:text-slate-200">{{ names[period][1] }} history</h3>
        <p v-if="!history.length" class="mt-2 text-sm text-slate-600 dark:text-slate-300">No SMS sent yet.</p>
        <ul class="mt-2 max-h-80 space-y-2 overflow-y-auto">
            <li v-for="h in history" :key="h.label" class="text-sm">
                <div class="flex justify-between gap-3"><span>{{ h.label }}</span><span class="tabular-nums"><b>{{ num(h.sent) }}</b> sent<template v-if="h.failed">, {{ num(h.failed) }} failed</template></span></div>
                <div class="mt-1 h-1.5 rounded-full bg-slate-100 dark:bg-slate-700"><div class="h-1.5 rounded-full bg-brand-600 dark:bg-brand-400" :style="{ width: (h.sent / max) * 100 + '%' }"></div></div>
            </li>
        </ul>
    </section>
</template>
