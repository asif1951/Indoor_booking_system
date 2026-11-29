<script setup>
import { computed, ref } from 'vue'
import { useForm, router, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  slots: { type: Array, default: () => [] },
  stats: {
    type: Object,
    default: () => ({ total_slots: 0, active_slots: 0 }),
  },
  grounds: { type: Array, default: () => [] },
  selectedGroundId: { type: Number, default: null },
})

/* ───────────── Ground ───────────── */
const selectedGround = computed(() => props.grounds.find((g) => g.id === props.selectedGroundId) || null)

function selectGround(id) {
  if (id === props.selectedGroundId) return
  router.get(route('admin.slots.index'), { ground: id }, { preserveScroll: true, replace: true })
}

/* ───────────── Helpers ───────────── */
const timeCache = new Map()

function formatTime(timeString) {
  if (!timeString) return ''
  if (timeCache.has(timeString)) return timeCache.get(timeString)

  const [hours, minutes] = timeString.split(':')
  const h = parseInt(hours, 10)
  const ampm = h >= 12 ? 'PM' : 'AM'
  const formattedHours = h % 12 || 12
  const result = `${formattedHours}:${minutes} ${ampm}`
  timeCache.set(timeString, result)
  return result
}

const formatPrice = (price) =>
  Number(price).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })

/* ───────────── Stats (props সরাসরি) ───────────── */
const totalSlots = computed(() => props.stats.total_slots)
const activeSlots = computed(() => props.stats.active_slots)
const inactiveSlots = computed(() => props.stats.total_slots - props.stats.active_slots)

/* ───────────── ⚡ Pre-formatted slots ───────────── */
const formattedSlots = computed(() =>
  props.slots.map((slot) => ({
    ...slot,
    startLabel: formatTime(slot.start_time),
    endLabel: formatTime(slot.end_time),
    priceLabel: formatPrice(slot.price),
  }))
)

/* ───────────── Toast ───────────── */
const toast = ref({ show: false, message: '', type: 'success' })
let toastTimeout = null

const showToast = (message, type = 'success') => {
  toast.value = { show: true, message, type }
  if (toastTimeout) clearTimeout(toastTimeout)
  toastTimeout = setTimeout(() => { toast.value.show = false }, 3000)
}

/* ───────────── Create Modal ───────────── */
const isCreateModalOpen = ref(false)

const createForm = useForm({
  ground_id: props.selectedGroundId,
  start_time: '09:00',
  end_time: '10:00',
  price: 600,
})

function openCreateModal() {
  createForm.clearErrors()
  createForm.ground_id = props.selectedGroundId
  isCreateModalOpen.value = true
}

function closeCreateModal() {
  isCreateModalOpen.value = false
  createForm.clearErrors()
}

function createSlot() {
  createForm.post(route('admin.slots.store'), {
    preserveScroll: true,
    onSuccess: () => {
      closeCreateModal()
      createForm.reset('start_time', 'end_time', 'price')
      showToast('Slot created successfully!')
    },
    onError: (errors) => {
      const msg = Object.values(errors)[0] || 'Failed to create slot.'
      showToast(msg, 'error')
    },
  })
}

/* ───────────── Edit Modal ───────────── */
const isEditModalOpen = ref(false)
const editingSlotId = ref(null)

const editForm = useForm({
  start_time: '',
  end_time: '',
  price: 0,
  is_active: true,
})

function openEditModal(slot) {
  editingSlotId.value = slot.id
  editForm.start_time = slot.start_time.substring(0, 5)
  editForm.end_time = slot.end_time.substring(0, 5)
  editForm.price = slot.price
  editForm.is_active = Boolean(slot.is_active)
  editForm.clearErrors()
  isEditModalOpen.value = true
}

function closeEditModal() {
  isEditModalOpen.value = false
  editingSlotId.value = null
  editForm.reset()
  editForm.clearErrors()
}

function updateSlot() {
  editForm.patch(route('admin.slots.update', editingSlotId.value), {
    preserveScroll: true,
    onSuccess: () => {
      closeEditModal()
      showToast('Slot updated successfully!')
    },
    onError: (errors) => {
      const msg = Object.values(errors)[0] || 'Failed to update slot.'
      showToast(msg, 'error')
    },
  })
}

