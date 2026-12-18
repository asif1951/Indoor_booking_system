<script setup>
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'

// Backend theke ashe: { today, week, month, day } — protita { from, to, total, count }
const props = defineProps({
    periods: { type: Object, default: () => ({}) },
    noun: { type: String, default: 'entry' },      // entry / entries label
    tone: { type: String, default: 'emerald' },    // emerald | rose
})

const day = ref(props.periods?.day?.from || '')
watch(() => props.periods?.day?.from, (v) => { if (v) day.value = v })

const taka = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 })
const plural = (n) => `${n} ${props.noun === 'entry' ? (n === 1 ? 'entry' : 'entries') : props.noun + (n === 1 ? '' : 's')}`

const fmt = (d) => {
    if (!d) return ''
    const [y, m, dd] = String(d).split('-').map(Number)
    return new Date(y, m - 1, dd).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
}
const range = (p) => (!p ? '' : p.from === p.to ? fmt(p.from) : `${fmt(p.from)} – ${fmt(p.to)}`)

const pick = () => {
    if (!day.value) return
    // baki filter gulo thake, shudhu `day` ses hoy; server ei din er total hisab kore pathay
    const q = Object.fromEntries(new URLSearchParams(window.location.search))
    q.day = day.value
    router.get(window.location.pathname, q, { preserveState: true, preserveScroll: true, replace: true, only: ['periods'] })
}

const cards = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'This Week' },
    { key: 'month', label: 'This Month' },
]
</script>

<template>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <div
            v-for="c in cards"
            :key="c.key"
            class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-700"
        >
            <p class="text-[11px] font-bold uppercase tracking-wider" :class="tone === 'rose' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'">{{ c.label }}</p>
            <p class="mt-1.5 break-words text-2xl font-extrabold tabular-nums text-stone-900 dark:text-white sm:text-3xl">{{ taka(periods[c.key]?.total) }}</p>
            <p class="mt-1 text-xs text-stone-500 dark:text-slate-400">{{ plural(periods[c.key]?.count || 0) }}</p>
            <p class="mt-0.5 text-[11px] text-stone-400 dark:text-slate-500">{{ range(periods[c.key]) }}</p>
        </div>

        <div class="col-span-2 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 lg:col-span-1 dark:bg-slate-900 dark:ring-slate-700">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider" :class="tone === 'rose' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'">Pick a date</p>
                <input
                    v-model="day"
                    type="date"
                    @change="pick"
                    class="h-8 rounded-lg border border-stone-300 bg-white px-2 text-base text-stone-800 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"
                />
            </div>
            <p class="mt-1.5 break-words text-2xl font-extrabold tabular-nums text-stone-900 dark:text-white sm:text-3xl">{{ taka(periods.day?.total) }}</p>
            <p class="mt-1 text-xs text-stone-500 dark:text-slate-400">{{ plural(periods.day?.count || 0) }} · {{ fmt(periods.day?.from) }}</p>
        </div>
    </div>
</template>
