<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    // Laravel paginator: { data, current_page, last_page, from, to, total, per_page, ... }
    staff: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    stats: {
        type: Object,
        default: () => ({ total: 0, active: 0, inactive: 0, totalSalary: 0 }),
    },
})

// ─── Today's date (local time, YYYY-MM-DD) ───
const today = () => {
    const d = new Date()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    return `${d.getFullYear()}-${m}-${day}`
}

// ─── Filter state (synced with backend) ───
const search = ref(props.filters.search ?? '')
const statusFilter = ref(props.filters.status ?? 'all') // all | active | inactive
const minSalary = ref(props.filters.min_salary ?? '')
const maxSalary = ref(props.filters.max_salary ?? '')
const sortBy = ref(props.filters.sort ?? 'newest') // newest | name | salary_high | salary_low
const perPage = ref(props.filters.per_page ?? 10)
const loading = ref(false)

// ─── UI state ───
const showModal = ref(false)
const editing = ref(null)
const deleteTarget = ref(null)
const deleting = ref(false)
const toast = ref({ show: false, message: '' })
let toastTimer = null
let searchTimer = null
let resetting = false

const suggestions = ['Manager', 'Receptionist', 'Coach', 'Referee', 'Cleaner', 'Security Guard', 'Accountant']

const form = useForm({
    name: '',
    designation: '',
    phone: '',
    salary: '',
    joining_date: today(),
    is_active: true,
})

// ─── Helpers ───
const has = (v) => v !== '' && v !== null && v !== undefined

const money = (v) => '৳ ' + Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2 })

// ─── Backend request (filter / sort / search / page) ───
const applyFilters = (extra = {}) => {
    const query = {}
    if (search.value.trim()) query.search = search.value.trim()
    if (statusFilter.value !== 'all') query.status = statusFilter.value
    if (has(minSalary.value)) query.min_salary = minSalary.value
    if (has(maxSalary.value)) query.max_salary = maxSalary.value
    if (sortBy.value !== 'newest') query.sort = sortBy.value
    if (Number(perPage.value) !== 10) query.per_page = perPage.value
    Object.assign(query, extra)

    router.get(route('admin.staff.index'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['staff', 'filters'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    })
}

// Search & salary range: wait 400ms after typing stops
watch([search, minSalary, maxSalary], () => {
    if (resetting) return
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => applyFilters(), 400)
})

// Status / sort / per-page: apply immediately (page resets to 1)
watch([statusFilter, sortBy, perPage], () => {
    if (resetting) return
    clearTimeout(searchTimer)
    applyFilters()
})

// Clear korar por ekbari-i request pathay (debounce wait kore na)
const quickClear = (fn) => {
    resetting = true
    clearTimeout(searchTimer)
    fn()
    nextTick(() => {
        resetting = false
        applyFilters()
    })
}

const clearSearch = () => quickClear(() => (search.value = ''))
const clearStatus = () => quickClear(() => (statusFilter.value = 'all'))
const clearSalary = () =>
    quickClear(() => {
        minSalary.value = ''
        maxSalary.value = ''
    })
const resetFilters = () =>
    quickClear(() => {
        search.value = ''
        statusFilter.value = 'all'
        minSalary.value = ''
        maxSalary.value = ''
        sortBy.value = 'newest'
        perPage.value = 10
    })

const goToPage = (p) => {
    if (typeof p !== 'number' || p === props.staff.current_page) return
    applyFilters({ page: p })
}

// ─── Active filters (for chips + clear button) ───
const hasSalaryFilter = computed(() => has(minSalary.value) || has(maxSalary.value))

const hasFilters = computed(
    () => search.value.trim() !== '' || statusFilter.value !== 'all' || hasSalaryFilter.value
)

const salaryChipText = computed(() => {
    let a = has(minSalary.value) ? Number(minSalary.value) : null
    let b = has(maxSalary.value) ? Number(maxSalary.value) : null
    if (a !== null && b !== null && a > b) [a, b] = [b, a]

    if (a !== null && b !== null) return `Salary ${money(a)} – ${money(b)}`
    if (a !== null) return `Salary ≥ ${money(a)}`
    return `Salary ≤ ${money(b)}`
})

