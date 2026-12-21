<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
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
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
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
        <p v-reveal class="pg-kicker">Moments</p>
        <h1 v-reveal="90" class="pg-title">{{ siteName }} <span>Gallery</span></h1>

        <p v-if="!items.length" class="pg-empty">No gallery images available yet.</p>

        <div v-else class="pg-grid">
          <button
            v-for="(img, i) in items"
            :key="img.id"
            type="button"
            v-reveal:zoom="(i % 4) * 90"
            class="pg-item"
            :aria-label="img.title || 'Open photo'"
            @click="open(i)"
          >
            <img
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
.pg-kicker { font-size: .68rem; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; color: rgb(140 24 40); }
@media (min-width: 640px) { .pg-kicker { font-size: .75rem; } }
:root.dark .pg-kicker { color: rgb(232 149 157); }
.pg-title { margin-top: .35rem; max-width: 100%; font-size: 1.55rem; font-weight: 900; text-transform: uppercase; line-height: 1.08; letter-spacing: .005em; overflow-wrap: anywhere; text-wrap: balance; }
@media (min-width: 375px) { .pg-title { font-size: 1.8rem; } }
@media (min-width: 425px) { .pg-title { font-size: 2rem; } }
@media (min-width: 640px) { .pg-title { margin-top: .5rem; font-size: 2.5rem; } }
@media (min-width: 1024px) { .pg-title { font-size: 3rem; } }
@media (min-width: 1280px) { .pg-title { font-size: 3.4rem; } }
.pg-title span { color: rgb(159 29 45); }
:root.dark .pg-title span { color: rgb(232 149 157); }
.pg-empty { margin-top: 2rem; opacity: .6; }
.pg-grid { margin-top: 1.75rem; display: grid; gap: .6rem; grid-template-columns: repeat(2, 1fr); }
@media (min-width: 640px) { .pg-grid { gap: 1rem; grid-template-columns: repeat(3, 1fr); } }
@media (min-width: 1024px) { .pg-grid { grid-template-columns: repeat(4, 1fr); } }
.pg-item { box-shadow: 0 1px 2px rgb(11 22 52 / .06); transition: box-shadow .35s ease; }
.pg-item:hover { box-shadow: 0 14px 30px -12px rgb(11 22 52 / .45); }
.pg-item img { transition: transform .9s cubic-bezier(.2,.7,.2,1); }
.pg-item:hover img { transform: scale(1.06); }
.pg-lb-img { animation: pg-zoom .35s cubic-bezier(.2,.7,.2,1) both; }
@keyframes pg-zoom { from { opacity: 0; transform: scale(.96); } to { opacity: 1; transform: none; } }
.pg-fade-enter-active, .pg-fade-leave-active { transition: opacity .25s ease; }
.pg-fade-enter-from, .pg-fade-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .pg-lb-img { animation: none; } .pg-item img { transition: none; } }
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
