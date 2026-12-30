<script setup>
import { notify } from '@/toast'
import { computed, ref, watch, onBeforeUnmount } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PeriodTotals from '@/Components/PeriodTotals.vue'
import { shrinkImage } from '@/utils/shrinkImage'

const props = defineProps({
    expenses: Object,
    categories: Array,
    stats: Object,
    periods: { type: Object, default: () => ({}) },
    categoryStats: Array,
    filters: Object,
    staff: { type: Array, default: () => [] },
})

const page = usePage()
const isManager = computed(() => page.props.auth?.user?.role === 'manager')

/* ---------- Tabs ---------- */
const activeTab = ref('expenses')

/* ---------- Toasts ---------- */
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

/* ---------- Filters ---------- */
const search     = ref(props.filters.search || '')
const categoryId = ref(props.filters.category_id || '')
const fromDate   = ref(props.filters.from_date || '')
const toDate     = ref(props.filters.to_date || '')
const perPage    = ref(props.filters.per_page || 15)

let searchTimer = null
watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => applyFilters(), 350)
})
watch([categoryId, fromDate, toDate, perPage], () => applyFilters())

function applyFilters() {
    router.get(
        route('admin.expenses.index'),
        {
            search:      search.value.trim() || undefined,
            category_id: categoryId.value || undefined,
            from_date:   fromDate.value || undefined,
            to_date:     toDate.value || undefined,
            per_page:    Number(perPage.value) !== 15 ? perPage.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['expenses', 'filters', 'stats', 'categoryStats'],
        }
    )
}

function clearFilters() {
    search.value = ''
    categoryId.value = ''
    fromDate.value = ''
    toDate.value = ''
    perPage.value = 15
    applyFilters()
}

const hasActiveFilters = computed(
    () => !!search.value || !!categoryId.value || !!fromDate.value || !!toDate.value
)

onBeforeUnmount(() => clearTimeout(searchTimer))

/* ---------- Format ---------- */
const taka = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 })

function formatDate(d) {
    if (!d) return '—'
    try {
        // Handle: "2026-11-18", "2026-11-18T00:00:00.000000Z", ISO strings, Date objects
        const raw = String(d)
        const dateOnly = raw.includes('T') ? raw.split('T')[0] : raw.split(' ')[0]
        const parts = dateOnly.split('-').map((p) => parseInt(p, 10))
        if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) return raw
        const dt = new Date(parts[0], parts[1] - 1, parts[2])
        if (Number.isNaN(dt.getTime())) return raw
        return dt.toLocaleDateString('en-GB', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        })
    } catch {
        return String(d)
    }
}

/* ---------- Expense Form ---------- */
const showExpenseModal = ref(false)
const editingExpense = ref(null)
const expenseForm = useForm({
    expense_category_id: '',
    staff_id: '',
    title: '',
    amount: '',
    expense_date: new Date().toISOString().slice(0, 10),
    note: '',
    receipt: null,
})

/* ---------- Staff Salary ---------- */
const isStaffSalary = computed(() => {
    const cat = props.categories.find((c) => c.id === expenseForm.expense_category_id)
    return !!cat && String(cat.name || '').trim().toLowerCase().includes('staff salary')
})

const selectedStaff = computed(
    () => props.staff.find((s) => s.id === expenseForm.staff_id) || null
)

// Category change hole staff reset (Staff Salary na hole)
watch(
    () => expenseForm.expense_category_id,
    () => {
        if (!isStaffSalary.value) {
            expenseForm.staff_id = ''
        }
    }
)

// Staff select korle amount + title auto fill
watch(
    () => expenseForm.staff_id,
    (id) => {
        if (!id) return
        const s = props.staff.find((x) => x.id === id)
        if (!s) return
        expenseForm.amount = s.salary ?? ''
        if (!expenseForm.title) {
            expenseForm.title = 'Staff Salary - ' + s.name
        }
    }
)

function openExpenseCreate() {
    editingExpense.value = null
    expenseForm.reset()
    expenseForm.clearErrors()
    expenseForm.expense_date = new Date().toISOString().slice(0, 10)
    showExpenseModal.value = true
}

