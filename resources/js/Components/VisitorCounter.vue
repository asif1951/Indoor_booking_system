<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
    stats: { type: Object, default: () => ({ today: 0, week: 0, month: 0, year: 0, total: 0 }) },
})

const tiles = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'This Week' },
    { key: 'month', label: 'This Month' },
    { key: 'year', label: 'This Year' },
    { key: 'total', label: 'Total' },
]

const target = (k) => Math.max(0, Number(props.stats?.[k]) || 0)

// 0 theke 1,2,3… kore ucche (screen e ashle ekbar)
const shown = ref({ today: 0, week: 0, month: 0, year: 0, total: 0 })
const root = ref(null)
let started = false
let raf = null
let io = null

const run = () => {
    if (started) return
    started = true

    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const goals = Object.fromEntries(tiles.map((t) => [t.key, target(t.key)]))
    if (reduce) {
        shown.value = { ...goals }
        return
    }

    // choto number hole 1-1 kore dhire, boro hole max ~2.4s
    const max = Math.max(...Object.values(goals), 1)
    const duration = Math.min(2400, Math.max(900, max * 140))
    const t0 = performance.now()

    const tick = (now) => {
        const p = Math.min(1, (now - t0) / duration)
        const eased = 1 - Math.pow(1 - p, 2.2)
        const next = {}
        for (const k in goals) next[k] = Math.floor(goals[k] * eased + (p === 1 ? 0.5 : 0))
        shown.value = next
        if (p < 1) raf = requestAnimationFrame(tick)
        else shown.value = { ...goals }
    }
    raf = requestAnimationFrame(tick)
}

onMounted(() => {
    if (!('IntersectionObserver' in window)) return run()
    io = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                run()
                io && io.disconnect()
            }
        },
        { threshold: 0.35 }
    )
    io.observe(root.value)
})

onBeforeUnmount(() => {
    if (raf) cancelAnimationFrame(raf)
    if (io) io.disconnect()
})

const fmt = (n) => Number(n).toLocaleString('en-US')
const live = computed(() => target('today') > 0)
</script>

<template>
    <section id="visitors" ref="root" class="vc-wrap relative isolate overflow-hidden text-white" aria-label="Visitor counter">
        <svg class="pointer-events-none absolute inset-0 -z-10 h-full w-full text-white/[0.07]" viewBox="0 0 1200 260" preserveAspectRatio="xMidYMid slice" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <line x1="600" y1="0" x2="600" y2="260" />
            <circle cx="600" cy="130" r="80" />
        </svg>

        <div class="mx-auto max-w-6xl px-4 py-9 sm:px-6 sm:py-12">
            <div class="flex items-center justify-center gap-2.5 text-center sm:justify-start sm:text-left">
                <span class="relative flex h-2.5 w-2.5">
                    <span v-if="live" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#FF6B1A] opacity-70"></span>
                    <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-[#FF6B1A]"></span>
                </span>
                <h2 class="vc-display text-2xl font-black uppercase tracking-wide sm:text-3xl">Visitor Counter</h2>
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3 sm:mt-6 sm:grid-cols-3 sm:gap-4 lg:grid-cols-5">
                <div
                    v-for="t in tiles"
                    :key="t.key"
                    class="vc-tile rounded-md px-4 py-4 sm:py-5"
                    :class="[t.key === 'total' ? 'vc-tile-hot col-span-2 sm:col-span-1' : '']"
                >
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em]" :class="t.key === 'total' ? 'text-[#0B1634]/70' : 'text-[#FF8A46]'">{{ t.label }}</p>
                    <p class="vc-display mt-1.5 text-4xl font-black tabular-nums leading-none sm:text-5xl" :class="t.key === 'total' ? 'text-[#0B1634]' : 'text-white'">
                        {{ fmt(shown[t.key]) }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.vc-wrap { background: #0b1634; border-top: 4px solid #ff6b1a; }
.vc-display { font-family: 'Big Shoulders Display', 'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif; letter-spacing: 0.01em; }
.vc-tile { background: rgb(255 255 255 / 0.06); border: 1px solid rgb(255 255 255 / 0.14); transition: transform 0.2s ease, border-color 0.2s ease; }
.vc-tile:hover { transform: translateY(-2px); border-color: rgb(255 107 26 / 0.7); }
.vc-tile-hot { background: #ff6b1a; border-color: #ff6b1a; }
</style>
