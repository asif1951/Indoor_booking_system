<script setup>
import { ref, watch, onMounted } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import ToastHost from '@/Components/ToastHost.vue'
import { notify } from '@/toast'

defineProps({ title: { type: String, required: true }, hint: { type: String, default: '' } })

const page = usePage()
const links = [
    { label: 'Overview', name: 'super.dashboard' },
    { label: 'Clients', name: 'super.clients.index' },
    { label: 'Payments', name: 'super.payments.index' },
    { label: 'Plans', name: 'super.plans.index' },
    { label: 'SMS', name: 'super.sms.index' },
    { label: 'Account', name: 'super.account' },
]
const path = (name) => new URL(route(name), window.location.origin).pathname
const active = (name) => {
    const now = page.url.split('?')[0]
    return name === 'super.dashboard' ? now === path(name) : now.startsWith(path(name))
}

const isDark = ref(false)
const applyTheme = (dark) => {
    isDark.value = dark
    document.documentElement.classList.toggle('dark', dark)
    try { localStorage.setItem('theme', dark ? 'dark' : 'light') } catch (e) { /* ignore */ }
}
onMounted(() => {
    let saved = 'light'
    try { saved = localStorage.getItem('theme') } catch (e) { /* ignore */ }
    applyTheme(saved === 'dark')
})
watch(() => page.props.flash, (f) => {
    if (f?.success) notify.success(f.success)
    if (f?.error) notify.error(f.error)
}, { immediate: true })
</script>

<template>
    <Head :title="title + ' — Super Admin'" />
    <ToastHost />
    <div class="min-h-screen bg-slate-100 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 px-4 sm:px-6">
                <Link :href="route('super.dashboard')" class="flex h-14 items-center font-bold text-slate-900 dark:text-white">Super Admin</Link>
                <nav class="order-last -mx-1 flex w-full gap-0.5 overflow-x-auto pb-2 [scrollbar-width:none] md:order-none md:w-auto md:pb-0" aria-label="Super admin">
                    <Link v-for="l in links" :key="l.name" :href="route(l.name)" prefetch="hover" :cache-for="5000"
                        class="whitespace-nowrap rounded-lg px-2.5 py-2 md:px-3 text-sm font-semibold transition-colors"
                        :class="active(l.name) ? 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800'"
                        :aria-current="active(l.name) ? 'page' : undefined">{{ l.label }}<span v-if="l.label === 'Payments' && page.props.waitingPayments" class="ml-1.5 rounded-full bg-amber-400 px-1.5 py-0.5 text-xs font-bold tabular-nums text-slate-900" :aria-label="page.props.waitingPayments + ' waiting'">{{ page.props.waitingPayments }}</span></Link>
                </nav>
                <div class="ml-auto flex items-center gap-1">
                    <button type="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800" @click="applyTheme(!isDark)">{{ isDark ? 'Light' : 'Dark' }}</button>
                    <Link :href="route('super.logout')" method="post" as="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10">Log out</Link>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ title }}</h1>
                    <p v-if="hint" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ hint }}</p>
                </div>
                <slot name="action" />
            </div>
            <slot />
        </main>
    </div>
</template>
