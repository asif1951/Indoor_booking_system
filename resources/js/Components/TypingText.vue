<script setup>
// Hero er lekha: line gulo ek ek kore type hoy, abar muche jay. Alada component, tai protita okkhore puro home page abar render hoy na.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  lines: { type: Array, required: true }, // "{name}" er jaygay site er nam boshe
  name: { type: String, default: '' },
  tag: { type: String, default: 'p' },
  speed: { type: Number, default: 85 }, // ek okkhor type hote koto ms
  hold: { type: Number, default: 1900 }, // puro line koto ms thake
})

// Bangla juktakkhor / kar jeno bhenge na dekhay, tai grapheme dhore kati
const seg = typeof Intl !== 'undefined' && Intl.Segmenter ? new Intl.Segmenter('bn', { granularity: 'grapheme' }) : null
const split = (s) => (seg ? [...seg.segment(s)].map((x) => x.segment) : [...s])

// line => [{ c: okkhor, n: site er nam er ongsho kina }]
const items = computed(() => props.lines.map((line) =>
  line.split(/(\{name\})/).flatMap((part) =>
    split(part === '{name}' ? props.name : part).map((c) => ({ c, n: part === '{name}' })))))

const runs = (chars) => {
  const out = []
  for (const { c, n } of chars) {
    const last = out[out.length - 1]
    if (last && last.n === n) last.text += c
    else out.push({ n, text: c })
  }
  return out
}
const full = computed(() => items.value.map(runs))

const index = ref(0)
const count = ref(items.value[0].length) // prothome puro line: page khulei lekha dekha jay
const shown = computed(() => runs(items.value[index.value].slice(0, count.value)))

const root = ref(null)
let timer = null
let erasing = false
let inView = true
let observer = null

const stop = () => { clearTimeout(timer); timer = null }
const wait = (ms) => { timer = setTimeout(step, ms) }
function step() {
  const len = items.value[index.value].length
  if (!erasing) {
    if (count.value < len) { count.value++; return wait(count.value < len ? props.speed : props.hold) }
    erasing = true
  }
  if (count.value > 0) { count.value--; return wait(props.speed / 2) }
  erasing = false
  index.value = (index.value + 1) % items.value.length
  wait(350)
}

// Screen er baire / onno tab e thakle kono kaj kore na
function sync() {
  stop()
  if (inView && !document.hidden && items.value.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) wait(props.hold)
}

// page er onno data refresh hole lekha jeno abar prothom theke shuru na hoy
watch(() => props.lines.join('\n') + props.name, () => {
  index.value = 0
  count.value = items.value[0].length
  erasing = false
  sync()
})

onMounted(() => {
  document.addEventListener('visibilitychange', sync)
  if (window.IntersectionObserver) {
    observer = new IntersectionObserver(([e]) => { inView = e.isIntersecting; sync() })
    observer.observe(root.value)
  }
  sync()
})
onBeforeUnmount(() => {
  stop()
  observer?.disconnect()
  document.removeEventListener('visibilitychange', sync)
})
</script>

<template>
  <component :is="tag" ref="root" class="typing">
    <span class="sr-only">{{ full.map((l) => l.map((r) => r.text).join('')).join(' · ') }}</span>
    <span aria-hidden="true" class="grid">
      <!-- Shob line er jayga age theke dhora: type howar somoy page lafay na -->
      <span v-for="(l, i) in full" :key="i" class="invisible col-start-1 row-start-1">{{ l.map((r) => r.text).join('') }}<i class="typing-caret"></i></span>
      <span class="col-start-1 row-start-1"><span v-for="(r, i) in shown" :key="i" :class="r.n && 'typing-name'">{{ r.text }}</span><i class="typing-caret typing-on"></i></span>
    </span>
  </component>
</template>

<style scoped>
/* Bangla phone / computer er nijer font e: barti download nai */
.typing { font-family: 'Hanken Grotesk', 'Noto Sans Bengali', 'Nirmala UI', 'Bangla Sangam MN', system-ui, sans-serif; overflow-wrap: anywhere; text-shadow: 0 2px 14px rgb(0 0 0 / 0.35); }
.typing-name { color: rgb(var(--b300)); }
.typing-caret { display: inline-block; width: max(2px, 0.06em); height: 0.9em; margin-left: 4px; border-radius: 9px; transform: translateY(0.1em); background: rgb(var(--b300)); }
.typing-on { animation: typing-blink 0.9s steps(1) infinite; }
@keyframes typing-blink { 0%, 45% { opacity: 1; } 55%, 100% { opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .typing-on { animation: none; } }
</style>
