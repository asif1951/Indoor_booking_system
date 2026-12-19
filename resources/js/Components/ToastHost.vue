<script setup>
import { watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { toasts, dismiss, notify } from '@/toast'

const page = usePage()

// Server flash (success / error) -> toast
watch(
    () => page.props.flash,
    (f) => {
        if (f?.success) notify.success(f.success)
        if (f?.error) notify.error(f.error)
    },
    { immediate: true }
)

// Validation errors -> toast (first message)
watch(
    () => page.props.errors,
    (e) => {
        const first = e && Object.values(e)[0]
        if (first) notify.error(Array.isArray(first) ? first[0] : first)
    }
)
</script>

<template>
    <div class="pointer-events-none fixed right-3 top-3 z-[200] flex w-[calc(100vw-1.5rem)] max-w-sm flex-col gap-2 sm:right-5 sm:top-5" aria-live="polite">
        <TransitionGroup name="toast">
            <div
                v-for="t in toasts"
                :key="t.id"
                role="status"
                class="pointer-events-auto flex items-start gap-3 rounded-xl border bg-white p-3.5 pr-3 shadow-xl dark:bg-slate-800"
                :class="t.type === 'success' ? 'border-emerald-200 dark:border-emerald-500/30' : 'border-rose-200 dark:border-rose-500/30'"
            >
                <span
                    class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-white"
                    :class="t.type === 'success' ? 'bg-emerald-600' : 'bg-rose-600'"
                >
                    <svg v-if="t.type === 'success'" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                    <svg v-else class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" /></svg>
                </span>
                <p class="min-w-0 flex-1 break-words text-sm font-medium text-slate-800 dark:text-slate-100">{{ t.message }}</p>
                <button type="button" class="shrink-0 rounded p-1 text-slate-400 hover:text-slate-700 dark:hover:text-white" aria-label="Dismiss" @click="dismiss(t.id)">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" /></svg>
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: transform .25s ease, opacity .25s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateX(24px); }
.toast-move { transition: transform .25s ease; }
</style>
