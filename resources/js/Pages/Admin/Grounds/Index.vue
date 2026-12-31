<script setup>
import { ref, watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  grounds: { type: Object, required: true },
  filters: { type: Object, default: () => ({ search: '', status: '', per_page: 10 }) },
  stats: { type: Object, default: () => ({ total: 0, active: 0, inactive: 0 }) },
})

/* ---------- filters (backend) ---------- */
const search = ref(props.filters.search ?? '')
const status = ref(props.filters.status ?? '')
const perPage = ref(props.filters.per_page ?? 10)

const hasFilters = () => search.value !== '' || status.value !== ''

const fetchGrounds = () => {
  router.get(
    route('admin.grounds.index'),
    {
      search: search.value || undefined,
      status: status.value || undefined,
      per_page: perPage.value !== 10 ? perPage.value : undefined,
    },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      // ⚡ shudhu dorkari data reload hobe (stats lagbe na)
      only: ['grounds', 'filters'],
    }
  )
}

let timer = null
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(fetchGrounds, 350)
})
watch([status, perPage], fetchGrounds)

const setStatus = (v) => (status.value = v)

const clearFilters = () => {
  search.value = ''
  status.value = ''
}

/* ---------- players presets ---------- */
const playerPresets = ['5 v 5', '6 v 6', '7 v 7', '8 v 8', '11 v 11']

/* ---------- create ---------- */
const createForm = useForm({ name: '', location: '', players: '5 v 5', is_active: true })

const createGround = () => {
  createForm.post(route('admin.grounds.store'), {
    preserveScroll: true,
    onSuccess: () => createForm.reset(),
  })
}

/* ---------- edit ---------- */
const editingId = ref(null)
const editForm = useForm({ name: '', location: '', players: '', is_active: true })

const startEdit = (g) => {
  editingId.value = g.id
  editForm.name = g.name
  editForm.location = g.location ?? ''
  editForm.players = g.players ?? ''
  editForm.is_active = !!g.is_active
  editForm.clearErrors()
}

const saveEdit = (g) => {
  editForm.put(route('admin.grounds.update', g.id), {
    preserveScroll: true,
    onSuccess: () => (editingId.value = null),
  })
}

const toggleActive = (g) => {
  router.put(
    route('admin.grounds.update', g.id),
    { name: g.name, is_active: !g.is_active },
    { preserveScroll: true }
  )
}

/* ---------- delete ---------- */
const deleting = ref(null)

const confirmDelete = () => {
  router.delete(route('admin.grounds.destroy', deleting.value.id), {
    preserveScroll: true,
    onFinish: () => (deleting.value = null),
  })
}

const statusTabs = [
  { value: '', label: 'All' },
  { value: 'active', label: 'Active' },
  { value: 'inactive', label: 'Inactive' },
]
</script>

