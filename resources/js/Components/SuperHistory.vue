<script setup>
// Client er payment / block history: page page kore backend theke ashe
import { onMounted, ref } from 'vue'
import { secondary } from '@/superUi'

const props = defineProps({ url: { type: String, required: true }, title: { type: String, required: true }, empty: { type: String, default: '' } })
const list = ref(null)
const busy = ref(false)
const failed = ref(false)
const load = async (page = 1) => {
    busy.value = true
    failed.value = false
    try { list.value = (await window.axios.get(props.url, { params: { page } })).data } catch (e) { failed.value = true }
    busy.value = false
}
onMounted(() => load())
</script>

<template>
    <section class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
        <h3 class="font-bold text-slate-900 dark:text-white">{{ title }}</h3>
        <p v-if="failed" class="mt-2 text-sm text-rose-600 dark:text-rose-400">Could not load the history. <button type="button" class="font-semibold underline" @click="load(list?.current_page || 1)">Try again</button></p>
        <p v-else-if="!list" class="mt-2 text-sm text-slate-500 dark:text-slate-400">Loading…</p>
        <p v-else-if="!list.data.length" class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ empty }}</p>
        <ul v-if="list?.data.length" class="mt-1 divide-y divide-slate-100 text-sm dark:divide-slate-800" :class="busy && 'opacity-60'">
            <li v-for="row in list.data" :key="row.id" class="py-2.5"><slot :row="row" /></li>
        </ul>
        <div v-if="list?.last_page > 1" class="mt-3 flex items-center justify-between text-sm">
            <button type="button" :disabled="busy || list.current_page === 1" :class="secondary" @click="load(list.current_page - 1)">Previous</button>
            <span class="tabular-nums text-slate-500 dark:text-slate-400">Page {{ list.current_page }} of {{ list.last_page }}</span>
            <button type="button" :disabled="busy || list.current_page === list.last_page" :class="secondary" @click="load(list.current_page + 1)">Next</button>
        </div>
    </section>
</template>