// ─── Pagination numbers (1 … 4 5 6 … 20) ───
const pageNumbers = computed(() => {
    const c = props.staff.current_page
    const l = props.staff.last_page
    if (l <= 7) return Array.from({ length: l }, (_, i) => i + 1)

    const set = new Set([1, l, c - 1, c, c + 1])
    if (c <= 3) [2, 3, 4].forEach((n) => set.add(n))
    if (c >= l - 2) [l - 1, l - 2, l - 3].forEach((n) => set.add(n))

    const sorted = [...set].filter((n) => n >= 1 && n <= l).sort((a, b) => a - b)
    const out = []
    sorted.forEach((n, i) => {
        if (i && n - sorted[i - 1] > 1) out.push('...')
        out.push(n)
    })
    return out
})

// ─── More helpers ───
const initials = (name) =>
    (name || '?')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w.charAt(0).toUpperCase())
        .join('')

const avatarColors = [
    'from-blue-500 to-indigo-600',
    'from-emerald-500 to-teal-600',
    'from-violet-500 to-purple-600',
    'from-amber-500 to-orange-600',
    'from-rose-500 to-pink-600',
    'from-cyan-500 to-sky-600',
]
const avatarColor = (name) => {
    let sum = 0
    for (const ch of name || '') sum += ch.charCodeAt(0)
    return avatarColors[sum % avatarColors.length]
}

const formatDate = (d) => {
    if (!d) return '—'
    const date = new Date(String(d).slice(0, 10) + 'T00:00:00')
    if (isNaN(date)) return d
    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
}

const showToast = (message) => {
    toast.value = { show: true, message }
    clearTimeout(toastTimer)
    toastTimer = setTimeout(() => (toast.value.show = false), 2800)
}

// ─── Modal actions ───
const openAdd = () => {
    editing.value = null
    form.reset()
    form.clearErrors()
    form.is_active = true
    form.joining_date = today() // always current date, admin can change
    showModal.value = true
}

const openEdit = (s) => {
    editing.value = s
    form.clearErrors()
    form.name = s.name
    form.designation = s.designation
    form.phone = s.phone || ''
    form.salary = s.salary
    form.joining_date = s.joining_date ? String(s.joining_date).slice(0, 10) : ''
    form.is_active = !!s.is_active
    showModal.value = true
}

const closeModal = () => {
    showModal.value = false
    editing.value = null
    form.reset()
    form.clearErrors()
}

const submit = () => {
    const wasEditing = !!editing.value
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            closeModal()
            showToast(wasEditing ? 'Staff updated successfully' : 'Staff added successfully')
        },
    }

    if (wasEditing) {
        form.put(route('admin.staff.update', editing.value.id), options)
    } else {
        form.post(route('admin.staff.store'), options)
    }
}

const askDelete = (s) => (deleteTarget.value = s)

const confirmDelete = () => {
    if (!deleteTarget.value) return
    deleting.value = true
    router.delete(route('admin.staff.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => showToast('Staff deleted'),
        onFinish: () => {
            deleting.value = false
            deleteTarget.value = null
        },
    })
}

// Esc to close
const onKey = (e) => {
    if (e.key === 'Escape') {
        if (deleteTarget.value) deleteTarget.value = null
        else if (showModal.value) closeModal()
    }
}
onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => {
    window.removeEventListener('keydown', onKey)
    clearTimeout(searchTimer)
    clearTimeout(toastTimer)
})

// color-scheme makes date picker icon & select dropdown follow light/dark mode
const inputClass =
    'w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 outline-none transition [color-scheme:light] focus:border-blue-500 focus:ring-4 focus:ring-blue-500/15 dark:border-slate-600 dark:bg-slate-700/60 dark:text-white dark:placeholder-slate-500 dark:[color-scheme:dark]'

// Salary range capsule er bhitorer input (border chhara, spinner hidden)
const rangeInputClass =
    'min-w-0 flex-1 bg-transparent py-2.5 text-sm text-slate-800 placeholder-slate-400 outline-none dark:text-white dark:placeholder-slate-500 lg:w-24 lg:flex-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none'
</script>

