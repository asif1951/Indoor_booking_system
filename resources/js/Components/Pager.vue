<script setup>
// Backend paginator (Laravel paginate) er page link
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({ list: { type: Object, required: true }, only: { type: Array, default: () => [] } })
const num = (n) => Number(n || 0).toLocaleString('en-US')
// prothom ar shesh ta Previous / Next, majher gulo page number
const pages = computed(() => (props.list.links || []).slice(1, -1))
const btn = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg border px-3 font-semibold tabular-nums'
const idle = 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700'
</script>

<template>
    <nav v-if="list.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Pages">
        <span class="tabular-nums text-slate-600 dark:text-slate-300">{{ num(list.from) }} to {{ num(list.to) }} of {{ num(list.total) }}</span>
        <div class="flex items-center gap-1.5">
            <Link v-if="list.prev_page_url" :href="list.prev_page_url" :only="only" preserve-scroll preserve-state :class="[btn, idle]">Previous</Link>
            <template v-for="(l, i) in pages" :key="i">
                <Link v-if="l.url" :href="l.url" :only="only" preserve-scroll preserve-state :aria-current="l.active ? 'page' : undefined"
                    :class="[btn, l.active ? 'border-brand-600 bg-brand-600 text-white' : idle, 'max-sm:hidden']">{{ l.label }}</Link>
                <span v-else class="px-1 text-slate-500 max-sm:hidden dark:text-slate-400">…</span>
            </template>
            <span class="px-1 tabular-nums text-slate-600 sm:hidden dark:text-slate-300">{{ list.current_page }} / {{ list.last_page }}</span>
            <Link v-if="list.next_page_url" :href="list.next_page_url" :only="only" preserve-scroll preserve-state :class="[btn, idle]">Next</Link>
        </div>
    </nav>
</template>
