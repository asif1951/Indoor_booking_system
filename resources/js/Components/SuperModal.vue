<script setup>
import { lockScroll } from '@/scrollLock'
import { onBeforeUnmount, onMounted, ref } from 'vue'

defineProps({ title: { type: String, required: true } })
const emit = defineEmits(['close'])
const box = ref(null)
onMounted(() => { box.value?.showModal(); lockScroll(true) })
onBeforeUnmount(() => { lockScroll(false) })
</script>

<template>
    <dialog ref="box" class="m-auto max-h-[92vh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-2xl bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-950/60 dark:bg-slate-900 dark:text-slate-200" @cancel.prevent="emit('close')">
        <div class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-3 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ title }}</h2>
            <button type="button" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800" @click="emit('close')">Close</button>
        </div>
        <div class="p-5"><slot /></div>
    </dialog>
</template>
