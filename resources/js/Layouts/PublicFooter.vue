<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

const footer = computed(() => usePage().props.footer || {})

const phones = computed(() => footer.value.phones || [])
const socials = computed(() => (footer.value.social_links || []).filter(s => s && s.url))
const payments = computed(() =>
  (footer.value.payment_methods || []).filter(p => p && p.enabled !== false && p.active !== false)
)

// 24h -> 12h
const fmt = (t) => {
  if (!t) return ''
  const [h, m] = t.split(':').map(Number)
  const ampm = h >= 12 ? 'PM' : 'AM'
  return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${ampm}`
}

const hoursList = computed(() => footer.value.working_hours || [])

const isSame = computed(() => footer.value.hours_mode === 'same')

const sameHours = computed(() => {
  const first = hoursList.value.find(h => !h.closed) || hoursList.value[0]
  if (!first) return null
  if (first.open === '00:00' && (first.close === '23:59' || first.close === '24:00' || first.close === '00:00')) {
    return 'Open 24 Hours, Every Day'
  }
  return `${fmt(first.open)} - ${fmt(first.close)}, Every Day`
})

const hourLabel = (h) => {
  if (h.closed) return 'Closed'
  if (h.open === '00:00' && (h.close === '23:59' || h.close === '24:00' || h.close === '00:00')) return '24 Hours'
  return `${fmt(h.open)} - ${fmt(h.close)}`
}

const mapIsIframe = computed(() => (footer.value.map_embed || '').includes('<iframe'))

const year = new Date().getFullYear()
</script>

<template>
  <footer class="bg-slate-950 text-slate-300">
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
      <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">

        <!-- Brand -->
        <div>
          <Link href="/" class="flex items-center gap-3">
            <img v-if="footer.logo" :src="footer.logo" :alt="footer.site_name" class="h-10 w-auto" />
            <span class="text-xl font-bold text-white">{{ footer.site_name }}</span>
          </Link>
          <p v-if="footer.address" class="mt-4 text-sm leading-relaxed text-slate-400">
            {{ footer.address }}
          </p>

          <div v-if="socials.length" class="mt-5 flex flex-wrap gap-2">
            <a
              v-for="(s, i) in socials"
              :key="i"
              :href="s.url"
              target="_blank"
              rel="noopener"
              class="rounded-full border border-slate-700 px-3 py-1 text-xs font-medium capitalize text-slate-300 transition hover:border-emerald-500 hover:text-emerald-400"
            >
              {{ s.platform || s.name || s.label }}
            </a>
          </div>
        </div>

        <!-- Contact -->
        <div>
          <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Contact</h3>
          <ul class="mt-4 space-y-3 text-sm">
            <li v-for="(p, i) in phones" :key="i">
              <span v-if="p.label" class="block text-xs text-slate-500">{{ p.label }}</span>
              <a :href="`tel:${p.number}`" class="hover:text-emerald-400">{{ p.number }}</a>
            </li>
            <li v-if="footer.email">
              <span class="block text-xs text-slate-500">Email</span>
              <a :href="`mailto:${footer.email}`" class="hover:text-emerald-400">{{ footer.email }}</a>
            </li>
          </ul>
        </div>

        <!-- Working hours -->
        <div>
          <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Working Hours</h3>
          <div class="mt-4 text-sm">
            <p v-if="isSame && sameHours">{{ sameHours }}</p>
            <ul v-else class="space-y-2">
              <li v-for="h in hoursList" :key="h.day" class="flex justify-between gap-4">
                <span class="text-slate-400">{{ h.label }}</span>
                <span :class="h.closed ? 'text-red-400' : ''">{{ hourLabel(h) }}</span>
              </li>
            </ul>
          </div>

          <div v-if="payments.length" class="mt-6">
            <h3 class="text-sm font-semibold uppercase tracking-wider text-white">We Accept</h3>
            <div class="mt-3 flex flex-wrap gap-2">
              <span
                v-for="(p, i) in payments"
                :key="p.id || i"
                class="rounded-md bg-slate-800 px-3 py-1 text-xs font-medium text-slate-200"
              >
                {{ p.name || p.provider }}
              </span>
            </div>
          </div>
        </div>

        <!-- Map -->
        <div v-if="footer.map_embed">
          <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Find Us</h3>
          <div class="mt-4 overflow-hidden rounded-xl border border-slate-800">
            <div v-if="mapIsIframe" class="aspect-video w-full [&>iframe]:h-full [&>iframe]:w-full" v-html="footer.map_embed" />
            <iframe v-else :src="footer.map_embed" class="aspect-video w-full" loading="lazy" />
          </div>
        </div>
      </div>

      <div class="mt-10 border-t border-slate-800 pt-6 text-center text-xs text-slate-500">
        &copy; {{ year }} {{ footer.site_name }}. All rights reserved.
      </div>
    </div>
  </footer>
</template>