/* ───────────── Deactivate / Delete / Toggle ───────────── */
function deactivateSlot(id) {
  if (confirm('Are you sure you want to deactivate this slot?')) {
    router.delete(route('admin.slots.destroy', id), {
      preserveScroll: true,
      onSuccess: () => {
        showToast('Slot deactivated successfully!')
        if (editingSlotId.value === id) closeEditModal()
      },
      onError: (errors) => {
        const msg = Object.values(errors)[0] || 'Failed to deactivate slot.'
        showToast(msg, 'error')
      },
    })
  }
}

function deleteSlot(id) {
  if (confirm('Are you sure you want to permanently delete this slot? This action cannot be undone.')) {
    router.delete(route('admin.slots.permanent-delete', id), {
      preserveScroll: true,
      onSuccess: () => {
        showToast('Slot deleted permanently!')
        if (editingSlotId.value === id) closeEditModal()
      },
      onError: (errors) => {
        const msg = Object.values(errors)[0] || 'Failed to delete slot.'
        showToast(msg, 'error')
      },
    })
  }
}

function toggleStatus(slot) {
  router.patch(route('admin.slots.update', slot.id), {
    start_time: slot.start_time.substring(0, 5),
    end_time: slot.end_time.substring(0, 5),
    price: slot.price,
    is_active: !slot.is_active,
  }, {
    preserveScroll: true,
    onSuccess: () => showToast(`Slot marked as ${!slot.is_active ? 'Active' : 'Inactive'}.`),
    onError: (errors) => {
      const msg = Object.values(errors)[0] || 'Failed to update status.'
      showToast(msg, 'error')
    },
  })
}

/* ───────────── Bulk Activate / Deactivate ───────────── */
function bulkStatus(isActive) {
  const verb = isActive ? 'activate' : 'deactivate'
  if (!confirm(`Do you want to ${verb} all slots?`)) return

  router.post(route('admin.slots.bulk-status'), { is_active: isActive, ground_id: props.selectedGroundId }, {
    preserveScroll: true,
    onSuccess: (page) => showToast(page?.props?.flash?.success || 'Slots updated.'),
    onError: (errors) => {
      const msg = Object.values(errors)[0] || 'Failed to update slots.'
      showToast(msg, 'error')
    },
  })
}
</script>

