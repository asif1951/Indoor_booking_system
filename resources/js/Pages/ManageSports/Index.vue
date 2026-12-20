<script setup>
import { notify } from '@/toast'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    sports: { type: Object, required: true },
    grounds: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ search: '', status: '', ground: '', per_page: 10 }) },
    stats: { type: Object, default: () => ({ total: 0, active: 0, inactive: 0 }) },
})

const page = usePage()

/* ───────────── Toasts ───────────── */
const TOAST_DURATION = 4000
const toasts = ref([])
let toastId = 0

const removeToast = (id) => {
    toasts.value = toasts.value.filter((t) => t.id !== id)
}

const pushToast = (type, message) => (type === 'error' ? notify.error(message) : notify.success(message))

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) pushToast('success', flash.success)
        if (flash?.error) pushToast('error', flash.error)
    },
    { immediate: true }
)

/* ───────────── Filters ───────────── */
const loading = ref(false)

const filter = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    ground: props.filters.ground ?? '',
    per_page: Number(props.filters.per_page ?? 10),
})

const applyFilters = () => {
    const params = {}
    if (filter.search) params.search = filter.search
    if (filter.status) params.status = filter.status
    if (filter.ground) params.ground = filter.ground
    if (Number(filter.per_page) !== 10) params.per_page = filter.per_page

    router.get(route('admin.manage-sports.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    })
}

let searchTimer = null
watch(
    () => filter.search,
    () => {
        clearTimeout(searchTimer)
        searchTimer = setTimeout(applyFilters, 350)
    }
)
watch(() => [filter.status, filter.ground, filter.per_page], applyFilters)

const hasActiveFilters = computed(() => !!(filter.search || filter.status || filter.ground))

const resetFilters = () => {
    filter.search = ''
    filter.status = ''
    filter.ground = ''
}

const statCards = computed(() => [
    {
        key: 'total',
        value: '',
        label: 'Total sports',
        count: props.stats.total,
        iconClass: 'bg-blue-100 text-blue-600 dark:bg-blue-500/20 dark:text-blue-300',
        icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />',
    },
    {
        key: 'active',
        value: 'active',
        label: 'Active',
        count: props.stats.active,
        iconClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
        icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />',
    },
    {
        key: 'inactive',
        value: 'inactive',
        label: 'Inactive',
        count: props.stats.inactive,
        iconClass: 'bg-slate-100 text-slate-500 dark:bg-slate-600/30 dark:text-slate-300',
        icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636l-12.728 12.728M12 21a9 9 0 100-18 9 9 0 000 18z" />',
    },
])

/* ───────────── Avatar colours (stable per sport name) ───────────── */
const avatarColors = [
    'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300',
    'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300',
    'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
    'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300',
    'bg-violet-100 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
    'bg-cyan-100 text-cyan-700 dark:bg-cyan-500/20 dark:text-cyan-300',
]
const avatarClass = (name = '') => {
    let hash = 0
    for (const ch of name) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0
    return avatarColors[hash % avatarColors.length]
}

/* ───────────── Create / Edit ───────────── */
const showModal = ref(false)
const editingId = ref(null)
const nameInput = ref(null)

const form = useForm({
    ground_id: '',
    name: '',
    description: '',
    is_active: true,
})

const focusName = () => nextTick(() => nameInput.value?.focus())

const openCreate = () => {
    editingId.value = null
    form.reset()
    form.clearErrors()
    form.ground_id = ''
    showModal.value = true
    focusName()
}

const openEdit = (sport) => {
    editingId.value = sport.id
    form.ground_id = sport.ground_id ?? ''
    form.name = sport.name
    form.description = sport.description ?? ''
    form.is_active = !!sport.is_active
    form.clearErrors()
    showModal.value = true
    focusName()
}

const closeModal = () => {
    showModal.value = false
    editingId.value = null
    form.reset()
    form.clearErrors()
}

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => closeModal(),
    }

    if (editingId.value) {
        form.put(route('admin.manage-sports.update', editingId.value), options)
    } else {
        form.post(route('admin.manage-sports.store'), options)
    }
}

