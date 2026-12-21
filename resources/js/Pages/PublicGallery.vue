<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import PublicLayout from '@/Layouts/PublicLayout.vue'
import PublicFooter from '@/Layouts/PublicFooter.vue'

const props = defineProps({ images: { type: Object, required: true } })

const page = usePage()
const siteName = computed(() => page.props.settings?.site_name || 'Indoor')
const items = computed(() => props.images?.data || [])
const links = computed(() => (props.images?.links || []).filter((l) => l.url || l.label))
const lastPage = computed(() => props.images?.last_page || 1)

// ---------- Lightbox ----------
const active = ref(-1)
const open = (i) => { active.value = i; document.documentElement.style.overflow = 'hidden' }
const close = () => { active.value = -1; document.documentElement.style.overflow = '' }
const step = (d) => {
  const n = items.value.length
  if (n) active.value = (active.value + d + n) % n
}
const onKey = (e) => {
  if (active.value < 0) return
  if (e.key === 'Escape') close()
  else if (e.key === 'ArrowRight') step(1)
  else if (e.key === 'ArrowLeft') step(-1)
}
// ---------- Scroll reveal (shudhu opacity + transform, GPU te hoy — page halka thake) ----------
const grid = ref(null)
let io = null

const watchItems = () => {
  const el = grid.value
  if (!el) return
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  el.querySelectorAll('.pg-item:not(.pg-in)').forEach((node, i) => {
    node.style.setProperty('--d', Math.min(i % 8, 7) * 70 + 'ms')
    const img = node.querySelector('img')
    if (img && img.complete && img.naturalWidth) node.classList.add('pg-ok')
    if (reduce || !io) node.classList.add('pg-in')
    else io.observe(node)
  })
}

onMounted(() => {
  window.addEventListener('keydown', onKey)
  if ('IntersectionObserver' in window) {
    io = new IntersectionObserver((entries) => {
      for (const e of entries) {
        if (e.isIntersecting) {
          e.target.classList.add('pg-in')
          io.unobserve(e.target)
        }
      }
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 })
  }
  watchItems()
})
watch(items, () => nextTick(watchItems))

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  io?.disconnect()
  document.documentElement.style.overflow = ''
})

let tx = 0
const ts = (e) => { tx = e.touches[0].clientX }
const te = (e) => {
  const dx = e.changedTouches[0].clientX - tx
  if (Math.abs(dx) > 50) step(dx < 0 ? 1 : -1)
}
</script>

<template>
  <PublicLayout :title="`Gallery — ${siteName}`">
    <Head>
      <meta head-key="desc" name="description" :content="`Photo gallery of ${siteName} — our indoor courts, matches and moments.`" />
    </Head>

    <div class="pg-page">
      <section class="pg-wrap">
        <p class="pg-kicker pg-rise">Moments</p>
        <h1 class="pg-title pg-rise" style="--d: 90ms">{{ siteName }} <span>Gallery</span></h1>

        <p v-if="!items.length" class="pg-empty">No gallery images available yet.</p>

        <div v-else ref="grid" class="pg-grid">
          <button
            v-for="(img, i) in items"
            :key="img.id"
            type="button"
            class="pg-item"
            :aria-label="img.title || 'Open photo'"
            @click="open(i)"
          >
            <img
              @load="$event.target.parentElement.classList.add('pg-ok')"
              :src="img.thumb"
              :alt="img.title || 'Gallery photo'"
              :loading="i < 6 ? 'eager' : 'lazy'"
              :fetchpriority="i < 2 ? 'high' : 'auto'"
              decoding="async"
              width="640"
              height="480"
            />
            <span v-if="img.title" class="pg-cap">{{ img.title }}</span>
          </button>
        </div>

        <nav v-if="lastPage > 1" class="pg-pager" aria-label="Gallery pages">
          <template v-for="(l, i) in links" :key="i">
            <Link
              v-if="l.url"
              :href="l.url"
              preserve-scroll
              class="pg-pg"
              :class="{ 'pg-on': l.active }"
              v-html="l.label"
            />
            <span v-else class="pg-pg pg-off" v-html="l.label" />
          </template>
        </nav>
      </section>

      <!-- Lightbox -->
      <Transition name="pg-fade">
      <div
        v-if="active >= 0 && items[active]"
        class="pg-lb"
        role="dialog"
        aria-modal="true"
        @click.self="close"
        @touchstart.passive="ts"
        @touchend.passive="te"
      >
        <button class="pg-x" aria-label="Close" @click="close">&times;</button>
        <button v-if="items.length > 1" class="pg-nav pg-prev" aria-label="Previous" @click="step(-1)">&#8249;</button>
        <figure>
          <img :key="items[active].id" class="pg-lb-img" :src="items[active].url" :alt="items[active].title || 'Gallery photo'" decoding="async" />
          <figcaption v-if="items[active].title">{{ items[active].title }}</figcaption>
        </figure>
        <button v-if="items.length > 1" class="pg-nav pg-next" aria-label="Next" @click="step(1)">&#8250;</button>
      </div>
      </Transition>
    </div>

    <PublicFooter />
  </PublicLayout>
</template>