<template>
  <AuthenticatedLayout>
    <!-- Toast -->
    <Transition
      enter-active-class="transition ease-out duration-300"
      enter-from-class="transform opacity-0 -translate-y-2"
      enter-to-class="transform opacity-100 translate-y-0"
      leave-active-class="transition ease-in duration-200"
      leave-from-class="transform opacity-100 translate-y-0"
      leave-to-class="transform opacity-0 -translate-y-2"
    >
      <div
        v-if="toast.show"
        class="fixed inset-x-3 top-4 z-[60] flex items-center gap-3 rounded-xl border px-4 py-3 text-sm font-medium shadow-lg sm:inset-x-auto sm:right-5 sm:top-5 sm:max-w-sm"
        :class="toast.type === 'success'
          ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-950 dark:text-emerald-300'
          : 'border-red-200 bg-red-50 text-red-800 dark:border-red-500/30 dark:bg-red-950 dark:text-red-300'"
        role="alert"
      >
        <div
          class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-white"
          :class="toast.type === 'success' ? 'bg-emerald-600' : 'bg-red-600'"
        >
          <svg v-if="toast.type === 'success'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
          </svg>
          <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01" />
          </svg>
        </div>
        <span class="min-w-0 break-words">{{ toast.message }}</span>
      </div>
    </Transition>

    <div class="w-full space-y-5 sm:space-y-6">
      <!-- Page header -->
      <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold tracking-tight text-stone-900 sm:text-3xl dark:text-white">Manage slots</h1>
          <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">
            Set the time and price for each slot. Customers pick from the active slots.
          </p>
        </div>

        <button
          type="button"
          @click="openCreateModal()"
          class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus-visible:ring-offset-slate-950"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
          </svg>
          Add slot
        </button>
      </div>

      <!-- Ground selector (ground thakle) -->
      <div v-if="grounds.length" class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
        <button
          v-for="g in grounds"
          :key="g.id"
          type="button"
          @click="selectGround(g.id)"
          class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
          :class="g.id === selectedGroundId
            ? 'border-emerald-700 bg-emerald-700 text-white shadow-sm'
            : 'border-stone-200 bg-white text-stone-700 hover:bg-stone-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800'"
        >
          {{ g.name }}
          <span v-if="!g.is_active" class="ml-1 text-xs font-normal opacity-70">(inactive)</span>
        </button>
      </div>
      <!-- Ground na thakle: ground chhara slot create hobe -->
      <div
        v-else
        class="rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm font-medium text-sky-800 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300"
      >
        Ekhono kono ground nai, tai slot ground chhara create hobe. Ground add korle
        <Link :href="route('admin.grounds.index')" class="font-bold underline">Manage Grounds</Link>
        theke add koro, tarpor thekei slot ground er under e create korte hobe.
      </div>

      <!-- Summary -->
      <div class="grid grid-cols-3 gap-3 sm:gap-4">
        <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-700 dark:bg-slate-900">
          <p class="text-xs font-medium text-stone-500 sm:text-sm dark:text-slate-400">Total slots</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-stone-900 sm:text-3xl dark:text-white">{{ totalSlots }}</p>
        </div>
        <div class="rounded-2xl bg-emerald-900 p-4 text-white shadow-sm sm:p-5">
          <p class="text-xs font-medium text-white/75 sm:text-sm">Active</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums sm:text-3xl">{{ activeSlots }}</p>
        </div>
        <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-700 dark:bg-slate-900">
          <p class="text-xs font-medium text-stone-500 sm:text-sm dark:text-slate-400">Inactive</p>
          <p class="mt-1 text-2xl font-extrabold tabular-nums text-stone-900 sm:text-3xl dark:text-white">{{ inactiveSlots }}</p>
        </div>
      </div>

      <!-- Bulk actions -->
      <div v-if="formattedSlots.length" class="flex flex-wrap items-center justify-end gap-2">
        <button
          v-if="activeSlots < totalSlots"
          type="button"
          @click="bulkStatus(true)"
          class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 px-3 py-2 text-sm font-medium text-emerald-700 transition hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:border-emerald-500/30 dark:text-emerald-300 dark:hover:bg-emerald-500/10"
        >
          Activate all
        </button>
        <button
          v-if="activeSlots > 0"
          type="button"
          @click="bulkStatus(false)"
          class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 px-3 py-2 text-sm font-medium text-amber-700 transition hover:bg-amber-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-amber-500/30 dark:text-amber-300 dark:hover:bg-amber-500/10"
        >
          Deactivate all
        </button>
      </div>

      <!-- Slots grid -->
      <div v-if="formattedSlots.length" class="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3">
        <article
          v-for="slot in formattedSlots"
          :key="slot.id"
          v-memo="[slot.is_active, slot.startLabel, slot.endLabel, slot.priceLabel]"
          class="relative overflow-hidden rounded-2xl border p-4 transition hover:shadow-md"
          :class="slot.is_active
            ? 'border-stone-200 bg-white dark:border-slate-700 dark:bg-slate-800'
            : 'border-dashed border-stone-300 bg-stone-50 dark:border-slate-600 dark:bg-slate-900/40'"
        >
          <div
            class="absolute inset-y-0 left-0 w-1"
            :class="slot.is_active ? 'bg-emerald-600' : 'bg-stone-300 dark:bg-slate-600'"
          ></div>

          <div class="flex items-start justify-between gap-2 pl-2">
            <div :class="slot.is_active ? '' : 'opacity-60'">
              <p class="text-base font-bold text-stone-900 dark:text-white">
                {{ slot.startLabel }}
                <span class="font-normal text-stone-400">to</span>
                {{ slot.endLabel }}
              </p>
              <p class="mt-1 text-xl font-extrabold tabular-nums text-emerald-700 dark:text-emerald-400">
                ৳{{ slot.priceLabel }}
              </p>
            </div>

            <button
              type="button"
              @click="toggleStatus(slot)"
              class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
              :class="slot.is_active
                ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300'
                : 'bg-stone-200 text-stone-600 hover:bg-stone-300 dark:bg-slate-700 dark:text-slate-300'"
              :title="slot.is_active ? 'Click to make inactive' : 'Click to make active'"
            >
              <span class="h-1.5 w-1.5 rounded-full" :class="slot.is_active ? 'bg-emerald-500' : 'bg-stone-400'"></span>
              {{ slot.is_active ? 'Active' : 'Inactive' }}
            </button>
          </div>

          <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-stone-100 pl-2 pt-3 dark:border-slate-700">
            <button
              type="button"
              @click="openEditModal(slot)"
              class="rounded-lg border border-stone-200 px-3 py-1.5 text-xs font-semibold text-stone-700 transition hover:bg-stone-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
            >
              Edit
            </button>

            <button
              v-if="slot.is_active"
              type="button"
              @click="deactivateSlot(slot.id)"
              class="rounded-lg border border-amber-200 px-3 py-1.5 text-xs font-semibold text-amber-700 transition hover:bg-amber-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:border-amber-500/30 dark:text-amber-300 dark:hover:bg-amber-500/10"
            >
              Deactivate
            </button>

            <button
              type="button"
              @click="deleteSlot(slot.id)"
              class="ml-auto rounded-lg px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:text-red-400 dark:hover:bg-red-500/10"
            >
              Delete
            </button>
          </div>
        </article>
      </div>

      <!-- Empty state -->
      <div
        v-else
        class="rounded-3xl border-2 border-dashed border-stone-300 bg-white py-16 text-center dark:border-slate-600 dark:bg-slate-900"
      >
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-stone-100 text-3xl text-stone-400 dark:bg-slate-800">◷</div>
        <p class="mt-5 text-lg font-semibold text-stone-800 dark:text-white">No slots yet</p>
        <p class="mx-auto mt-1.5 max-w-xs text-sm text-stone-500 dark:text-slate-400">Create a time slot to get started.</p>
        <button
          type="button"
          @click="openCreateModal()"
          class="mt-5 inline-block rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
        >
          Add slot
        </button>
      </div>
    </div>

    <!-- Create Modal -->
    <Transition
      enter-active-class="transition ease-out duration-200"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition ease-in duration-150"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div v-if="isCreateModalOpen" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
        <div class="absolute inset-0 bg-stone-950/60" @click="closeCreateModal"></div>

        <div class="modal-pop relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900">
          <div class="sticky top-0 z-10 h-1.5 w-full bg-emerald-700"></div>

          <div class="flex items-start justify-between gap-4 px-5 pt-5 sm:px-8 sm:pt-7">
            <div>
              <h3 class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">Add slot</h3>
              <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Set a start time, end time and a price.</p>
            </div>
            <button type="button" @click="closeCreateModal" class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800" aria-label="Close">✕</button>
          </div>

          <form @submit.prevent="createSlot">
            <div class="space-y-4 px-5 py-5 sm:px-8">
              <!-- Ground select shudhu ground thakle dekhabe (ground thakle lagbei) -->
              <div v-if="grounds.length">
                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Ground</label>
                <select
                  v-model="createForm.ground_id"
                  required
                  class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                >
                  <option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
                <p v-if="createForm.errors.ground_id" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ createForm.errors.ground_id }}</p>
              </div>

              <div class="grid grid-cols-2 gap-3">
                <div>
                  <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Start time</label>
                  <input
                    v-model="createForm.start_time"
                    type="time"
                    required
                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]"
                  />
                  <p v-if="createForm.errors.start_time" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ createForm.errors.start_time }}</p>
                </div>

                <div>
                  <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">End time</label>
                  <input
                    v-model="createForm.end_time"
                    type="time"
                    required
                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]"
                  />
                  <p v-if="createForm.errors.end_time" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ createForm.errors.end_time }}</p>
                </div>
              </div>

              <p v-if="createForm.start_time && createForm.end_time" class="flex items-center gap-1.5 text-sm font-medium text-emerald-700 dark:text-emerald-400">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ formatTime(createForm.start_time) }} to {{ formatTime(createForm.end_time) }}
              </p>

              <div>
                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Price (৳)</label>
                <input
                  v-model="createForm.price"
                  type="number"
                  min="0"
                  step="0.01"
                  required
                  class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                />
                <p v-if="createForm.errors.price" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ createForm.errors.price }}</p>
              </div>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-stone-200 bg-stone-50 px-5 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:flex-row sm:justify-end sm:px-8 dark:border-slate-700 dark:bg-slate-900/30">
              <button
                type="button"
                @click="closeCreateModal"
                class="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:w-auto dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="createForm.processing"
                class="w-full rounded-xl bg-emerald-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto dark:focus-visible:ring-offset-slate-900"
              >
                {{ createForm.processing ? 'Saving...' : 'Create slot' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Transition>

    <!-- Edit Modal -->
    <Transition
      enter-active-class="transition ease-out duration-200"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition ease-in duration-150"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div v-if="isEditModalOpen" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
        <div class="absolute inset-0 bg-stone-950/60" @click="closeEditModal"></div>

        <div class="modal-pop relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl dark:bg-slate-900">
          <div class="sticky top-0 z-10 h-1.5 w-full bg-emerald-700"></div>

          <div class="flex items-start justify-between gap-4 px-5 pt-5 sm:px-8 sm:pt-7">
            <div>
              <h3 class="text-xl font-bold tracking-tight text-stone-900 dark:text-white">Edit slot</h3>
              <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Change the time, price or status.</p>
            </div>
            <button type="button" @click="closeEditModal" class="rounded-lg p-2 text-stone-400 transition hover:bg-stone-100 hover:text-stone-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-800" aria-label="Close">✕</button>
          </div>

          <form @submit.prevent="updateSlot">
            <div class="space-y-4 px-5 py-5 sm:px-8">
              <div class="grid grid-cols-2 gap-3">
                <div>
                  <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Start time</label>
                  <input
                    v-model="editForm.start_time"
                    type="time"
                    required
                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]"
                  />
                  <p v-if="editForm.errors.start_time" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ editForm.errors.start_time }}</p>
                </div>

                <div>
                  <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">End time</label>
                  <input
                    v-model="editForm.end_time"
                    type="time"
                    required
                    class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base text-stone-800 [color-scheme:light] focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:[color-scheme:dark]"
                  />
                  <p v-if="editForm.errors.end_time" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ editForm.errors.end_time }}</p>
                </div>
              </div>

              <p v-if="editForm.start_time && editForm.end_time" class="flex items-center gap-1.5 text-sm font-medium text-emerald-700 dark:text-emerald-400">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ formatTime(editForm.start_time) }} to {{ formatTime(editForm.end_time) }}
              </p>

              <div>
                <label class="mb-1.5 block text-sm font-medium text-stone-700 dark:text-slate-300">Price (৳)</label>
                <input
                  v-model="editForm.price"
                  type="number"
                  min="0"
                  step="0.01"
                  required
                  class="w-full rounded-xl border-stone-200 bg-stone-50 px-4 py-3 text-base font-semibold text-stone-800 focus:border-emerald-600 focus:bg-white focus:ring-emerald-600 sm:text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                />
                <p v-if="editForm.errors.price" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ editForm.errors.price }}</p>
              </div>

              <!-- Status Toggle -->
              <div class="flex items-center justify-between gap-3 rounded-xl border border-stone-200 bg-stone-50 p-3.5 dark:border-slate-700 dark:bg-slate-800">
                <div>
                  <p class="text-sm font-semibold text-stone-800 dark:text-white">
                    {{ editForm.is_active ? 'Active' : 'Inactive' }}
                  </p>
                  <p class="text-xs text-stone-500 dark:text-slate-400">
                    {{ editForm.is_active ? 'Customers can book this slot' : 'Hidden from customers' }}
                  </p>
                </div>
                <button
                  type="button"
                  @click="editForm.is_active = !editForm.is_active"
                  class="relative inline-flex h-7 w-12 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900"
                  :class="editForm.is_active ? 'bg-emerald-600' : 'bg-stone-300 dark:bg-slate-600'"
                  role="switch"
                  :aria-checked="editForm.is_active"
                  aria-label="Slot status"
                >
                  <span
                    aria-hidden="true"
                    class="pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                    :class="editForm.is_active ? 'translate-x-5' : 'translate-x-0'"
                  ></span>
                </button>
              </div>
              <p v-if="editForm.errors.is_active" class="text-xs font-medium text-red-600 dark:text-red-400">{{ editForm.errors.is_active }}</p>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-stone-200 bg-stone-50 px-5 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:flex-row sm:justify-end sm:px-8 dark:border-slate-700 dark:bg-slate-900/30">
              <button
                type="button"
                @click="closeEditModal"
                class="w-full rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-700 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:w-auto dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="editForm.processing"
                class="w-full rounded-xl bg-emerald-700 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto dark:focus-visible:ring-offset-slate-900"
              >
                {{ editForm.processing ? 'Saving...' : 'Update slot' }}
              </button>
            </div>
          </form>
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
  .modal-pop { animation: none; }
}
</style>