<script setup>
defineProps({ label: { type: String, required: true }, error: { type: String, default: '' }, hint: { type: String, default: '' } })
</script>

<template>
    <label class="block text-sm">
        <span class="mb-1 block font-semibold text-slate-700 dark:text-slate-300">{{ label }}</span>
        <slot />
        <span v-if="error" class="mt-1 block text-rose-600 dark:text-rose-400">{{ error }}</span>
        <span v-else-if="hint" class="mt-1 block text-slate-500 dark:text-slate-400">{{ hint }}</span>
    </label>
</template>