function openExpenseEdit(expense) {
    editingExpense.value = expense
    expenseForm.expense_category_id = expense.expense_category_id
    expenseForm.staff_id = ''
    expenseForm.title = expense.title
    expenseForm.amount = expense.amount
    // Normalize to YYYY-MM-DD for the date input
    expenseForm.expense_date = String(expense.expense_date || '').slice(0, 10)
    expenseForm.note = expense.note || ''
    expenseForm.receipt = null
    expenseForm.clearErrors()
    showExpenseModal.value = true
}

function closeExpenseModal() {
    if (expenseForm.processing) return
    showExpenseModal.value = false
    editingExpense.value = null
    expenseForm.reset()
    expenseForm.clearErrors()
}

function submitExpense() {
    const options = {
        preserveScroll: true,
        onSuccess: () => closeExpenseModal(),
    }

    if (editingExpense.value) {
        expenseForm
            .transform((data) => ({ ...data, _method: 'put' }))
            .post(route('admin.expenses.update', editingExpense.value.id), options)
    } else {
        expenseForm.post(route('admin.expenses.store'), options)
    }
}

/* ---------- Delete Expense ---------- */
const deleteExpenseTarget = ref(null)
const deletingExpenseId = ref(null)
const deleteForm = useForm({})

function confirmDeleteExpense(expense) {
    deleteExpenseTarget.value = expense
}

function doDeleteExpense() {
    if (!deleteExpenseTarget.value) return
    const id = deleteExpenseTarget.value.id
    deletingExpenseId.value = id

    deleteForm.delete(route('admin.expenses.destroy', id), {
        preserveScroll: true,
        onSuccess: () => { deleteExpenseTarget.value = null },
        onError: () => {
            deleteExpenseTarget.value = null
            pushToast('error', 'Could not delete expense.')
        },
        onFinish: () => { deletingExpenseId.value = null },
    })
}

/* ---------- Category CRUD ---------- */
const showCategoryModal = ref(false)
const editingCategory = ref(null)
const categoryForm = useForm({
    name: '',
    icon: '',
    color: '#3b82f6',
    is_active: true,
})

function openCategoryCreate() {
    editingCategory.value = null
    categoryForm.reset()
    categoryForm.clearErrors()
    categoryForm.color = '#3b82f6'
    showCategoryModal.value = true
}

function openCategoryEdit(cat) {
    editingCategory.value = cat
    categoryForm.name = cat.name
    categoryForm.icon = cat.icon || ''
    categoryForm.color = cat.color || '#3b82f6'
    categoryForm.is_active = !!cat.is_active
    categoryForm.clearErrors()
    showCategoryModal.value = true
}

function closeCategoryModal() {
    if (categoryForm.processing) return
    showCategoryModal.value = false
    editingCategory.value = null
    categoryForm.reset()
    categoryForm.clearErrors()
}

function submitCategory() {
    const options = {
        preserveScroll: true,
        onSuccess: () => closeCategoryModal(),
    }

    if (editingCategory.value) {
        categoryForm
            .transform((data) => ({ ...data, _method: 'put' }))
            .post(route('admin.expenses.categories.update', editingCategory.value.id), options)
    } else {
        categoryForm.post(route('admin.expenses.categories.store'), options)
    }
}

/* ---------- Delete Category ---------- */
const deleteCategoryTarget = ref(null)
const deletingCategoryId = ref(null)
const categoryDeleteForm = useForm({})

function confirmDeleteCategory(cat) {
    deleteCategoryTarget.value = cat
}

function doDeleteCategory() {
    if (!deleteCategoryTarget.value) return
    const id = deleteCategoryTarget.value.id
    deletingCategoryId.value = id

    categoryDeleteForm.delete(route('admin.expenses.categories.destroy', id), {
        preserveScroll: true,
        onSuccess: () => { deleteCategoryTarget.value = null },
        onError: (errs) => {
            deleteCategoryTarget.value = null
            pushToast('error', errs.category || 'Could not delete category.')
        },
        onFinish: () => { deletingCategoryId.value = null },
    })
}

/* ---------- Helpers ---------- */
function pageLinkVisibility(link, i) {
    const isEdge = i === 0 || i === props.expenses.links.length - 1
    return isEdge || link.active ? '' : 'hidden sm:inline-block'
}