/* ───────────── Quick status toggle (uses the existing update route) ───────────── */
const togglingIds = ref([])

const toggleActive = (sport) => {
    if (togglingIds.value.includes(sport.id)) return
    togglingIds.value.push(sport.id)

    router.put(
        route('admin.manage-sports.update', sport.id),
        {
            ground_id: sport.ground_id ?? '',
            name: sport.name,
            description: sport.description ?? '',
            is_active: !sport.is_active,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                togglingIds.value = togglingIds.value.filter((id) => id !== sport.id)
            },
        }
    )
}

/* ───────────── Delete ───────────── */
const deleteTarget = ref(null)
const deleteForm = useForm({})

const confirmDelete = (sport) => {
    deleteTarget.value = sport
}

const destroySport = () => {
    if (!deleteTarget.value) return

    deleteForm.delete(route('admin.manage-sports.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => (deleteTarget.value = null),
        onError: () => {
            deleteTarget.value = null
            pushToast('error', 'Could not delete this sport.')
        },
    })
}

/* ───────────── Esc closes whichever modal is open ───────────── */
const onKeydown = (e) => {
    if (e.key !== 'Escape') return
    if (deleteTarget.value) deleteTarget.value = null
    else if (showModal.value) closeModal()
}
onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown)
    clearTimeout(searchTimer)
})

const inputBase =
    'w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 shadow-sm transition focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/30 dark:border-slate-600 dark:bg-slate-700 dark:text-white dark:placeholder-slate-400'

