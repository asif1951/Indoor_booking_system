<script setup>
import { notify } from '@/toast'
import { computed, ref, watch, onBeforeUnmount } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SearchSelect from '@/Components/SearchSelect.vue'

const props = defineProps({
    closedDates: { type: Object, required: true },
    grounds: { type: Array, default: () => [] },
    stats: {
        type: Object,
        default: () => ({ total: 0, upcoming: 0, today: 0, past: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({ search: '', status: 'all', per_page: 10 }),
    },
})

const page = usePage()

/* ---------- Inline Toasts ---------- */
const TOAST_DURATION = 4000
const toasts = ref([])
let toastId = 0

const pushToast = (type, message) => (type === 'error' ? notify.error(message) : notify.success(message))

const removeToast = (id) => {
    toasts.value = toasts.value.filter((t) => t.id !== id)
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) pushToast('success', flash.success)
        if (flash?.error) pushToast('error', flash.error)
    },
    { immediate: true }
)

/* ---------- Filters (backend-driven) ---------- */
const search   = ref(props.filters.search || '')
const status   = ref(props.filters.status || 'all')
const perPage  = ref(props.filters.per_page || 10)

const statusTabs = [
    { key: 'all',      label: 'All' },
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'today',    label: 'Today' },
    { key: 'past',     label: 'Past' },
]

let searchTimer = null
watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => applyFilters(), 350)
})
watch([status, perPage], () => applyFilters())

function applyFilters() {
    router.get(
        route('admin.closed-dates.index'),
        {
            search:   search.value.trim() || undefined,
            status:   status.value !== 'all' ? status.value : undefined,
            per_page: Number(perPage.value) !== 10 ? perPage.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['closedDates', 'filters', 'stats'],
        }
    )
}

function clearFilters() {
    search.value = ''
    status.value = 'all'
    perPage.value = 10
    applyFilters()
}

const hasActiveFilters = computed(
    () => !!search.value || status.value !== 'all'
)

onBeforeUnmount(() => clearTimeout(searchTimer))

/* ---------- Form ---------- */
const form = useForm({
    closed_date: '',
    to_date: '',
    type: 'full',
    start_time: '',
    end_time: '',
    ground_id: '',
    reason: '',
})

// browser er nijer tarikh (UTC na, nahole raate ager din ashe)
const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)

/* ---------- Add Modal ---------- */
const showAddModal = ref(false)
const quickReasons = ['Public Holiday', 'Maintenance', 'Private Event', 'Staff Training']

function openAddModal() {
    form.reset()
    form.clearErrors()
    showAddModal.value = true
}

function closeAddModal() {
    if (form.processing) return
    showAddModal.value = false
    form.reset()
    form.clearErrors()
}

function submit() {
    form.post(route('admin.closed-dates.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            showAddModal.value = false
        },
    })
}

/* ---------- Delete ---------- */
const deleteTarget = ref(null)
const deletingId = ref(null)
const deleteForm = useForm({})

function remove(cd) {
    deleteTarget.value = cd
}

function confirmDelete(scope) {
    if (!deleteTarget.value) return
    const id = deleteTarget.value.id
    deletingId.value = id

    deleteForm.delete(route('admin.closed-dates.destroy', scope === 'batch' ? { closedDate: id, scope } : id), {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null
        },
        onError: () => {
            deleteTarget.value = null
            pushToast('error', 'Could not delete. Try again.')
        },
        onFinish: () => {
            deletingId.value = null
        },
    })
}

/* ---------- Format ---------- */
function formatDate(d) {
    if (!d) return '—'
    try {
        return new Date(d + 'T00:00:00').toLocaleDateString('en-GB', {
            weekday: 'long',
            day: '2-digit',
            month: 'long',
            year: 'numeric',
        })
    } catch {
        return d
    }
}

function dayNumber(d) {
    if (!d) return '--'
    try {
        return String(new Date(d + 'T00:00:00').getDate()).padStart(2, '0')
    } catch {
        return '--'
    }
}

function monthShort(d) {
    if (!d) return ''
    try {
        return new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { month: 'short' })
    } catch {
        return ''
    }
}

function yearOf(d) {
    if (!d) return ''
    return d.slice(0, 4)
}