function onReceiptChange(e) {
    const file = e.target.files?.[0] || null
    expenseForm.receipt = file
    // browser e chhoto kore, tai save fast (ready na hole original-i jabe)
    shrinkImage(file, 1280).then((small) => {
        if (file && expenseForm.receipt === file) expenseForm.receipt = small
    })
}
</script>

<template>
    <Head title="Expenses" />

    <AuthenticatedLayout>
        <div>
            <div class="w-full space-y-5 sm:space-y-6">

                <!-- ============ TOASTS ============ -->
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
                        class="flex items-center gap-3 rounded-xl border px-4 py-3 shadow-md"
                        :class="toast.type === 'success'
                            ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10'
                            : 'border-red-200 bg-red-50 dark:border-red-500/30 dark:bg-red-500/10'"
                        role="alert"
                    >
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
                            <p class="text-sm font-semibold" :class="toast.type === 'success' ? 'text-emerald-800 dark:text-emerald-200' : 'text-red-800 dark:text-red-200'">
                                {{ toast.type === 'success' ? 'Done' : 'Something went wrong' }}
                            </p>
                            <p class="break-words text-sm" :class="toast.type === 'success' ? 'text-emerald-700 dark:text-emerald-300' : 'text-red-700 dark:text-red-300'">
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
                </TransitionGroup>

                <!-- ============ HEADER ============ -->
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight text-stone-900 sm:text-3xl dark:text-white">Expenses</h1>
                        <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Record what you spend and see where the money goes.</p>
                    </div>

                    <button
                        v-if="activeTab === 'expenses'"
                        type="button"
                        @click="openExpenseCreate"
                        class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        Add expense
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="openCategoryCreate"
                        class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        Add category
                    </button>
                </div>

                <!-- ============ TABS ============ -->
                <div class="inline-flex w-full gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-stone-200 sm:w-auto dark:bg-slate-900 dark:ring-slate-700">
                    <button
                        type="button"
                        @click="activeTab = 'expenses'"
                        class="flex-1 whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-none sm:px-6"
                        :class="activeTab === 'expenses'
                            ? 'bg-emerald-700 text-white shadow'
                            : 'text-stone-600 hover:bg-stone-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                    >
                        Expenses
                        <span class="ml-1 text-xs opacity-75">{{ stats.total }}</span>
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'categories'"
                        class="flex-1 whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-none sm:px-6"
                        :class="activeTab === 'categories'
                            ? 'bg-emerald-700 text-white shadow'
                            : 'text-stone-600 hover:bg-stone-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                    >
                        Categories
                        <span class="ml-1 text-xs opacity-75">{{ categories.length }}</span>
                    </button>
                </div>

                <!-- ============ EXPENSES TAB ============ -->
                <div v-if="activeTab === 'expenses'" class="space-y-5">

                    <!-- Today / Week / Month / Pick a date (backend) -->
                    <PeriodTotals :periods="periods" tone="rose" noun="expense" />

                    <!-- Stats -->
                    <div class="grid grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-3">
                        <div class="relative overflow-hidden rounded-3xl bg-emerald-900 p-5 text-white shadow-lg sm:p-6">
                            <div class="pointer-events-none absolute -right-14 top-1/2 h-56 w-56 -translate-y-1/2 rounded-full border-2 border-white/10"></div>
                            <div class="pointer-events-none absolute -right-1 top-1/2 h-20 w-20 -translate-y-1/2 rounded-full border-2 border-white/10"></div>
                            <div class="relative">
                                <p class="text-sm font-medium text-white/80">Spent this month</p>
                                <p class="mt-2 break-words text-3xl font-extrabold tabular-nums tracking-tight sm:text-4xl">{{ taka(stats.this_month) }}</p>
                                <p class="mt-1 text-sm text-white/70">{{ stats.this_month_count }} records</p>
                            </div>
                        </div>

                        <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                            <p class="text-sm font-medium text-stone-600 dark:text-slate-300">Total spent (all time)</p>
                            <p class="mt-2 break-words text-3xl font-extrabold tabular-nums tracking-tight text-rose-600 sm:text-4xl dark:text-rose-400">{{ taka(stats.total_amount) }}</p>
                            <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Across every category</p>
                        </div>

                        <div class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                            <p class="text-sm font-medium text-stone-600 dark:text-slate-300">Total records</p>
                            <p class="mt-2 text-3xl font-extrabold tabular-nums tracking-tight text-stone-900 sm:text-4xl dark:text-white">{{ stats.total }}</p>
                            <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">All time</p>
                        </div>
                    </div>

                    <!-- Category breakdown -->
                    <div v-if="categoryStats && categoryStats.length" class="rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-900">
                        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                            <div>
                                <h3 class="text-base font-semibold text-stone-900 dark:text-white">Spending by category</h3>
                                <p class="text-xs text-stone-500 dark:text-slate-400">Bars compare each category with the biggest one</p>
                            </div>
                            <span class="rounded-full bg-stone-100 px-3 py-1 text-xs font-medium text-stone-600 dark:bg-slate-800 dark:text-slate-300">
                                {{ categoryStats.length }} {{ categoryStats.length === 1 ? 'category' : 'categories' }}
                            </span>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div
                                v-for="cs in categoryStats"
                                :key="cs.expense_category_id"
                                class="rounded-2xl border border-stone-200 p-3.5 dark:border-slate-700"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-xl" :style="{ backgroundColor: (cs.category?.color || '#3b82f6') + '20' }">
                                        {{ cs.category?.icon || '📋' }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold text-stone-800 dark:text-white">{{ cs.category?.name }}</p>
                                        <p class="text-xs text-stone-500 dark:text-slate-400">{{ cs.total }} records</p>
                                    </div>
                                    <p class="shrink-0 text-sm font-bold tabular-nums text-rose-600 dark:text-rose-400">{{ taka(cs.amount) }}</p>
                                </div>
                                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-stone-100 dark:bg-slate-800">
                                    <div
                                        class="h-full rounded-full transition-all duration-700 motion-reduce:transition-none"
                                        :style="{
                                            width: (cs.amount / Math.max(1, ...categoryStats.map((x) => x.amount))) * 100 + '%',
                                            backgroundColor: cs.category?.color || '#3b82f6',
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Filters -->
                    <div class="rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4 dark:border-slate-700 dark:bg-slate-900">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
                            <div class="relative lg:col-span-4">
                                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.45 4.39l3.58 3.58a.75.75 0 1 1-1.06 1.06l-3.58-3.58A7 7 0 0 1 2 9Z" clip-rule="evenodd" />
                                </svg>
                                <input
                                    v-model="search"
                                    type="search"
                                    placeholder="Search by title or note"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 py-2.5 pl-10 pr-3 text-sm text-stone-800 placeholder-stone-400 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:placeholder-slate-500 dark:[color-scheme:dark]"
                                />
                            </div>

                            <select
                                v-model="categoryId"
                                class="rounded-xl border-stone-200 bg-stone-50 px-3.5 py-2.5 text-sm text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 lg:col-span-3 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            >
                                <option value="">All categories</option>
                                <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                    {{ cat.icon }} {{ cat.name }}
                                </option>
                            </select>

                            <label class="block lg:col-span-2">
                                <span class="mb-1 block text-xs text-stone-500 dark:text-slate-400">From</span>
                                <input
                                    v-model="fromDate"
                                    type="date"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-3.5 py-2.5 text-sm text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:[color-scheme:dark]"
                                />
                            </label>
                            <label class="block lg:col-span-2">
                                <span class="mb-1 block text-xs text-stone-500 dark:text-slate-400">To</span>
                                <input
                                    v-model="toDate"
                                    type="date"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-3.5 py-2.5 text-sm text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:[color-scheme:dark]"
                                />
                            </label>

                            <div class="flex items-center justify-between gap-2 sm:col-span-2 lg:col-span-1 lg:justify-end">
                                <select
                                    v-model="perPage"
                                    class="rounded-xl border-stone-200 bg-stone-50 px-3 py-2.5 text-sm font-medium text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    aria-label="Rows per page"
                                    title="Rows per page"
                                >
                                    <option :value="10">10</option>
                                    <option :value="15">15</option>
                                    <option :value="25">25</option>
                                    <option :value="50">50</option>
                                    <option :value="100">100</option>
                                </select>
                            </div>
                        </div>

                        <div v-if="hasActiveFilters" class="mt-3 flex items-center justify-between gap-3 border-t border-stone-100 pt-3 dark:border-slate-800">
                            <p class="text-xs text-stone-500 dark:text-slate-400">Filters are on. The list and totals above reflect them.</p>
                            <button
                                type="button"
                                @click="clearFilters"
                                class="rounded-lg px-3 py-1.5 text-sm font-medium text-emerald-700 transition hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:text-emerald-400 dark:hover:bg-emerald-500/10"
                            >
                                Clear filters
                            </button>
                        </div>
                    </div>

                    <!-- Expense list -->
                    <div class="overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                        <div class="flex items-center justify-between gap-3 border-b border-stone-200 px-4 py-4 sm:px-6 dark:border-slate-700">
                            <div class="flex min-w-0 items-center gap-3">
                                <h2 class="truncate text-base font-semibold text-stone-900 sm:text-lg dark:text-white">All expenses</h2>
                                <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-stone-600 dark:bg-slate-800 dark:text-slate-300">
                                    {{ expenses.total }}
                                </span>
                            </div>
                            <p class="hidden shrink-0 text-xs text-stone-500 sm:block dark:text-slate-400">
                                Showing {{ expenses.from ?? 0 }}–{{ expenses.to ?? 0 }} of {{ expenses.total }}
                            </p>
                        </div>

                        <div v-if="expenses.data.length" class="divide-y divide-stone-100 dark:divide-slate-800">
                            <div
                                v-for="exp in expenses.data"
                                :key="exp.id"
                                class="flex items-center justify-between gap-3 px-4 py-3.5 transition hover:bg-stone-50 sm:gap-4 sm:px-6 dark:hover:bg-slate-800/50"
                            >
                                <div class="flex min-w-0 flex-1 items-center gap-3 sm:gap-4">
                                    <div
                                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl sm:h-12 sm:w-12 sm:text-2xl"
                                        :style="{ backgroundColor: (exp.category?.color || '#3b82f6') + '20' }"
                                    >
                                        {{ exp.category?.icon || '📋' }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-stone-900 sm:text-base dark:text-white">
                                            {{ exp.title }}
                                        </p>
                                        <p class="mt-0.5 truncate text-xs text-stone-500 dark:text-slate-400">
                                            {{ exp.category?.name }} · {{ formatDate(exp.expense_date) }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                                    <p class="mr-1 text-base font-bold tabular-nums text-rose-600 sm:mr-2 sm:text-lg dark:text-rose-400">
                                        {{ taka(exp.amount) }}
                                    </p>
                                    <button
                                        type="button"
                                        v-if="!isManager" @click="openExpenseEdit(exp)"
                                        class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800 dark:hover:text-emerald-400"
                                        title="Edit"
                                        aria-label="Edit expense"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        v-if="!isManager" @click="confirmDeleteExpense(exp)"
                                        :disabled="deletingExpenseId === exp.id"
                                        class="rounded-lg p-2 text-stone-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:opacity-50 dark:hover:bg-red-500/10 dark:hover:text-red-400"
                                        title="Delete"
                                        aria-label="Delete expense"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-else class="px-5 py-14 text-center sm:py-16">
                            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-stone-100 dark:bg-slate-800">
                                <svg class="h-8 w-8 text-stone-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6" />
                                </svg>
                            </div>
                            <p class="mt-5 text-lg font-semibold text-stone-800 dark:text-white">
                                {{ hasActiveFilters ? 'No expenses match these filters' : 'No expenses yet' }}
                            </p>
                            <p class="mx-auto mt-1.5 max-w-xs text-sm text-stone-500 dark:text-slate-400">
                                {{ hasActiveFilters ? 'Try a different search or a wider date range.' : 'Click "Add expense" to record your first one.' }}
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

                        <!-- Pagination -->
                        <div
                            v-if="expenses.total > 0"
                            class="flex flex-col items-center justify-between gap-3 border-t border-stone-200 bg-stone-50 px-4 py-4 sm:flex-row sm:px-5 dark:border-slate-700 dark:bg-slate-900/40"
                        >
                            <p class="text-center text-xs text-stone-500 sm:text-left sm:text-sm dark:text-slate-400">
                                Showing
                                <span class="font-semibold text-stone-800 dark:text-slate-200">{{ expenses.from ?? 0 }}</span>
                                to
                                <span class="font-semibold text-stone-800 dark:text-slate-200">{{ expenses.to ?? 0 }}</span>
                                of
                                <span class="font-semibold text-stone-800 dark:text-slate-200">{{ expenses.total }}</span>
                                results
                            </p>
                            <nav v-if="expenses.last_page > 1" class="flex flex-wrap items-center justify-center gap-1.5">
                                <template v-for="(link, i) in expenses.links" :key="i">
                                    <button
                                        v-if="link.url"
                                        @click="router.get(link.url, {}, { preserveScroll: false })"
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

                <!-- ============ CATEGORIES TAB ============ -->
                <div v-if="activeTab === 'categories'" class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div
                            v-for="cat in categories"
                            :key="cat.id"
                            class="relative overflow-hidden rounded-2xl border border-stone-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900"
                        >
                            <div class="absolute inset-x-0 top-0 h-1.5" :style="{ backgroundColor: cat.color || '#3b82f6' }"></div>

                            <div class="flex items-start justify-between gap-3 pt-1">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl text-3xl"
                                        :style="{ backgroundColor: (cat.color || '#3b82f6') + '20' }"
                                    >
                                        {{ cat.icon || '📋' }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-base font-semibold text-stone-900 dark:text-white">{{ cat.name }}</p>
                                        <p class="mt-0.5 text-xs text-stone-500 dark:text-slate-400">
                                            {{ cat.expenses_count ?? 0 }} expenses
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium"
                                    :class="cat.is_active
                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                                        : 'bg-stone-100 text-stone-500 dark:bg-slate-800 dark:text-slate-400'"
                                >
                                    {{ cat.is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>

                            <div class="mt-4 flex gap-2">
                                <button
                                    type="button"
                                    v-if="!isManager" @click="openCategoryEdit(cat)"
                                    class="flex-1 rounded-lg border border-stone-200 py-2 text-sm font-medium text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    v-if="!isManager" @click="confirmDeleteCategory(cat)"
                                    :disabled="deletingCategoryId === cat.id"
                                    class="flex-1 rounded-lg border border-red-200 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:opacity-50 dark:border-red-500/30 dark:text-red-400 dark:hover:bg-red-500/10"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="!categories.length"
                            class="col-span-full rounded-2xl border-2 border-dashed border-stone-300 p-12 text-center dark:border-slate-600"
                        >
                            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-stone-100 dark:bg-slate-800">
                                <svg class="h-8 w-8 text-stone-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                </svg>
                            </div>
                            <p class="mt-5 text-lg font-semibold text-stone-800 dark:text-white">No categories yet</p>
                            <p class="mx-auto mt-1.5 max-w-xs text-sm text-stone-500 dark:text-slate-400">
                                Click "Add category" to create your first one. You need at least one before adding expenses.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ EXPENSE MODAL ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="showExpenseModal" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="closeExpenseModal"></div>

                <div class="modal-pop relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="sticky top-0 z-10 h-1.5 w-full bg-emerald-700"></div>

                    <div class="p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:p-8">
                        <div class="mb-5 flex items-start justify-between gap-4">
                            <div>
                                <h2 class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">
                                    {{ editingExpense ? 'Edit expense' : 'Add expense' }}
                                </h2>
                                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                                    {{ editingExpense ? 'Update this expense record.' : 'Fields marked * are required.' }}
                                </p>
                            </div>
                            <button type="button" @click="closeExpenseModal" class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="Close">
                                ✕
                            </button>
                        </div>

                        <form @submit.prevent="submitExpense" class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Category *</label>
                                <select
                                    v-model="expenseForm.expense_category_id"
                                    required
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                >
                                    <option value="" disabled>Select a category</option>
                                    <option v-for="cat in categories.filter(c => c.is_active)" :key="cat.id" :value="cat.id">
                                        {{ cat.icon }} {{ cat.name }}
                                    </option>
                                </select>
                                <p v-if="expenseForm.errors.expense_category_id" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ expenseForm.errors.expense_category_id }}</p>
                            </div>

                            <!-- Staff Salary: staff select + designation -->
                            <div v-if="isStaffSalary" class="space-y-4">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Staff *</label>
                                    <select
                                        v-model="expenseForm.staff_id"
                                        required
                                        class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                    >
                                        <option value="" disabled>Select a staff</option>
                                        <option v-for="s in staff" :key="s.id" :value="s.id">
                                            {{ s.name }}
                                        </option>
                                    </select>
                                </div>

                                <div v-if="selectedStaff">
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Designation</label>
                                    <input
                                        :value="selectedStaff.designation || '—'"
                                        type="text"
                                        readonly
                                        class="w-full cursor-not-allowed rounded-xl border-stone-200 bg-stone-100 px-4 py-3 text-sm text-stone-700 focus:border-emerald-600 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200"
                                    />
                                </div>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Title *</label>
                                <input
                                    v-model="expenseForm.title"
                                    type="text"
                                    placeholder="e.g. January electricity bill"
                                    required
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:placeholder:text-slate-500"
                                />
                                <p v-if="expenseForm.errors.title" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ expenseForm.errors.title }}</p>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Amount (৳) *</label>
                                    <input
                                        v-model="expenseForm.amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                        class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm font-semibold text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                    />
                                    <p v-if="expenseForm.errors.amount" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ expenseForm.errors.amount }}</p>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Date *</label>
                                    <input
                                        v-model="expenseForm.expense_date"
                                        type="date"
                                        required
                                        class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]"
                                    />
                                    <p v-if="expenseForm.errors.expense_date" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ expenseForm.errors.expense_date }}</p>
                                </div>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Note <span class="font-normal text-stone-400">(optional)</span></label>
                                <textarea
                                    v-model="expenseForm.note"
                                    rows="2"
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:placeholder:text-slate-500"
                                ></textarea>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Receipt photo <span class="font-normal text-stone-400">(optional)</span></label>
                                <input
                                    type="file"
                                    accept="image/*"
                                    @change="onReceiptChange"
                                    class="w-full rounded-xl border border-dashed border-stone-300 bg-stone-50 px-3 py-2.5 text-sm text-stone-700 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-emerald-800 dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:file:bg-emerald-500/20 dark:file:text-emerald-300"
                                />
                            </div>

                            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row">
                                <button
                                    type="button"
                                    @click="closeExpenseModal"
                                    :disabled="expenseForm.processing"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:opacity-60 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="expenseForm.processing"
                                    class="w-full rounded-xl bg-emerald-700 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:flex-[1.4] dark:focus-visible:ring-offset-slate-900"
                                >
                                    <span class="flex items-center justify-center gap-2">
                                        <svg v-if="expenseForm.processing" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                        </svg>
                                        {{ expenseForm.processing ? 'Saving…' : (editingExpense ? 'Update expense' : 'Save expense') }}
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ============ CATEGORY MODAL ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="showCategoryModal" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="closeCategoryModal"></div>

                <div class="modal-pop relative max-h-[92vh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="sticky top-0 z-10 h-1.5 w-full" :style="{ backgroundColor: categoryForm.color || '#047857' }"></div>

                    <div class="p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:p-8">
                        <div class="mb-5 flex items-start justify-between gap-4">
                            <div>
                                <h2 class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">
                                    {{ editingCategory ? 'Edit category' : 'Add category' }}
                                </h2>
                                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
                                    {{ editingCategory ? 'Update category details.' : 'Group your expenses, like Rent or Electricity.' }}
                                </p>
                            </div>
                            <button type="button" @click="closeCategoryModal" class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="Close">
                                ✕
                            </button>
                        </div>

                        <form @submit.prevent="submitCategory" class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Name *</label>
                                <input
                                    v-model="categoryForm.name"
                                    type="text"
                                    placeholder="e.g. Electricity bill"
                                    required
                                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:placeholder:text-slate-500"
                                />
                                <p v-if="categoryForm.errors.name" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ categoryForm.errors.name }}</p>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Icon (emoji)</label>
                                    <input
                                        v-model="categoryForm.icon"
                                        type="text"
                                        placeholder="💡"
                                        maxlength="4"
                                        class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-2.5 text-center text-2xl focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Color</label>
                                    <input
                                        v-model="categoryForm.color"
                                        type="color"
                                        class="h-[52px] w-full cursor-pointer rounded-xl border-stone-200 bg-stone-50 dark:border-slate-700 dark:bg-slate-800"
                                    />
                                </div>
                            </div>

                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-800">
                                <div>
                                    <p class="text-sm font-semibold text-stone-700 dark:text-slate-200">Active</p>
                                    <p class="text-xs text-stone-500 dark:text-slate-400">Inactive categories can't be picked for new expenses</p>
                                </div>
                                <input v-model="categoryForm.is_active" type="checkbox" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500" />
                            </label>

                            <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row">
                                <button
                                    type="button"
                                    @click="closeCategoryModal"
                                    :disabled="categoryForm.processing"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:opacity-60 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="categoryForm.processing"
                                    class="w-full rounded-xl bg-emerald-700 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:flex-[1.4] dark:focus-visible:ring-offset-slate-900"
                                >
                                    <span class="flex items-center justify-center gap-2">
                                        <svg v-if="categoryForm.processing" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                        </svg>
                                        {{ categoryForm.processing ? 'Saving…' : (editingCategory ? 'Update category' : 'Create category') }}
                                    </span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ============ DELETE EXPENSE MODAL ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="deleteExpenseTarget" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="deleteExpenseTarget = null"></div>

                <div class="modal-pop relative w-full max-w-md rounded-t-3xl bg-white p-6 text-center shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-300">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-bold tracking-tight text-stone-900 sm:text-xl dark:text-white">Delete this expense?</h3>
                    <p class="mt-2 text-sm leading-relaxed text-stone-500 dark:text-slate-400">
                        <span class="font-semibold text-stone-800 dark:text-slate-100">"{{ deleteExpenseTarget.title }}"</span> will be removed for good. This can't be undone.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row">
                        <button @click="deleteExpenseTarget = null" class="w-full rounded-xl border border-stone-300 bg-white py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                            Keep it
                        </button>
                        <button
                            @click="doDeleteExpense"
                            :disabled="!!deletingExpenseId"
                            class="w-full rounded-xl bg-red-600 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-red-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:flex-1 dark:focus-visible:ring-offset-slate-900"
                        >
                            {{ deletingExpenseId ? 'Deleting…' : 'Delete expense' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ============ DELETE CATEGORY MODAL ============ -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="deleteCategoryTarget" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-stone-950/60" @click="deleteCategoryTarget = null"></div>

                <div class="modal-pop relative w-full max-w-md rounded-t-3xl bg-white p-6 text-center shadow-2xl sm:rounded-3xl dark:bg-slate-900">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-500/15 dark:text-red-300">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-bold tracking-tight text-stone-900 sm:text-xl dark:text-white">Delete this category?</h3>
                    <p class="mt-2 text-sm leading-relaxed text-stone-500 dark:text-slate-400">
                        <span class="font-semibold text-stone-800 dark:text-slate-100">"{{ deleteCategoryTarget.name }}"</span> will be removed for good. A category that already has expenses can't be deleted.
                    </p>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row">
                        <button @click="deleteCategoryTarget = null" class="w-full rounded-xl border border-stone-300 bg-white py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-1 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                            Keep it
                        </button>
                        <button
                            @click="doDeleteCategory"
                            :disabled="!!deletingCategoryId"
                            class="w-full rounded-xl bg-red-600 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-red-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:flex-1 dark:focus-visible:ring-offset-slate-900"
                        >
                            {{ deletingCategoryId ? 'Deleting…' : 'Delete category' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>

<style scoped>
@keyframes modal-pop {
    from { opacity: 0; transform: translateY(16px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.modal-pop {
    animation: modal-pop 0.28s cubic-bezier(0.16, 1, 0.3, 1) both;
}

@media (prefers-reduced-motion: reduce) {
    .modal-pop {
        animation: none;
    }
}
</style>