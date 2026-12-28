<script setup>
import { computed, ref } from 'vue';

// items: [{ key, name, amount, note?, light, dark }] — light / dark = oi mode er rong
const props = defineProps({
    title: String,
    subtitle: String,
    centerLabel: String,
    items: { type: Array, default: () => [] },
});

const R = 70;
const C = 2 * Math.PI * R;
const GAP = 2;

const taka = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 });

const total = computed(() => props.items.reduce((s, i) => s + i.amount, 0));
const rows = computed(() => props.items
    .filter((i) => i.amount > 0)
    .map((i) => ({ ...i, percent: (i.amount / total.value) * 100 })));

const segments = computed(() => {
    let offset = 0;
    const gap = rows.value.length > 1 ? GAP : 0;
    return rows.value.map((r) => {
        const len = (r.percent / 100) * C;
        const dash = Math.max(1, len - gap);
        const seg = { ...r, dasharray: `${dash} ${C - dash}`, dashoffset: -offset };
        offset += len;
        return seg;
    });
});

const pct = (p) => (p > 0 && p < 1 ? '<1' : Math.round(p)) + '%';
const activeKey = ref(null);
const active = computed(() => rows.value.find((r) => r.key === activeKey.value) || null);
const colors = (i) => ({ '--c': i.light, '--cd': i.dark });
</script>

<template>
    <div class="min-w-0 rounded-2xl border border-stone-200 p-4 sm:p-5 dark:border-slate-700">
        <h4 class="text-sm font-semibold text-stone-800 sm:text-base dark:text-white">{{ title }}</h4>
        <p class="text-xs text-stone-500 dark:text-slate-400">{{ subtitle }}</p>

        <div class="mt-4 flex flex-col items-center gap-5 sm:flex-row lg:flex-col 2xl:flex-row">
            <div class="relative shrink-0">
                <svg viewBox="0 0 200 200" class="h-44 w-44 -rotate-90 sm:h-48 sm:w-48" role="img" :aria-label="title">
                    <circle
                        v-for="s in segments"
                        :key="s.key"
                        cx="100" cy="100" :r="R" fill="none" stroke="currentColor"
                        :stroke-width="activeKey === s.key ? 26 : 22"
                        :stroke-dasharray="s.dasharray"
                        :stroke-dashoffset="s.dashoffset"
                        class="cursor-pointer text-[color:var(--c)] transition-all duration-200 motion-reduce:transition-none dark:text-[color:var(--cd)]"
                        :class="activeKey && activeKey !== s.key ? 'opacity-35' : ''"
                        :style="colors(s)"
                        @mouseenter="activeKey = s.key"
                        @mouseleave="activeKey = null"
                        @click="activeKey = s.key"
                    >
                        <title>{{ s.name }}: {{ taka(s.amount) }} ({{ pct(s.percent) }})</title>
                    </circle>
                </svg>
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-9 text-center">
                    <span class="w-full truncate text-xs font-medium text-stone-500 dark:text-slate-400">{{ active ? active.name : centerLabel }}</span>
                    <span class="mt-0.5 text-xl font-extrabold tracking-tight text-stone-900 dark:text-white">{{ taka(active ? active.amount : total) }}</span>
                    <span v-if="active" class="text-xs font-semibold text-stone-500 dark:text-slate-400">{{ pct(active.percent) }}</span>
                </div>
            </div>

            <ul class="w-full min-w-0 flex-1 space-y-0.5">
                <li v-for="r in rows" :key="r.key">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                        :class="activeKey === r.key ? 'bg-stone-100 dark:bg-slate-700/60' : ''"
                        @mouseenter="activeKey = r.key"
                        @mouseleave="activeKey = null"
                        @focus="activeKey = r.key"
                        @blur="activeKey = null"
                    >
                        <span class="h-3 w-3 shrink-0 rounded-full bg-[color:var(--c)] dark:bg-[color:var(--cd)]" :style="colors(r)"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-stone-800 dark:text-slate-100">{{ r.name }}</span>
                            <span v-if="r.note" class="block text-xs text-stone-500 dark:text-slate-400">{{ r.note }}</span>
                        </span>
                        <span class="shrink-0 text-right">
                            <span class="block text-sm font-bold tabular-nums text-stone-900 dark:text-white">{{ taka(r.amount) }}</span>
                            <span class="block text-xs tabular-nums text-stone-500 dark:text-slate-400">{{ pct(r.percent) }}</span>
                        </span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
