<script setup>
import { Link } from '@inertiajs/vue3'
defineProps({ active: { type: String, required: true } })
const tabs = [['requests', 'Client payments', 'super.payments.index'], ['methods', 'How clients pay', 'super.payments.methods']]
</script>

<template>
    <nav class="mb-4 flex gap-5 border-b border-slate-200 text-sm font-semibold dark:border-slate-800" aria-label="Payments">
        <Link v-for="[key, label, name] in tabs" :key="key" :href="route(name)" class="-mb-px border-b-2 px-1 py-2.5" :aria-current="active === key ? 'page' : undefined"
            :class="active === key ? 'border-brand-600 text-brand-700 dark:border-brand-400 dark:text-brand-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'">{{ label }}</Link>
    </nav>
</template>
