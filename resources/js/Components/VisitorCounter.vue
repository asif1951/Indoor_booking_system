<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
    stats: { type: Object, default: () => ({ today: 0, week: 0, month: 0, year: 0, total: 0 }) },
})

const tiles = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'Last 7 Days' },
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
</script>

<template>
    <section id="visitors" ref="root" class="vc-section" aria-label="Visitor counter">
        <div class="mx-auto w-full px-4 py-10 sm:px-6 lg:px-[50px] sm:py-14">
            <div class="vc-card mx-auto w-full max-w-md overflow-hidden rounded-lg">
                <h2 class="vc-title px-5 py-4 text-center text-lg font-bold sm:text-xl">Visitor Counter</h2>

                <ul>
                    <li
                        v-for="t in tiles"
                        :key="t.key"
                        class="vc-row flex items-center justify-between gap-4 px-5 py-3.5 text-[15px] sm:py-4"
                    >
                        <span class="vc-label">{{ t.label }}</span>
                        <span class="vc-num font-bold tabular-nums">{{ fmt(shown[t.key]) }}</span>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>

<style scoped>
/* Simple + professional: safed card, majhe title, ek line e naam ar number (home page er palette) */
.vc-section { background: rgb(var(--cf-bg, 238 241 248)); }
.vc-card {
    background: rgb(var(--cf-card, 255 255 255));
    color: rgb(var(--cf-t, 11 22 52));
    border: 1px solid rgb(var(--cf-line, 11 22 52) / 0.12);
    border-top: 4px solid rgb(var(--cf-or, 255 107 26));
    box-shadow: 0 10px 28px -18px rgb(11 22 52 / 0.4);
}
.vc-title { border-bottom: 1px solid rgb(var(--cf-line, 11 22 52) / 0.12); }
.vc-row + .vc-row { border-top: 1px solid rgb(var(--cf-line, 11 22 52) / 0.1); }
.vc-label { color: rgb(var(--cf-t, 11 22 52) / 0.75); }
.vc-num { color: rgb(var(--cf-t, 11 22 52)); }
</style>
