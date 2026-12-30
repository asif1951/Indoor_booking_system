<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import { card, primary, taka } from '@/superUi'

const props = defineProps({ stats: Object, plans: Array, expiring: Array, recent: Array })
const num = (n) => Number(n || 0).toLocaleString('en-US')
const tiles = computed(() => [
    { label: 'All clients', value: num(props.stats.total), note: `${num(props.stats.fresh)} new this month` },
    { label: 'Running', value: num(props.stats.live), note: `${num(props.stats.suspended)} turned off`, status: 'live' },
    { label: 'Expired', value: num(props.stats.expired), note: 'Need renewal', status: 'expired' },
    { label: 'Received this month', value: taka(props.stats.revenue), note: 'From renewals' },
])
</script>

<template>
    <SuperLayout title="Overview" hint="Your clients and subscriptions at a glance.">
        <template #action><Link :href="route('super.clients.index', { new: 1 })" :class="primary">Add client</Link></template>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <component :is="t.status ? Link : 'div'" v-for="t in tiles" :key="t.label" :href="t.status ? route('super.clients.index', { status: t.status }) : undefined" :class="[card, 'block p-4 sm:p-5']">
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ t.label }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ t.value }}</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ t.note }}</p>
            </component>
        </div>

        <section :class="[card, 'mt-4 p-4 sm:p-5']">
            <h2 class="font-bold text-slate-900 dark:text-white">Clients by plan</h2>
            <div class="mt-3 space-y-3">
                <div v-for="p in plans" :key="p.id">
                    <div class="flex justify-between text-sm"><span>{{ p.name }}</span><span class="tabular-nums font-semibold">{{ num(p.total) }}</span></div>
                    <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-blue-600" :style="{ width: (stats.total ? (p.total / stats.total) * 100 : 0) + '%' }"></div></div>
                </div>
            </div>
        </section>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <section v-for="list in [{ title: 'Expiring in 10 days', rows: expiring, empty: 'No plan ends in the next 10 days.' }, { title: 'Newest clients', rows: recent, empty: 'No clients yet.' }]" :key="list.title" :class="[card, 'p-4 sm:p-5']">
                <h2 class="font-bold text-slate-900 dark:text-white">{{ list.title }}</h2>
                <p v-if="!list.rows.length" class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ list.empty }}</p>
                <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="c in list.rows" :key="c.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                        <Link :href="route('super.clients.index', { search: c.name })" class="min-w-0 truncate font-semibold hover:text-blue-600">{{ c.name }}</Link>
                        <span class="shrink-0 text-slate-500 dark:text-slate-400">{{ c.plan }}, {{ c.expires_at || 'no expiry' }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </SuperLayout>
</template>