function relativeLabel(d) {
    if (!d) return ''
    const diff = Math.round(
        (new Date(d + 'T00:00:00') - new Date(todayIso + 'T00:00:00')) / 86400000
    )
    if (diff === 0) return 'Today'
    if (diff === 1) return 'Tomorrow'
    if (diff === -1) return 'Yesterday'
    if (diff > 1) return `In ${diff} days`
    return `${Math.abs(diff)} days ago`
}

function isPast(d) {
    if (!d) return false
    return d < todayIso
}

function isToday(d) {
    return d === todayIso
}

function pct(n) {
    const total = Number(props.stats.total) || 0
    if (!total) return 0
    return Math.min(100, Math.round((Number(n) / total) * 100))
}

function pageLinkVisibility(link, i) {
    const isEdge = i === 0 || i === props.closedDates.links.length - 1
    return isEdge || link.active ? '' : 'hidden sm:inline-block'
}
</script>

<template>
    <Head title="Closed Dates" />

    <AuthenticatedLayout>
        <div>
            <div class="w-full space-y-5 sm:space-y-6">

                <!-- ============ Inline Toasts ============ -->
                <TransitionGroup
                    tag="div"
                    class="relative z-30 space-y-3"
                    :class="toasts.length ? 'mb-2' : ''"
                    enter-active-class="transition duration-300 ease-out"
                    enter-from-class="-translate-y-2 opacity-0"
                    enter-to-class="translate-y-0 opacity-100"
                    leave-active-class="transition duration-200 ease-in"
                    leave-from-class="translate-y-0 opacity-100"
                    leave-to-class="-translate-y-2 opacity-0"
                >
                    <div
                        v-for="toast in toasts"
                        :key="toast.id"
                        class="relative overflow-hidden rounded-xl border px-4 py-3 shadow-md"
                        :class="toast.type === 'success'
                            ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10'
                            : 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10'"
                        role="alert"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-white"
                                :class="toast.type === 'success' ? 'bg-emerald-600' : 'bg-red-600'"
                            >
                                <svg v-if="toast.type === 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01" />
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-sm font-semibold"
                                    :class="toast.type === 'success'
                                        ? 'text-emerald-800 dark:text-emerald-200'
                                        : 'text-red-800 dark:text-red-200'"
                                >
                                    {{ toast.type === 'success' ? 'Done' : 'Something went wrong' }}
                                </p>
                                <p
                                    class="break-words text-sm"
                                    :class="toast.type === 'success'
                                        ? 'text-emerald-700 dark:text-emerald-300'
                                        : 'text-red-700 dark:text-red-300'"
                                >
                                    {{ toast.message }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="removeToast(toast.id)"
                                class="rounded-lg p-1.5 text-stone-500 transition hover:bg-black/5 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:text-slate-300 dark:hover:bg-white/10"
                                aria-label="Close"
                            >
                                ✕
                            </button>
                        </div>
                        <div
                            class="toast-progress absolute bottom-0 left-0 h-1"
                            :class="toast.type === 'success' ? 'bg-emerald-500/70' : 'bg-red-500/70'"
                            :style="{ animationDuration: TOAST_DURATION + 'ms' }"
                        ></div>
                    </div>
                </TransitionGroup>

                <!-- ============ Page Header ============ -->
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-stone-900 sm:text-3xl dark:text-white">Closed dates</h1>
                        <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                            Pick the days when customers can't book, like holidays or maintenance.
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="openAddModal"
                        class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        Add closed date
                    </button>
                </div>

                <!-- ============ Stats ============ -->
                <div class="grid grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-3">
                    <!-- Hero: upcoming -->
                    <div class="relative overflow-hidden rounded-3xl bg-emerald-900 p-5 text-white shadow-lg sm:p-6">
                        <div class="pointer-events-none absolute -right-14 top-1/2 h-56 w-56 -translate-y-1/2 rounded-full border-2 border-white/10"></div>
                        <div class="pointer-events-none absolute -right-1 top-1/2 h-20 w-20 -translate-y-1/2 rounded-full border-2 border-white/10"></div>
                        <div class="relative">
                            <p class="text-sm font-medium text-white/80">Upcoming closures</p>
                            <p class="mt-2 text-4xl font-extrabold tabular-nums tracking-tight sm:text-5xl">{{ stats.upcoming }}</p>
                            <p class="mt-1 text-sm text-white/70">
                                {{ stats.today > 0 ? stats.today + ' closed today' : 'Nothing closed today' }}
                            </p>
                            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-white/15">
                                <div class="h-full rounded-full bg-emerald-300 transition-all duration-700 motion-reduce:transition-none" :style="{ width: pct(stats.upcoming) + '%' }"></div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                        <p class="text-sm font-medium text-stone-600 dark:text-slate-300">All closed dates</p>
                        <p class="mt-2 text-4xl font-extrabold tabular-nums tracking-tight text-stone-900 sm:text-5xl dark:text-white">{{ stats.total }}</p>
                        <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Past and future together</p>
                    </div>

                    <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                        <p class="text-sm font-medium text-stone-600 dark:text-slate-300">Past closures</p>
                        <p class="mt-2 text-4xl font-extrabold tabular-nums tracking-tight text-stone-500 sm:text-5xl dark:text-slate-400">{{ stats.past }}</p>
                        <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Already expired</p>
                        <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-stone-100 dark:bg-slate-800">
                            <div class="h-full rounded-full bg-stone-400 transition-all duration-700 motion-reduce:transition-none dark:bg-slate-500" :style="{ width: pct(stats.past) + '%' }"></div>
                        </div>
                    </div>
                </div>

                <!-- ============ Toolbar ============ -->
                <div class="rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4 dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="no-scrollbar flex w-full gap-1 overflow-x-auto rounded-xl bg-stone-100 p-1 lg:w-auto dark:bg-slate-800">
                            <button
                                v-for="t in statusTabs"
                                :key="t.key"
                                type="button"
                                @click="status = t.key"
                                class="flex-1 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:px-5 lg:flex-none"
                                :class="status === t.key
                                    ? 'bg-white text-emerald-800 shadow dark:bg-slate-700 dark:text-white'
                                    : 'text-stone-500 hover:text-stone-800 dark:text-slate-400 dark:hover:text-slate-200'"
                            >
                                {{ t.label }}
                                <span class="ml-1 text-xs tabular-nums opacity-70">{{ t.key === 'all' ? stats.total : stats[t.key] }}</span>
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative w-full sm:w-64 sm:flex-1 lg:w-72 lg:flex-none">
                                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.45 4.39l3.58 3.58a.75.75 0 1 1-1.06 1.06l-3.58-3.58A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
                                </svg>
                                <input
                                    v-model="search"
                                    type="search"
                                    placeholder="Search by reason or date"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 py-2.5 pl-10 pr-3 text-base text-stone-800 placeholder-stone-400 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:placeholder-slate-500 dark:[color-scheme:dark]"
                                />
                            </div>

                            <select
                                v-model="perPage"
                                class="flex-1 rounded-xl border-stone-200 bg-stone-50 py-2.5 pl-3.5 pr-9 text-base font-medium text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:flex-none sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:[color-scheme:dark]"
                                aria-label="Rows per page"
                            >
                                <option :value="10">10 / page</option>
                                <option :value="25">25 / page</option>
                                <option :value="50">50 / page</option>
                                <option :value="100">100 / page</option>
                            </select>

                            <button
                                v-if="hasActiveFilters"
                                type="button"
                                @click="clearFilters"
                                class="rounded-lg px-3 py-2 text-sm font-medium text-emerald-700 transition hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:text-emerald-400 dark:hover:bg-emerald-500/10"
                            >
                                Clear filters
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ============ List ============ -->
                <div class="overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex items-center justify-between gap-3 border-b border-stone-200 px-4 py-4 sm:px-6 dark:border-slate-700">
                        <div class="flex min-w-0 items-center gap-3">
                            <h2 class="truncate text-base font-semibold text-stone-900 sm:text-lg dark:text-white">Closed dates list</h2>
                            <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-stone-600 dark:bg-slate-800 dark:text-slate-300">
                                {{ closedDates.total }}
                            </span>
                        </div>
                        <p class="hidden shrink-0 text-xs text-stone-500 sm:block dark:text-slate-400">
                            Showing {{ closedDates.from ?? 0 }}–{{ closedDates.to ?? 0 }} of {{ closedDates.total }}
                        </p>
                    </div>

                    <div v-if="closedDates.data.length" class="divide-y divide-stone-100 dark:divide-slate-800">
                        <div
                            v-for="cd in closedDates.data"
                            :key="cd.id"
                            class="relative flex items-center justify-between gap-3 px-3.5 py-3.5 transition hover:bg-stone-50 sm:gap-4 sm:px-6 sm:py-4 dark:hover:bg-slate-800/50"
                        >
                            <span
                                class="absolute inset-y-3 left-0 w-1 rounded-r-full"
                                :class="isToday(cd.closed_date)
                                    ? 'bg-rose-500'
                                    : isPast(cd.closed_date)
                                        ? 'bg-stone-300 dark:bg-slate-600'
                                        : 'bg-emerald-600'"
                            ></span>

                            <div class="flex min-w-0 flex-1 items-center gap-3 sm:gap-5">
                                <div
                                    class="flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-2xl sm:h-16 sm:w-16"
                                    :class="isToday(cd.closed_date)
                                        ? 'bg-rose-600 text-white'
                                        : isPast(cd.closed_date)
                                            ? 'bg-stone-100 text-stone-400 dark:bg-slate-800 dark:text-slate-500'
                                            : 'bg-emerald-700 text-white'"
                                >
                                    <span class="text-[11px] font-medium leading-none opacity-80">{{ monthShort(cd.closed_date) }}</span>
                                    <span class="mt-0.5 text-xl font-extrabold leading-none tabular-nums sm:text-2xl">{{ dayNumber(cd.closed_date) }}</span>
                                    <span class="mt-0.5 text-[10px] leading-none opacity-70">{{ yearOf(cd.closed_date) }}</span>
                                </div>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <p class="break-words text-sm font-semibold text-stone-900 sm:text-base dark:text-white">
                                            {{ formatDate(cd.closed_date) }}
                                        </p>
                                        <span
                                            v-if="isToday(cd.closed_date)"
                                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-500/10 dark:text-rose-300"
                                        >
                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-rose-500 motion-reduce:animate-none"></span>
                                            Today
                                        </span>
                                        <span
                                            v-else-if="isPast(cd.closed_date)"
                                            class="inline-flex items-center rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-medium text-stone-500 dark:bg-slate-800 dark:text-slate-400"
                                        >
                                            Expired
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300"
                                        >
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            Upcoming
                                        </span>
                                    </div>
                                    <p class="mt-1">
                                        <span
                                            class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                            :class="cd.ground ? 'bg-sky-50 text-sky-700 dark:bg-sky-500/10 dark:text-sky-300' : 'bg-stone-100 text-stone-600 dark:bg-slate-800 dark:text-slate-300'"
                                        >{{ cd.ground ? cd.ground.name : 'All grounds' }}</span>
                                        <span class="ml-1.5 inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                            :class="cd.hours ? 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300'">{{ cd.hours || 'Full day' }}</span>
                                        <span v-if="cd.batch_size > 1" class="ml-1.5 inline-flex items-center rounded-md bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700 dark:bg-violet-500/10 dark:text-violet-300">{{ cd.batch_size }}-day range</span>
                                    </p>
                                    <p class="mt-1 text-xs sm:text-sm" :class="cd.reason ? 'text-stone-600 dark:text-slate-400' : 'italic text-stone-400 dark:text-slate-500'">
                                        <span class="truncate">{{ cd.reason || 'No reason added' }}</span>
                                        <span class="text-stone-300 dark:text-slate-600"> · </span>
                                        <span class="font-medium text-stone-500 dark:text-slate-400">{{ relativeLabel(cd.closed_date) }}</span>
                                    </p>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="remove(cd)"
                                :disabled="deletingId === cd.id"
                                class="flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-red-200 px-3 text-sm font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:cursor-not-allowed disabled:opacity-50 sm:h-auto sm:py-2 dark:border-red-500/30 dark:text-red-400 dark:hover:bg-red-500/10"
                                aria-label="Delete closed date"
                            >
                                <svg
                                    v-if="deletingId !== cd.id"
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2.2"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                                <svg v-else class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                </svg>
                                <span class="hidden sm:inline">{{ deletingId === cd.id ? 'Deleting…' : 'Delete' }}</span>
                            </button>
                        </div>
                    </div>

                    <div v-else class="px-5 py-14 text-center sm:px-6 sm:py-16">
                        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-stone-100 dark:bg-slate-800">
                            <svg class="h-8 w-8 text-stone-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <p class="mt-5 text-lg font-semibold text-stone-800 dark:text-white">
                            {{ hasActiveFilters ? 'No matching closed dates' : 'No closed dates yet' }}
                        </p>
                        <p class="mx-auto mt-1.5 max-w-xs text-sm text-stone-500 dark:text-slate-400">
                            {{ hasActiveFilters ? 'Try a different search or switch to the All tab.' : 'Click "Add closed date" to block bookings for a holiday or event.' }}
                        </p>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="clearFilters"
                            class="mt-4 rounded-lg bg-stone-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:bg-emerald-600 dark:hover:bg-emerald-500"
                        >
                            Clear filters
                        </button>
                    </div>

                    <div
                        v-if="closedDates.total > 0"
                        class="flex flex-col items-center justify-between gap-3 border-t border-stone-200 bg-stone-50 px-4 py-4 sm:flex-row sm:px-5 dark:border-slate-700 dark:bg-slate-900/40"
                    >
                        <p class="text-center text-xs text-stone-500 sm:text-left sm:text-sm dark:text-slate-400">
                            Showing
                            <span class="font-semibold text-stone-800 dark:text-slate-200">{{ closedDates.from ?? 0 }}</span>
                            to
                            <span class="font-semibold text-stone-800 dark:text-slate-200">{{ closedDates.to ?? 0 }}</span>
                            of
                            <span class="font-semibold text-stone-800 dark:text-slate-200">{{ closedDates.total }}</span>
                            results
                        </p>

                        <nav v-if="closedDates.last_page > 1" class="flex flex-wrap items-center justify-center gap-1.5">
                            <template v-for="(link, i) in closedDates.links" :key="i">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    preserve-state
                                    class="min-w-[2.5rem] rounded-lg px-3 py-2 text-center text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                                    :class="[
                                        pageLinkVisibility(link, i),
                                        link.active
                                            ? 'bg-emerald-700 text-white shadow'
                                            : 'text-stone-600 hover:bg-white hover:ring-1 hover:ring-stone-200 dark:text-slate-300 dark:hover:bg-slate-800',
                                    ]"
                                    v-html="link.label"
                                />
                                <span
                                    v-else
                                    class="min-w-[2.5rem] cursor-not-allowed rounded-lg px-3 py-2 text-center text-sm text-stone-300 dark:text-slate-600"
                                    :class="pageLinkVisibility(link, i)"
                                    v-html="link.label"
                                ></span>
                            </template>
                        </nav>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ Add Closed Date Modal ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="showAddModal" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="closeAddModal"></div>

                <div class="modal-pop relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="sticky top-0 z-10 h-1.5 w-full bg-emerald-700"></div>

                    <div class="p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:p-8">
                        <div class="mb-5 flex items-start justify-between gap-4 sm:mb-6">
                            <div>
                                <h2 class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">Add closed date</h2>
                                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Close a full day or some hours, for one day or many.</p>
                            </div>
                            <button
                                type="button"
                                @click="closeAddModal"
                                class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                                aria-label="Close"
                            >
                                ✕
                            </button>
                        </div>

                        <form @submit.prevent="submit" class="space-y-5">
                            <div class="grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1 dark:bg-slate-800">
                                <button v-for="t in [['full', 'Full day'], ['hours', 'Specific hours']]" :key="t[0]" type="button" @click="form.type = t[0]" :aria-pressed="form.type === t[0]"
                                    class="rounded-lg px-3 py-2 text-sm font-semibold transition"
                                    :class="form.type === t[0] ? 'bg-white text-stone-900 shadow-sm dark:bg-slate-600 dark:text-white' : 'text-stone-500 dark:text-slate-400'">{{ t[1] }}</button>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <label class="min-w-0">
                                    <span class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">From date <span class="text-red-500">*</span></span>
                                    <input v-model="form.closed_date" type="date" :min="todayIso" required class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]" />
                                </label>
                                <label class="min-w-0">
                                    <span class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">To date <span class="font-normal text-stone-400">(optional)</span></span>
                                    <input v-model="form.to_date" type="date" :min="form.closed_date || todayIso" class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]" />
                                </label>
                            </div>
                            <p v-if="form.closed_date" class="!mt-2 text-sm font-medium text-emerald-700 dark:text-emerald-400">
                                {{ formatDate(form.closed_date) }}<template v-if="form.to_date && form.to_date !== form.closed_date"> → {{ formatDate(form.to_date) }}</template>
                            </p>
                            <p v-if="form.errors.closed_date || form.errors.to_date" class="!mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ form.errors.closed_date || form.errors.to_date }}</p>

                            <div v-if="form.type === 'hours'">
                                <div class="grid grid-cols-2 gap-3">
                                    <label class="min-w-0">
                                        <span class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Closed from <span class="text-red-500">*</span></span>
                                        <input v-model="form.start_time" type="time" required class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]" />
                                    </label>
                                    <label class="min-w-0">
                                        <span class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Until <span class="text-red-500">*</span></span>
                                        <input v-model="form.end_time" type="time" required class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]" />
                                    </label>
                                </div>
                                <p class="mt-2 text-xs text-stone-500 dark:text-slate-400">Any slot touching this time is closed. With a date range, it applies to every day. 12:00 AM as the end means midnight.</p>
                                <p v-if="form.errors.start_time || form.errors.end_time" class="mt-1 text-xs font-medium text-red-600 dark:text-red-400">{{ form.errors.start_time || form.errors.end_time }}</p>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Ground</label>
                                <SearchSelect
                                    v-model="form.ground_id"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-medium text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                    :options="[{ value: '', label: 'All grounds' }, ...grounds.map((g) => ({ value: g.id, label: g.name + ' only' }))]"
                                />
                                <p v-if="form.errors.ground_id" class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ form.errors.ground_id }}</p>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">
                                    Reason <span class="font-normal text-stone-400">(optional)</span>
                                </label>
                                <input
                                    v-model="form.reason"
                                    type="text"
                                    placeholder="e.g. Holiday, Maintenance"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:placeholder:text-slate-500"
                                />
                                <div class="mt-2.5 flex flex-wrap gap-2">
                                    <button
                                        v-for="r in quickReasons"
                                        :key="r"
                                        type="button"
                                        @click="form.reason = r"
                                        class="rounded-full px-3 py-1.5 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                                        :class="form.reason === r
                                            ? 'bg-emerald-700 text-white shadow'
                                            : 'bg-stone-100 text-stone-600 hover:bg-emerald-50 hover:text-emerald-800 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'"
                                    >
                                        {{ r }}
                                    </button>
                                </div>
                                <p v-if="form.errors.reason" class="mt-2 flex items-center gap-1 text-xs font-medium text-red-600 dark:text-red-400">
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    {{ form.errors.reason }}
                                </p>
                            </div>

                            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row">
                                <button
                                    type="button"
                                    @click="closeAddModal"
                                    :disabled="form.processing"
                                    class="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-60 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="form.processing"
                                    class="w-full rounded-xl bg-emerald-700 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:flex-[1.4] dark:focus-visible:ring-offset-slate-900"
                                >
                                    <span class="flex items-center justify-center gap-2">
                                        <svg v-if="form.processing" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                        </svg>
                                        {{ form.processing ? 'Adding…' : 'Add closed date' }}
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ============ Delete Confirm Modal ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="deleteTarget" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="deleteTarget = null"></div>

                <div class="modal-pop relative max-h-[92vh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-white text-center shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:p-8">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-300">
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </div>

                        <h3 class="mt-4 text-lg font-bold tracking-tight text-stone-900 sm:text-xl dark:text-white">Remove this closed date?</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-500 dark:text-slate-400">
                            <span class="font-semibold text-stone-800 dark:text-slate-100">{{ formatDate(deleteTarget.closed_date) }}</span>
                            will open for bookings again. This can't be undone.
                        </p>

                        <button v-if="deleteTarget.batch_size > 1" type="button" @click="confirmDelete('batch')" :disabled="!!deletingId"
                            class="mt-5 w-full rounded-xl border border-red-200 px-4 py-3 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60 dark:border-red-500/30 dark:text-red-400 dark:hover:bg-red-500/10">
                            Remove the whole range ({{ deleteTarget.batch_size }} days)
                        </button>

                        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row">
                            <button
                                type="button"
                                @click="deleteTarget = null"
                                class="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                            >
                                Keep it closed
                            </button>
                            <button
                                type="button"
                                @click="confirmDelete()"
                                :disabled="!!deletingId"
                                class="w-full rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-red-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:flex-1 dark:focus-visible:ring-offset-slate-900"
                            >
                                {{ deletingId ? 'Deleting…' : 'Remove closed date' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>

<style scoped>
@keyframes toast-progress {
    from { width: 100%; }
    to   { width: 0%; }
}

.toast-progress {
    animation-name: toast-progress;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@keyframes modal-pop {
    from { opacity: 0; transform: translateY(16px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.modal-pop {
    animation: modal-pop 0.28s cubic-bezier(0.16, 1, 0.3, 1) both;
}

@media (prefers-reduced-motion: reduce) {
    .modal-pop,
    .toast-progress {
        animation: none;
    }
}

.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
</style>