<template>
  <Head title="Manage Grounds" />

  <AuthenticatedLayout>
    <div class="w-full space-y-5">
      <!-- Header -->
      <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-extrabold tracking-tight text-slate-800 dark:text-white">Manage Grounds</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">
          Protekta ground er alada slot ar booking thakbe.
        </p>
      </div>

      <!-- Stats -->
      <div class="grid grid-cols-3 gap-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
          <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total</p>
          <p class="mt-1 text-2xl font-extrabold text-slate-800 dark:text-white">{{ stats.total }}</p>
        </div>
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm dark:border-emerald-500/30 dark:bg-emerald-500/10">
          <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Active</p>
          <p class="mt-1 text-2xl font-extrabold text-emerald-700 dark:text-emerald-300">{{ stats.active }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800/60">
          <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Inactive</p>
          <p class="mt-1 text-2xl font-extrabold text-slate-600 dark:text-slate-300">{{ stats.inactive }}</p>
        </div>
      </div>

      <!-- Add ground -->
      <form
        class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-5"
        @submit.prevent="createGround"
      >
        <label class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-200">Add new ground</label>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <input
            v-model="createForm.name"
            type="text"
            placeholder="e.g. Ground 1"
            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-800 placeholder-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
          />
          <input
            v-model="createForm.location"
            type="text"
            placeholder="Location e.g. Dhanmondi, Dhaka"
            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-800 placeholder-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
          />
          <input
            v-model="createForm.players"
            type="text"
            list="ground-players-list"
            placeholder="Players e.g. 5 v 5"
            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-800 placeholder-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white sm:w-44"
          />
          <label class="flex shrink-0 cursor-pointer items-center gap-2 text-sm font-medium text-slate-600 dark:text-slate-300">
            <input
              v-model="createForm.is_active"
              type="checkbox"
              class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900"
            />
            Active
          </label>
          <button
            type="submit"
            :disabled="createForm.processing || !createForm.name.trim() || !createForm.location.trim() || !createForm.players.trim()"
            class="shrink-0 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-60"
          >
            + Add ground
          </button>
        </div>

        <datalist id="ground-players-list">
          <option v-for="p in playerPresets" :key="p" :value="p" />
        </datalist>

        <div class="mt-3 flex flex-wrap items-center gap-2">
          <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Players:</span>
          <button
            v-for="p in playerPresets"
            :key="p"
            type="button"
            class="rounded-full px-3 py-1 text-xs font-bold ring-1 transition"
            :class="createForm.players === p
              ? 'bg-brand-600 text-white ring-brand-600'
              : 'bg-slate-50 text-slate-600 ring-slate-200 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-600 dark:hover:bg-slate-700'"
            @click="createForm.players = p"
          >
            {{ p }}
          </button>
        </div>

        <p v-if="createForm.errors.name" class="mt-2 text-xs font-semibold text-rose-500">{{ createForm.errors.name }}</p>
        <p v-if="createForm.errors.location" class="mt-2 text-xs font-semibold text-rose-500">{{ createForm.errors.location }}</p>
        <p v-if="createForm.errors.players" class="mt-2 text-xs font-semibold text-rose-500">{{ createForm.errors.players }}</p>
      </form>

      <!-- Delete error -->
      <p
        v-if="$page.props.errors?.ground"
        class="rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-600 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30"
      >
        {{ $page.props.errors.ground }}
      </p>

      <!-- List card -->
      <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
        <!-- Toolbar -->
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 dark:border-slate-700 md:flex-row md:items-center md:justify-between">
          <div class="relative w-full md:max-w-xs">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor">
              <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
            </svg>
            <input
              v-model="search"
              type="text"
              placeholder="Search ground..."
              class="w-full rounded-xl border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-800 placeholder-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
            />
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-slate-900">
              <button
                v-for="t in statusTabs"
                :key="t.value"
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-bold transition"
                :class="status === t.value
                  ? 'bg-white text-brand-600 shadow-sm dark:bg-slate-700 dark:text-white'
                  : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'"
                @click="setStatus(t.value)"
              >
                {{ t.label }}
              </button>
            </div>

            <button
              v-if="hasFilters()"
              type="button"
              class="rounded-lg px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
              @click="clearFilters"
            >
              Clear filters
            </button>
          </div>
        </div>

        <!-- Empty state -->
        <div v-if="!grounds.data.length" class="px-5 py-12 text-center">
          <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-xl dark:bg-slate-700">🏟️</div>
          <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
            {{ hasFilters() ? 'Kono ground pawa jayni' : 'Ekhono kono ground nai' }}
          </p>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            {{ hasFilters() ? 'Search ba filter change kore dekho.' : 'Upore theke notun ground add koro.' }}
          </p>
        </div>

        <!-- Rows -->
        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-700">
          <li
            v-for="g in grounds.data"
            :key="g.id"
            class="flex flex-wrap items-center gap-3 px-4 py-3.5 transition hover:bg-slate-50/70 dark:hover:bg-slate-700/30 sm:px-5"
          >
            <!-- view mode -->
            <template v-if="editingId !== g.id">
              <div
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-sm font-extrabold text-brand-600 dark:bg-brand-500/10 dark:text-brand-300"
              >
                {{ g.name.charAt(0).toUpperCase() }}
              </div>

              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-bold text-slate-800 dark:text-white">{{ g.name }}</p>
                <p v-if="g.location" class="flex items-center gap-1 truncate text-xs text-slate-500 dark:text-slate-400">
                  <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                  </svg>
                  <span class="truncate">{{ g.location }}</span>
                </p>
                <p class="flex flex-wrap items-center gap-x-2 text-xs text-slate-500 dark:text-slate-400">
                  <span v-if="g.players" class="inline-flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-300">
                    <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    {{ g.players }}
                  </span>
                  <span>{{ g.slots_count }} slots</span>
                </p>
              </div>

              <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ring-1 transition"
                :class="g.is_active
                  ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30'
                  : 'bg-slate-100 text-slate-500 ring-slate-200 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-300 dark:ring-slate-600'"
                title="Click kore status change koro"
                @click="toggleActive(g)"
              >
                <span class="h-1.5 w-1.5 rounded-full" :class="g.is_active ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                {{ g.is_active ? 'Active' : 'Inactive' }}
              </button>

              <div class="flex items-center gap-1">
                <button
                  type="button"
                  class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700"
                  @click="startEdit(g)"
                >
                  Edit
                </button>
                <button
                  type="button"
                  class="rounded-lg px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10"
                  @click="deleting = g"
                >
                  Delete
                </button>
              </div>
            </template>

            <!-- edit mode -->
            <template v-else>
              <div class="grid min-w-0 flex-1 gap-2 sm:grid-cols-3">
                <div>
                  <input
                    v-model="editForm.name"
                    type="text"
                    autofocus
                    placeholder="Ground name"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
                    @keyup.enter="saveEdit(g)"
                    @keyup.esc="editingId = null"
                  />
                  <p v-if="editForm.errors.name" class="mt-1 text-xs font-semibold text-rose-500">{{ editForm.errors.name }}</p>
                </div>
                <div>
                  <input
                    v-model="editForm.location"
                    type="text"
                    placeholder="Location"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
                    @keyup.enter="saveEdit(g)"
                    @keyup.esc="editingId = null"
                  />
                  <p v-if="editForm.errors.location" class="mt-1 text-xs font-semibold text-rose-500">{{ editForm.errors.location }}</p>
                </div>
                <div>
                  <input
                    v-model="editForm.players"
                    type="text"
                    list="ground-players-list"
                    placeholder="Players e.g. 5 v 5"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-white"
                    @keyup.enter="saveEdit(g)"
                    @keyup.esc="editingId = null"
                  />
                  <p v-if="editForm.errors.players" class="mt-1 text-xs font-semibold text-rose-500">{{ editForm.errors.players }}</p>
                </div>
              </div>
              <button
                type="button"
                :disabled="editForm.processing"
                class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-brand-700 disabled:opacity-60"
                @click="saveEdit(g)"
              >
                Save
              </button>
              <button
                type="button"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700"
                @click="editingId = null"
              >
                Cancel
              </button>
            </template>
          </li>
        </ul>

        <!-- Footer: info + per page + pagination -->
        <div
          v-if="grounds.total > 0"
          class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400 sm:flex-row sm:items-center sm:justify-between sm:px-5"
        >
          <div class="flex items-center gap-3">
            <span>
              Showing <b class="text-slate-700 dark:text-slate-200">{{ grounds.from }}–{{ grounds.to }}</b>
              of <b class="text-slate-700 dark:text-slate-200">{{ grounds.total }}</b>
            </span>
            <select
              v-model.number="perPage"
              class="rounded-lg border border-slate-300 bg-white py-1 pl-2 pr-7 text-xs text-slate-700 focus:border-brand-500 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200"
            >
              <option :value="10">10 / page</option>
              <option :value="20">20 / page</option>
              <option :value="50">50 / page</option>
            </select>
          </div>

          <nav v-if="grounds.last_page > 1" class="flex flex-wrap items-center gap-1">
            <template v-for="(link, i) in grounds.links" :key="i">
              <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                preserve-state
                class="min-w-[2rem] rounded-lg px-2.5 py-1.5 text-center text-xs font-semibold transition"
                :class="link.active
                  ? 'bg-brand-600 text-white'
                  : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'"
                v-html="link.label"
              />
              <span
                v-else
                class="min-w-[2rem] cursor-not-allowed rounded-lg px-2.5 py-1.5 text-center text-xs font-semibold text-slate-300 dark:text-slate-600"
                v-html="link.label"
              />
            </template>
          </nav>
        </div>
      </div>
    </div>

    <!-- Delete modal -->
    <div
      v-if="deleting"
      class="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm"
      @click.self="deleting = null"
    >
      <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-800">
        <div class="mb-3 flex h-11 w-11 items-center justify-center rounded-full bg-rose-50 text-lg dark:bg-rose-500/10">🗑️</div>
        <h3 class="text-base font-bold text-slate-800 dark:text-white">Delete {{ deleting.name }}?</h3>
        <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
          Ei ground er shob slot o delete hoye jabe. Booking thakle delete hobe na.
        </p>
        <div class="mt-5 flex justify-end gap-2">
          <button
            type="button"
            class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700"
            @click="deleting = null"
          >
            Cancel
          </button>
          <button
            type="button"
            class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-bold text-white hover:bg-rose-700"
            @click="confirmDelete"
          >
            Delete
          </button>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>