<template>
    <Head title="Staff" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-600/30">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-xl font-extrabold tracking-tight text-slate-800 dark:text-white">Staff Management</h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Add your team members with their designation and salary</p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="openAdd"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-blue-600/30 transition hover:-translate-y-0.5 hover:shadow-blue-600/50 active:translate-y-0"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <path d="M12 5v14 M5 12h14" />
                    </svg>
                    Add Staff
                </button>
            </div>
        </template>

        <!-- ═════════ Summary cards ═════════ -->
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <!-- Total -->
            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="absolute -right-6 -top-6 h-24 w-24 rounded-full bg-blue-500/10"></div>
                <div class="relative flex items-center gap-4">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-100 text-blue-600 dark:bg-blue-500/20 dark:text-blue-300">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Staff</p>
                        <p class="text-2xl font-extrabold text-slate-800 dark:text-white">{{ stats.total }}</p>
                    </div>
                </div>
            </div>

            <!-- Active -->
            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="absolute -right-6 -top-6 h-24 w-24 rounded-full bg-emerald-500/10"></div>
                <div class="relative flex items-center gap-4">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 11-5.93-9.14 M22 4L12 14.01l-3-3" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Active</p>
                        <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">{{ stats.active }}</p>
                    </div>
                </div>
            </div>

            <!-- Inactive -->
            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="absolute -right-6 -top-6 h-24 w-24 rounded-full bg-slate-500/10"></div>
                <div class="relative flex items-center gap-4">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-600/40 dark:text-slate-300">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 21a9 9 0 100-18 9 9 0 000 18z M8 12h8" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Inactive</p>
                        <p class="text-2xl font-extrabold text-slate-700 dark:text-slate-200">{{ stats.inactive }}</p>
                    </div>
                </div>
            </div>

            <!-- Salary -->
            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-700 p-5 text-white shadow-lg shadow-blue-600/20 dark:from-blue-600 dark:to-indigo-800 dark:shadow-blue-900/30">
                <div class="absolute -right-6 -top-6 h-24 w-24 rounded-full bg-white/10"></div>
                <div class="relative flex items-center gap-4">
                    <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/20">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2v20 M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-blue-100">Monthly Salary (Active)</p>
                        <p class="text-2xl font-extrabold">{{ money(stats.totalSalary) }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═════════ Main card ═════════ -->
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <!-- Toolbar -->
            <div class="space-y-3 border-b border-slate-200 p-4 dark:border-slate-700">
                <!-- Row 1: search + salary range + clear all -->
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
                    <!-- Search -->
                    <div class="relative w-full lg:max-w-xs lg:flex-1">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                            <path d="M21 21l-4.35-4.35 M11 19a8 8 0 100-16 8 8 0 000 16z" />
                        </svg>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search name, designation or phone..."
                            :class="inputClass"
                            class="!pl-10 !pr-9"
                        />
                        <button
                            v-if="search"
                            type="button"
                            @click="clearSearch"
                            title="Clear search"
                            class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded-full text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-600 dark:hover:text-white"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Salary range capsule -->
                    <div
                        class="flex w-full items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 transition focus-within:border-blue-500 focus-within:ring-4 focus-within:ring-blue-500/15 dark:border-slate-600 dark:bg-slate-700/60 lg:w-auto"
                    >
                        <svg class="h-4 w-4 shrink-0 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2v20 M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6" />
                        </svg>
                        <span class="shrink-0 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Salary</span>
                        <span class="h-5 w-px shrink-0 bg-slate-200 dark:bg-slate-600"></span>

                        <input
                            v-model="minSalary"
                            type="number"
                            min="0"
                            placeholder="Min ৳"
                            :class="rangeInputClass"
                        />
                        <span class="shrink-0 text-slate-400">–</span>
                        <input
                            v-model="maxSalary"
                            type="number"
                            min="0"
                            placeholder="Max ৳"
                            :class="rangeInputClass"
                        />

                        <button
                            v-if="hasSalaryFilter"
                            type="button"
                            @click="clearSalary"
                            title="Clear salary range"
                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-600 dark:hover:text-white"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Clear all -->
                    <button
                        v-if="hasFilters"
                        type="button"
                        @click="resetFilters"
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-red-200 px-4 py-2.5 text-sm font-bold text-red-600 transition hover:bg-red-50 dark:border-red-500/30 dark:text-red-300 dark:hover:bg-red-500/10"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 6L6 18 M6 6l12 12" />
                        </svg>
                        Clear all filters
                    </button>
                </div>

                <!-- Row 2: status tabs + sort -->
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <!-- Status tabs -->
                    <div class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-slate-900/60">
                        <button
                            v-for="tab in [
                                { key: 'all', label: 'All', count: stats.total },
                                { key: 'active', label: 'Active', count: stats.active },
                                { key: 'inactive', label: 'Inactive', count: stats.inactive },
                            ]"
                            :key="tab.key"
                            type="button"
                            @click="statusFilter = tab.key"
                            class="flex-1 rounded-lg px-3.5 py-1.5 text-xs font-bold transition sm:flex-none"
                            :class="statusFilter === tab.key
                                ? 'bg-white text-blue-600 shadow-sm dark:bg-slate-700 dark:text-blue-300'
                                : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
                        >
                            {{ tab.label }}
                            <span class="ml-1 opacity-60">{{ tab.count }}</span>
                        </button>
                    </div>

                    <!-- Sort -->
                    <select v-model="sortBy" :class="inputClass" class="sm:!w-48">
                        <option value="newest" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">Newest first</option>
                        <option value="name" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">Name (A–Z)</option>
                        <option value="salary_high" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">Salary: High → Low</option>
                        <option value="salary_low" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">Salary: Low → High</option>
                    </select>
                </div>

                <!-- Active filter chips -->
                <div v-if="hasFilters" class="flex flex-wrap items-center gap-2 pt-1">
                    <span class="text-xs font-semibold text-slate-400 dark:text-slate-500">Active filters:</span>

                    <span
                        v-if="search.trim()"
                        class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 py-1 pl-3 pr-1.5 text-xs font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300"
                    >
                        Search: {{ search.trim() }}
                        <button type="button" @click="clearSearch" class="flex h-4 w-4 items-center justify-center rounded-full hover:bg-blue-200/70 dark:hover:bg-blue-400/30">✕</button>
                    </span>

                    <span
                        v-if="statusFilter !== 'all'"
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 py-1 pl-3 pr-1.5 text-xs font-semibold capitalize text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                    >
                        Status: {{ statusFilter }}
                        <button type="button" @click="clearStatus" class="flex h-4 w-4 items-center justify-center rounded-full hover:bg-emerald-200/70 dark:hover:bg-emerald-400/30">✕</button>
                    </span>

                    <span
                        v-if="hasSalaryFilter"
                        class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 py-1 pl-3 pr-1.5 text-xs font-semibold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                    >
                        {{ salaryChipText }}
                        <button type="button" @click="clearSalary" class="flex h-4 w-4 items-center justify-center rounded-full hover:bg-amber-200/70 dark:hover:bg-amber-400/30">✕</button>
                    </span>
                </div>
            </div>

            <!-- Loading bar -->
            <div class="h-0.5 w-full overflow-hidden bg-transparent">
                <div v-if="loading" class="h-full w-1/3 animate-pulse rounded-full bg-blue-500"></div>
            </div>

            <!-- List wrapper (dims while loading) -->
            <div :class="loading ? 'pointer-events-none opacity-60' : ''" class="transition-opacity">
                <!-- ═════════ Desktop table ═════════ -->
                <div v-if="staff.data.length" class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500 dark:bg-slate-900/50 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3.5 font-bold">Staff</th>
                                <th class="px-5 py-3.5 font-bold">Designation</th>
                                <th class="px-5 py-3.5 font-bold">Phone</th>
                                <th class="px-5 py-3.5 font-bold">Joined</th>
                                <th class="px-5 py-3.5 font-bold">Salary</th>
                                <th class="px-5 py-3.5 font-bold">Status</th>
                                <th class="px-5 py-3.5 text-right font-bold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/70">
                            <tr
                                v-for="s in staff.data"
                                :key="s.id"
                                class="text-slate-700 transition hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/30"
                            >
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-sm font-extrabold text-white shadow-md"
                                            :class="avatarColor(s.name)"
                                        >
                                            {{ initials(s.name) }}
                                        </div>
                                        <p class="font-bold text-slate-800 dark:text-white">{{ s.name }}</p>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">
                                        {{ s.designation }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-slate-600 dark:text-slate-300">{{ s.phone || '—' }}</td>
                                <td class="px-5 py-4 text-slate-600 dark:text-slate-300">{{ formatDate(s.joining_date) }}</td>
                                <td class="px-5 py-4 font-extrabold text-slate-800 dark:text-white">{{ money(s.salary) }}</td>
                                <td class="px-5 py-4">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold"
                                        :class="s.is_active
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                            : 'bg-slate-200 text-slate-600 dark:bg-slate-600/60 dark:text-slate-300'"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full" :class="s.is_active ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                                        {{ s.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex justify-end gap-2">
                                        <button
                                            type="button"
                                            @click="openEdit(s)"
                                            title="Edit"
                                            class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-600 dark:border-slate-600 dark:text-slate-300 dark:hover:border-blue-500/50 dark:hover:bg-blue-500/10 dark:hover:text-blue-300"
                                        >
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7 M18.5 2.5a2.12 2.12 0 013 3L12 15l-4 1 1-4 9.5-9.5z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="askDelete(s)"
                                            title="Delete"
                                            class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-red-300 hover:bg-red-50 hover:text-red-600 dark:border-slate-600 dark:text-slate-300 dark:hover:border-red-500/50 dark:hover:bg-red-500/10 dark:hover:text-red-300"
                                        >
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M3 6h18 M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2 M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6 M10 11v6 M14 11v6" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ═════════ Mobile cards ═════════ -->
                <div v-if="staff.data.length" class="grid gap-3 p-4 md:hidden">
                    <div
                        v-for="s in staff.data"
                        :key="s.id"
                        class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br font-extrabold text-white shadow-md"
                                    :class="avatarColor(s.name)"
                                >
                                    {{ initials(s.name) }}
                                </div>
                                <div>
                                    <p class="font-bold text-slate-800 dark:text-white">{{ s.name }}</p>
                                    <p class="text-xs font-semibold text-blue-600 dark:text-blue-300">{{ s.designation }}</p>
                                </div>
                            </div>
                            <span
                                class="rounded-full px-2.5 py-1 text-[11px] font-bold"
                                :class="s.is_active
                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                    : 'bg-slate-200 text-slate-600 dark:bg-slate-600/60 dark:text-slate-300'"
                            >
                                {{ s.is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-3 gap-2 rounded-xl bg-slate-50 p-3 text-center dark:bg-slate-900/50">
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400 dark:text-slate-500">Salary</p>
                                <p class="mt-0.5 text-sm font-extrabold text-slate-800 dark:text-white">{{ money(s.salary) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400 dark:text-slate-500">Phone</p>
                                <p class="mt-0.5 truncate text-sm font-semibold text-slate-700 dark:text-slate-200">{{ s.phone || '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400 dark:text-slate-500">Joined</p>
                                <p class="mt-0.5 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ formatDate(s.joining_date) }}</p>
                            </div>
                        </div>

                        <div class="mt-3 flex gap-2">
                            <button
                                type="button"
                                @click="openEdit(s)"
                                class="flex-1 rounded-xl border border-slate-200 py-2 text-sm font-semibold text-slate-600 transition hover:bg-blue-50 hover:text-blue-600 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-blue-500/10 dark:hover:text-blue-300"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="askDelete(s)"
                                class="flex-1 rounded-xl border border-red-200 py-2 text-sm font-semibold text-red-600 transition hover:bg-red-50 dark:border-red-500/30 dark:text-red-300 dark:hover:bg-red-500/10"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ═════════ Empty state ═════════ -->
                <div v-if="!staff.data.length" class="flex flex-col items-center px-6 py-16 text-center">
                    <div class="flex h-20 w-20 items-center justify-center rounded-3xl bg-slate-100 text-slate-400 dark:bg-slate-700/50 dark:text-slate-500">
                        <svg class="h-10 w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M23 21v-2a4 4 0 00-3-3.87 M16 3.13a4 4 0 010 7.75" />
                        </svg>
                    </div>
                    <h3 class="mt-5 text-lg font-bold text-slate-800 dark:text-white">
                        {{ hasFilters ? 'No matching staff found' : 'No staff added yet' }}
                    </h3>
                    <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">
                        {{ hasFilters ? 'Try changing your search, status or salary range.' : 'Add your first team member with their designation and salary.' }}
                    </p>
                    <button
                        v-if="hasFilters"
                        type="button"
                        @click="resetFilters"
                        class="mt-5 rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700"
                    >
                        Clear all filters
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="openAdd"
                        class="mt-5 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white shadow-lg shadow-blue-600/30 transition hover:bg-blue-700"
                    >
                        + Add First Staff
                    </button>
                </div>
            </div>

            <!-- ═════════ Pagination footer ═════════ -->
            <div
                v-if="staff.total > 0"
                class="flex flex-col items-center gap-3 border-t border-slate-200 px-4 py-4 dark:border-slate-700 md:flex-row md:justify-between"
            >
                <div class="flex flex-col items-center gap-2 sm:flex-row sm:gap-4">
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        Showing
                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ staff.from }}</span>
                        to
                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ staff.to }}</span>
                        of
                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ staff.total }}</span>
                        staff
                    </p>

                    <div class="flex items-center gap-2">
                        <label class="text-xs font-semibold text-slate-500 dark:text-slate-400">Per page</label>
                        <select v-model="perPage" :class="inputClass" class="!w-20 !py-1.5">
                            <option :value="10" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">10</option>
                            <option :value="25" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">25</option>
                            <option :value="50" class="bg-white text-slate-800 dark:bg-slate-800 dark:text-white">50</option>
                        </select>
                    </div>
                </div>

                <nav v-if="staff.last_page > 1" class="flex flex-wrap items-center justify-center gap-1.5">
                    <button
                        type="button"
                        @click="goToPage(staff.current_page - 1)"
                        :disabled="staff.current_page <= 1"
                        class="flex h-9 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700"
                    >
                        ← Prev
                    </button>

                    <template v-for="(p, i) in pageNumbers" :key="i">
                        <span v-if="p === '...'" class="px-1 text-slate-400">…</span>
                        <button
                            v-else
                            type="button"
                            @click="goToPage(p)"
                            class="flex h-9 min-w-[2.25rem] items-center justify-center rounded-lg border px-2 text-sm font-bold transition"
                            :class="p === staff.current_page
                                ? 'border-blue-600 bg-blue-600 text-white shadow-md shadow-blue-600/30'
                                : 'border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'"
                        >
                            {{ p }}
                        </button>
                    </template>

                    <button
                        type="button"
                        @click="goToPage(staff.current_page + 1)"
                        :disabled="staff.current_page >= staff.last_page"
                        class="flex h-9 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700"
                    >
                        Next →
                    </button>
                </nav>
            </div>
        </div>

        <!-- ═════════ Add / Edit modal ═════════ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div v-if="showModal" class="fixed inset-0 z-[60] flex items-end justify-center p-0 sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm dark:bg-black/70" @click="closeModal"></div>

                <div class="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl border border-transparent bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-800 sm:rounded-3xl">
                    <!-- Modal header -->
                    <div class="flex items-center justify-between border-b border-slate-100 px-6 py-5 dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-100 text-blue-600 dark:bg-blue-500/20 dark:text-blue-300">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8z M19 8v6 M22 11h-6" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-lg font-extrabold text-slate-800 dark:text-white">
                                    {{ editing ? 'Edit Staff' : 'Add New Staff' }}
                                </h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Fields marked * are required</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeModal"
                            class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-700 dark:hover:text-white"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Modal body -->
                    <form @submit.prevent="submit" class="space-y-5 px-6 py-6">
                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700 dark:text-slate-300">Full Name *</label>
                            <input v-model="form.name" type="text" placeholder="e.g. Rahim Uddin" :class="inputClass" autofocus />
                            <p v-if="form.errors.name" class="mt-1 text-xs font-medium text-red-500 dark:text-red-400">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700 dark:text-slate-300">Designation *</label>
                            <input v-model="form.designation" type="text" placeholder="e.g. Manager" :class="inputClass" />
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <button
                                    v-for="d in suggestions"
                                    :key="d"
                                    type="button"
                                    @click="form.designation = d"
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold transition"
                                    :class="form.designation === d
                                        ? 'border-blue-500 bg-blue-50 text-blue-700 dark:border-blue-400 dark:bg-blue-500/20 dark:text-blue-300'
                                        : 'border-slate-200 text-slate-500 hover:border-blue-300 hover:text-blue-600 dark:border-slate-600 dark:text-slate-400 dark:hover:border-blue-400 dark:hover:text-blue-300'"
                                >
                                    {{ d }}
                                </button>
                            </div>
                            <p v-if="form.errors.designation" class="mt-1 text-xs font-medium text-red-500 dark:text-red-400">{{ form.errors.designation }}</p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-slate-700 dark:text-slate-300">Monthly Salary *</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-slate-400 dark:text-slate-500">৳</span>
                                    <input v-model="form.salary" type="number" min="0" step="0.01" placeholder="0" :class="inputClass" class="!pl-8" />
                                </div>
                                <p v-if="form.errors.salary" class="mt-1 text-xs font-medium text-red-500 dark:text-red-400">{{ form.errors.salary }}</p>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-semibold text-slate-700 dark:text-slate-300">Phone</label>
                                <input v-model="form.phone" type="text" placeholder="01XXXXXXXXX" :class="inputClass" />
                                <p v-if="form.errors.phone" class="mt-1 text-xs font-medium text-red-500 dark:text-red-400">{{ form.errors.phone }}</p>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-sm font-semibold text-slate-700 dark:text-slate-300">Joining Date</label>
                            <input v-model="form.joining_date" type="date" :class="inputClass" />
                            <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">Today's date is selected by default. You can change it.</p>
                            <p v-if="form.errors.joining_date" class="mt-1 text-xs font-medium text-red-500 dark:text-red-400">{{ form.errors.joining_date }}</p>
                        </div>

                        <!-- Active switch -->
                        <div
                            @click="form.is_active = !form.is_active"
                            class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 p-3.5 transition hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700/40"
                        >
                            <div>
                                <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">Active staff</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Inactive staff are not counted in monthly salary</p>
                            </div>
                            <span
                                role="switch"
                                :aria-checked="form.is_active"
                                class="relative h-6 w-11 shrink-0 rounded-full transition"
                                :class="form.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                            >
                                <span
                                    class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all"
                                    :class="form.is_active ? 'left-[22px]' : 'left-0.5'"
                                ></span>
                            </span>
                        </div>

                        <!-- Footer buttons -->
                        <div class="flex gap-3 pt-1">
                            <button
                                type="button"
                                @click="closeModal"
                                class="flex-1 rounded-xl border border-slate-300 py-3 text-sm font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="flex-1 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 py-3 text-sm font-bold text-white shadow-lg shadow-blue-600/30 transition hover:shadow-blue-600/50 disabled:opacity-60"
                            >
                                {{ form.processing ? 'Saving...' : editing ? 'Update Staff' : 'Save Staff' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>

        <!-- ═════════ Delete confirm modal ═════════ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div v-if="deleteTarget" class="fixed inset-0 z-[70] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm dark:bg-black/70" @click="deleteTarget = null"></div>

                <div class="relative w-full max-w-sm rounded-3xl border border-transparent bg-white p-6 text-center shadow-2xl dark:border-slate-700 dark:bg-slate-800">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/20 dark:text-red-300">
                        <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 6h18 M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2 M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6 M10 11v6 M14 11v6" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-extrabold text-slate-800 dark:text-white">Delete this staff?</h3>
                    <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                        <strong class="text-slate-700 dark:text-slate-200">{{ deleteTarget.name }}</strong>
                        will be removed permanently. This cannot be undone.
                    </p>
                    <div class="mt-6 flex gap-3">
                        <button
                            type="button"
                            @click="deleteTarget = null"
                            class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm font-bold text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            @click="confirmDelete"
                            :disabled="deleting"
                            class="flex-1 rounded-xl bg-red-600 py-2.5 text-sm font-bold text-white shadow-lg shadow-red-600/30 transition hover:bg-red-700 disabled:opacity-60"
                        >
                            {{ deleting ? 'Deleting...' : 'Yes, Delete' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ═════════ Toast ═════════ -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-4 opacity-0"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="translate-y-4 opacity-0"
        >
            <div
                v-if="toast.show"
                class="fixed bottom-6 right-6 z-[80] flex items-center gap-3 rounded-2xl bg-slate-900 px-5 py-3.5 text-sm font-semibold text-white shadow-2xl ring-1 ring-black/10 dark:bg-white dark:text-slate-900 dark:ring-white/10"
            >
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-500 text-white">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 13l4 4L19 7" />
                    </svg>
                </span>
                {{ toast.message }}
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>