<style>
.pg-page { background: rgb(245 247 250); color: rgb(11 22 52); min-height: 70vh; }
:root.dark .pg-page { background: rgb(9 16 38); color: rgb(236 241 255); }
.pg-wrap { max-width: 80rem; margin: 0 auto; padding: 1.5rem 1rem 3rem; }
@media (min-width: 640px) { .pg-wrap { padding: 2rem 1.5rem 4rem; } }
.pg-kicker { font-size: .75rem; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; color: rgb(140 24 40); }
:root.dark .pg-kicker { color: rgb(232 149 157); }
.pg-title { margin-top: .4rem; font-size: clamp(1.8rem, 5vw, 3rem); font-weight: 900; text-transform: uppercase; line-height: 1; }
.pg-title span { color: rgb(159 29 45); }
:root.dark .pg-title span { color: rgb(232 149 157); }
.pg-empty { margin-top: 2rem; opacity: .6; }
.pg-grid { margin-top: 1.75rem; display: grid; gap: .6rem; grid-template-columns: repeat(2, 1fr); }
@media (min-width: 640px) { .pg-grid { gap: 1rem; grid-template-columns: repeat(3, 1fr); } }
@media (min-width: 1024px) { .pg-grid { grid-template-columns: repeat(4, 1fr); } }
.pg-rise { animation: pg-rise .7s cubic-bezier(.2,.7,.2,1) both; animation-delay: var(--d, 0ms); }
@keyframes pg-rise { from { opacity: 0; transform: translate3d(0, 14px, 0); } to { opacity: 1; transform: none; } }
.pg-item { opacity: 0; transform: translate3d(0, 28px, 0) scale(.97); transition: opacity .7s cubic-bezier(.2,.7,.2,1) var(--d, 0ms), transform .7s cubic-bezier(.2,.7,.2,1) var(--d, 0ms), box-shadow .35s ease; will-change: opacity, transform; box-shadow: 0 1px 2px rgb(11 22 52 / .06); }
.pg-item.pg-in { opacity: 1; transform: none; will-change: auto; }
.pg-item.pg-in:hover { box-shadow: 0 14px 30px -12px rgb(11 22 52 / .45); transition-delay: 0ms; }
.pg-item img { opacity: 0; transform: scale(1.08); transition: opacity .6s ease, transform .9s cubic-bezier(.2,.7,.2,1); }
.pg-item.pg-ok img { opacity: 1; transform: none; }
.pg-item.pg-ok:hover img { transform: scale(1.06); }
.pg-lb-img { animation: pg-zoom .35s cubic-bezier(.2,.7,.2,1) both; }
@keyframes pg-zoom { from { opacity: 0; transform: scale(.96); } to { opacity: 1; transform: none; } }
.pg-fade-enter-active, .pg-fade-leave-active { transition: opacity .25s ease; }
.pg-fade-enter-from, .pg-fade-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .pg-rise, .pg-lb-img { animation: none; } .pg-item, .pg-item img { opacity: 1; transform: none; transition: none; } }
.pg-item { position: relative; display: block; overflow: hidden; border-radius: .9rem; aspect-ratio: 4 / 3; background: rgb(11 22 52 / .08); cursor: zoom-in; padding: 0; border: 0; content-visibility: auto; contain-intrinsic-size: 0 220px; }
.pg-item img { width: 100%; height: 100%; object-fit: cover; }
.pg-cap { position: absolute; inset: auto 0 0 0; padding: 1.4rem .75rem .6rem; font-size: .8rem; font-weight: 600; text-align: left; color: #fff; background: linear-gradient(transparent, rgb(0 0 0 / .65)); }
.pg-pager { margin-top: 2rem; display: flex; flex-wrap: wrap; justify-content: center; gap: .4rem; }
.pg-pg { min-width: 2.4rem; padding: .5rem .8rem; text-align: center; border-radius: .6rem; font-weight: 700; font-size: .85rem; background: rgb(11 22 52 / .07); }
.pg-on { background: rgb(159 29 45); color: #fff; }
.pg-off { opacity: .35; }
.pg-lb { position: fixed; inset: 0; z-index: 100; display: flex; align-items: center; justify-content: center; background: rgb(5 10 25 / .94); padding: 1rem; }
.pg-lb figure { margin: 0; max-width: min(96vw, 1200px); text-align: center; color: #fff; }
.pg-lb img { max-width: 100%; max-height: 82vh; border-radius: .6rem; margin: 0 auto; }
.pg-lb figcaption { margin-top: .7rem; font-size: .95rem; }
.pg-x, .pg-nav { position: absolute; color: #fff; background: rgb(255 255 255 / .12); border: 0; border-radius: 9999px; width: 2.75rem; height: 2.75rem; font-size: 1.9rem; line-height: 1; cursor: pointer; }
.pg-x:hover, .pg-nav:hover { background: rgb(255 255 255 / .25); }
.pg-x { top: 1rem; right: 1rem; }
.pg-nav { top: 50%; transform: translateY(-50%); }
.pg-prev { left: .6rem; } .pg-next { right: .6rem; }
@media (max-width: 640px) { .pg-nav { display: none; } }
</style>
