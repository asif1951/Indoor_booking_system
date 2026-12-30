<script setup>
import { Link, router } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SmsStats from '@/Components/SmsStats.vue'
import { card, secondary } from '@/superUi'

defineProps({ period: String, overview: Object, history: Array, clients: Object })
const labels = { day: 'today', week: 'this week', month: 'this month', year: 'this year' }
const num = (n) => Number(n || 0).toLocaleString('en-US')
const go = (period) => router.get(route('super.sms.index'), { period }, { preserveScroll: true, preserveState: true, replace: true })
</script>

<template>
    <SuperLayout title="SMS" hint="How many SMS all your clients have sent.">
        <SmsStats :overview="overview" :history="history" :period="period" @period="go" />
        <section :class="[card, 'mt-4 p-4 sm:p-5']">
            <h2 class="font-bold text-slate-900 dark:text-white">By client, {{ labels[period] }}</h2>
            <p v-if="!clients.data.length" class="mt-3 text-sm text-slate-500 dark:text-slate-400">No client has sent an SMS {{ labels[period] }}.</p>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                <li v-for="c in clients.data" :key="c.id" class="flex justify-between gap-3 py-2.5 text-sm">
                    <Link :href="route('super.clients.index', { search: c.name })" class="min-w-0 truncate font-semibold hover:text-blue-600">{{ c.name }}</Link>
                    <span class="shrink-0 tabular-nums"><b>{{ num(c.sent) }}</b> sent<template v-if="c.failed">, {{ num(c.failed) }} failed</template></span>
                </li>
            </ul>
            <nav v-if="clients.last_page > 1" class="mt-4 flex items-center justify-between text-sm" aria-label="Pages">
                <Link v-if="clients.prev_page_url" :href="clients.prev_page_url" preserve-scroll :class="secondary">Previous</Link><span v-else></span>
                <span class="tabular-nums">Page {{ clients.current_page }} of {{ clients.last_page }}</span>
                <Link v-if="clients.next_page_url" :href="clients.next_page_url" preserve-scroll :class="secondary">Next</Link><span v-else></span>
            </nav>
        </section>
    </SuperLayout>
</template>