// Modal input style = Add slot modal er moto
const modalInput =
    'w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 placeholder-stone-400 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:placeholder-slate-500'
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-xl font-bold text-slate-800 dark:text-white">Manage sports</h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        Choose which sports people can book.
                    </p>
                </div>

                <button
                    type="button"
                    @click="openCreate"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    Add sport
                </button>
            </div>
        </template>

        <!-- Toasts -->
        <Teleport to="body">
            <TransitionGroup
                tag="div"
                class="pointer-events-none fixed inset-x-4 top-20 z-[100] flex flex-col gap-3 sm:left-auto sm:right-6 sm:w-full sm:max-w-sm"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="translate-x-4 opacity-0"
                enter-to-class="translate-x-0 opacity-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    class="pointer-events-auto relative overflow-hidden rounded-xl border bg-white px-4 py-3 shadow-lg dark:bg-slate-800"
                    :class="toast.type === 'success'
                        ? 'border-emerald-200 dark:border-emerald-500/30'
                        : 'border-red-200 dark:border-red-500/30'"
                    :role="toast.type === 'success' ? 'status' : 'alert'"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-white"
                            :class="toast.type === 'success' ? 'bg-emerald-500' : 'bg-red-500'"
                        >
                            <svg v-if="toast.type === 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v5m0 3.5h.01" />
                            </svg>
                        </div>

                        <p class="min-w-0 flex-1 pt-0.5 text-sm font-medium text-slate-700 dark:text-slate-200">
                            {{ toast.message }}
                        </p>

                        <button
                            type="button"
                            @click="removeToast(toast.id)"
                            class="rounded-md p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:hover:bg-slate-700"
                            aria-label="Dismiss"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" />
                            </svg>
                        </button>
                    </div>

                    <div
                        class="toast-progress absolute bottom-0 left-0 h-0.5"
                        :class="toast.type === 'success' ? 'bg-emerald-500' : 'bg-red-500'"
                        :style="{ animationDuration: TOAST_DURATION + 'ms' }"
                    ></div>
                </div>
            </TransitionGroup>
        </Teleport>

        <!-- Stats (click a card to filter) -->
        <div class="mb-5 grid grid-cols-3 gap-3 sm:gap-4">
            <button
                v-for="card in statCards"
                :key="card.key"
                type="button"
                @click="filter.status = card.value"
                :aria-pressed="filter.status === card.value"
                class="group flex flex-col items-start gap-3 rounded-2xl border bg-white p-3.5 text-left shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:bg-slate-800 sm:flex-row sm:items-center sm:gap-4 sm:p-5"
                :class="filter.status === card.value
                    ? 'border-blue-500 ring-1 ring-blue-500 dark:border-blue-400 dark:ring-blue-400'
                    : 'border-slate-200 hover:border-slate-300 dark:border-slate-700 dark:hover:border-slate-600'"
            >
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:h-12 sm:w-12" :class="card.iconClass">
                    <svg class="h-5 w-5 sm:h-6 sm:w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" v-html="card.icon"></svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-xs font-medium text-slate-500 dark:text-slate-400 sm:text-sm">{{ card.label }}</span>
                    <span class="block text-2xl font-bold tabular-nums text-slate-800 dark:text-white sm:text-3xl">{{ card.count }}</span>
                </span>
            </button>
        </div>

        <!-- Main card -->
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <!-- Toolbar -->
            <div class="space-y-4 border-b border-slate-200 p-4 dark:border-slate-700 sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <div class="relative flex-1">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                        </svg>
                        <input
                            v-model="filter.search"
                            type="search"
                            placeholder="Search sports"
                            aria-label="Search sports"
                            :class="[inputBase, 'pl-10']"
                        />
                    </div>

                    <div class="flex items-center gap-3">
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="resetFilters"
                            class="rounded-lg px-3 py-2.5 text-sm font-medium text-blue-600 transition hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-300 dark:hover:bg-blue-500/10"
                        >
                            Clear filters
                        </button>

                        <select
                            v-model="filter.ground"
                            aria-label="Filter by ground"
                            :class="[inputBase, 'w-auto pr-9']"
                        >
                            <option value="">All grounds</option>
                            <option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>

                        <select
                            v-model="filter.per_page"
                            aria-label="Rows per page"
                            :class="[inputBase, 'w-auto pr-9']"
                        >
                            <option :value="10">10 per page</option>
                            <option :value="25">25 per page</option>
                            <option :value="50">50 per page</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto transition-opacity" :class="loading ? 'opacity-50' : 'opacity-100'" :aria-busy="loading">
                <table class="min-w-full">
                    <thead class="bg-slate-50 dark:bg-slate-900/40">
                        <tr class="text-left text-xs font-semibold text-slate-500 dark:text-slate-400">
                            <th scope="col" class="px-4 py-3 sm:px-6">Sport</th>
                            <th scope="col" class="hidden px-6 py-3 md:table-cell">Ground</th>
                            <th scope="col" class="hidden px-6 py-3 md:table-cell">Description</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Bookable</th>
                            <th scope="col" class="px-4 py-3 text-right sm:px-6"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/70">
                        <tr
                            v-for="sport in sports.data"
                            :key="sport.id"
                            class="transition hover:bg-slate-50/70 dark:hover:bg-slate-700/30"
                        >
                            <td class="px-4 py-3.5 sm:px-6">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold uppercase"
                                        :class="avatarClass(sport.name)"
                                        aria-hidden="true"
                                    >
                                        {{ sport.name.charAt(0) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-white">{{ sport.name }}</p>
                                        <p class="mt-0.5 line-clamp-1 text-xs text-slate-500 dark:text-slate-400 md:hidden">
                                            {{ sport.description || 'No description' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="hidden px-6 py-3.5 text-sm text-slate-500 dark:text-slate-400 md:table-cell">
                                {{ sport.ground?.name ?? '—' }}
                            </td>

                            <td class="hidden max-w-sm px-6 py-3.5 text-sm text-slate-500 dark:text-slate-400 md:table-cell">
                                <p class="line-clamp-2">
                                    {{ sport.description || 'No description' }}
                                </p>
                            </td>

                            <td class="px-4 py-3.5 sm:px-6">
                                <div class="flex items-center gap-2.5">
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="!!sport.is_active"
                                        :aria-label="(sport.is_active ? 'Make inactive: ' : 'Make active: ') + sport.name"
                                        :disabled="togglingIds.includes(sport.id)"
                                        @click="toggleActive(sport)"
                                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 disabled:opacity-50 dark:focus-visible:ring-offset-slate-800"
                                        :class="sport.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                                    >
                                        <span
                                            class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                            :class="sport.is_active ? 'translate-x-5' : 'translate-x-0.5'"
                                        ></span>
                                    </button>
                                    <span
                                        class="hidden text-sm font-medium sm:inline"
                                        :class="sport.is_active ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400'"
                                    >
                                        {{ sport.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 sm:px-6">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        @click="openEdit(sport)"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-sm font-medium text-slate-600 transition hover:bg-blue-50 hover:text-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-300 dark:hover:bg-blue-500/10 dark:hover:text-blue-300"
                                        :aria-label="'Edit ' + sport.name"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                        <span class="hidden lg:inline">Edit</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="confirmDelete(sport)"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-sm font-medium text-slate-600 transition hover:bg-red-50 hover:text-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:text-slate-300 dark:hover:bg-red-500/10 dark:hover:text-red-300"
                                        :aria-label="'Delete ' + sport.name"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        <span class="hidden lg:inline">Delete</span>
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <!-- Empty state -->
                        <tr v-if="!sports.data.length">
                            <td colspan="5" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-700">
                                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                                    </svg>
                                </div>

                                <template v-if="hasActiveFilters">
                                    <p class="mt-4 text-sm font-semibold text-slate-800 dark:text-slate-100">No sports match your filters</p>
                                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Try a different search or status.</p>
                                    <button
                                        type="button"
                                        @click="resetFilters"
                                        class="mt-5 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                                    >
                                        Clear filters
                                    </button>
                                </template>

                                <template v-else>
                                    <p class="mt-4 text-sm font-semibold text-slate-800 dark:text-slate-100">No sports yet</p>
                                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Add your first sport so people can start booking.</p>
                                    <button
                                        type="button"
                                        @click="openCreate"
                                        class="mt-5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"
                                    >
                                        Add sport
                                    </button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div
                v-if="sports.total > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-4 py-4 dark:border-slate-700 sm:flex-row sm:px-6"
            >
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    Showing
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ sports.from }}–{{ sports.to }}</span>
                    of
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ sports.total }}</span>
                </p>

                <nav v-if="sports.last_page > 1" class="flex flex-wrap items-center justify-center gap-1" aria-label="Pagination">
                    <template v-for="(link, i) in sports.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="min-w-[2.25rem] rounded-lg px-3 py-2 text-center text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            :class="link.active
                                ? 'bg-blue-600 text-white'
                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'"
                            :aria-current="link.active ? 'page' : undefined"
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="min-w-[2.25rem] cursor-not-allowed rounded-lg px-3 py-2 text-center text-sm text-slate-300 dark:text-slate-600"
                            v-html="link.label"
                        ></span>
                    </template>
                </nav>
            </div>
        </div>

        <!-- Add / Edit modal -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="showModal" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                    <div class="absolute inset-0 bg-stone-950/60" @click="closeModal"></div>

                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="sport-modal-title"
                        class="modal-pop relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900"
                    >
                        <div class="sticky top-0 z-10 h-1.5 w-full bg-emerald-700"></div>

                        <div class="flex items-start justify-between gap-4 px-5 pt-5 sm:px-8 sm:pt-7">
                            <div>
                                <h3 id="sport-modal-title" class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">
                                    {{ editingId ? 'Edit sport' : 'Add sport' }}
                                </h3>
                                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                                    {{ editingId ? 'Update the details people see when booking.' : 'Add a sport people can book.' }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="closeModal"
                                class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800"
                                aria-label="Close"
                            >
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18" />
                                </svg>
                            </button>
                        </div>

                        <form @submit.prevent="submit">
                        <div class="space-y-4 px-5 py-5 sm:px-8">
                            <div>
                                <label for="sport-ground" class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">
                                    Ground <span class="font-normal text-stone-400">(optional)</span>
                                </label>
                                <select
                                    id="sport-ground"
                                    v-model="form.ground_id"
                                    :class="[modalInput, form.errors.ground_id ? '!border-red-400 focus:!ring-red-500/30' : '']"
                                >
                                    <option value="">No ground (standalone sport)</option>
                                    <option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option>
                                </select>
                                <p v-if="form.errors.ground_id" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ form.errors.ground_id }}</p>
                                <p class="mt-1 text-xs text-stone-500 dark:text-slate-400">
                                    Ground select na korle sport ta kono ground er under e thakbe na.
                                </p>
                            </div>

                            <div>
                                <label for="sport-name" class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Name</label>
                                <input
                                    id="sport-name"
                                    ref="nameInput"
                                    v-model="form.name"
                                    type="text"
                                    required
                                    :class="[modalInput, form.errors.name ? '!border-red-400 focus:!ring-red-500/30' : '']"
                                    placeholder="e.g. Badminton"
                                    :aria-invalid="!!form.errors.name"
                                />
                                <p v-if="form.errors.name" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ form.errors.name }}</p>
                            </div>

                            <div>
                                <label for="sport-description" class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">
                                    Description <span class="font-normal text-stone-400">(optional)</span>
                                </label>
                                <textarea
                                    id="sport-description"
                                    v-model="form.description"
                                    rows="3"
                                    :class="[modalInput, form.errors.description ? '!border-red-400 focus:!ring-red-500/30' : '']"
                                    placeholder="e.g. 2 courts, rackets available to rent"
                                ></textarea>
                                <p v-if="form.errors.description" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ form.errors.description }}</p>
                            </div>

                            <div class="flex items-center justify-between gap-4 rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-800">
                                <div>
                                    <p id="active-label" class="text-sm font-medium text-stone-700 dark:text-slate-200">Available for booking</p>
                                    <p class="text-xs text-stone-500 dark:text-slate-400">
                                        {{ form.is_active ? 'People can book this sport.' : 'Hidden from booking until you turn this on.' }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-labelledby="active-label"
                                    :aria-checked="form.is_active"
                                    @click="form.is_active = !form.is_active"
                                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900"
                                    :class="form.is_active ? 'bg-emerald-600' : 'bg-stone-300 dark:bg-slate-600'"
                                >
                                    <span
                                        class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                        :class="form.is_active ? 'translate-x-5' : 'translate-x-0.5'"
                                    ></span>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-col-reverse gap-3 border-t border-stone-200 bg-stone-50 px-5 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:flex-row sm:justify-end sm:px-8 dark:border-slate-700 dark:bg-slate-900/30">
                            <button
                                type="button"
                                @click="closeModal"
                                class="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:w-auto dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full rounded-xl bg-emerald-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto dark:focus-visible:ring-offset-slate-900"
                            >
                                {{ form.processing ? 'Saving…' : editingId ? 'Save changes' : 'Create sport' }}
                            </button>
                        </div>
                        </form>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- Delete confirm modal -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="deleteTarget" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="deleteTarget = null"></div>

                    <div
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="delete-title"
                        class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl dark:bg-slate-800"
                    >
                        <div class="flex gap-4">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/20 dark:text-red-300">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </div>

                            <div>
                                <h3 id="delete-title" class="text-lg font-bold text-slate-800 dark:text-white">
                                    Delete “{{ deleteTarget.name }}”?
                                </h3>
                                <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                                    This can't be undone. If you only want to stop bookings for now, turn it off instead.
                                </p>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button
                                type="button"
                                @click="deleteTarget = null"
                                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                            >
                                Keep sport
                            </button>
                            <button
                                type="button"
                                @click="destroySport"
                                :disabled="deleteForm.processing"
                                class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:opacity-60"
                            >
                                {{ deleteForm.processing ? 'Deleting…' : 'Delete sport' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AuthenticatedLayout>
</template>

<style scoped>
@keyframes toast-progress {
    from {
        width: 100%;
    }
    to {
        width: 0%;
    }
}

.toast-progress {
    animation-name: toast-progress;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@media (prefers-reduced-motion: reduce) {
    .toast-progress {
        animation: none;
    }
}
</style>

<style scoped>
@keyframes modal-pop {
    from { opacity: 0; transform: translateY(16px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
.modal-pop { animation: modal-pop 0.28s cubic-bezier(0.16, 1, 0.3, 1) both; }
@media (prefers-reduced-motion: reduce) { .modal-pop { animation: none; } }
</style>
