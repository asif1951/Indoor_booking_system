<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import Pager from '@/Components/Pager.vue'

const props = defineProps({
    users: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
})

// filter backend query te
const f = reactive({ search: props.filters.search || '', role: props.filters.role || '' })
let timer = null
const load = () => router.get(route('admin.users.index'), { search: f.search || undefined, role: f.role || undefined }, { preserveState: true, preserveScroll: true, replace: true, only: ['users', 'filters'] })
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(() => f.role, load)
const field = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 focus:border-brand-600 focus:ring-1 focus:ring-brand-600 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:placeholder-slate-400'

const page = usePage()
const flashSuccess = computed(() => '')
const topError = computed(() => page.props.errors?.user || '')

const showModal = ref(false)
const editingId = ref(null)

const form = useForm({
    name: '',
    email: '',
    role: 'manager',
    password: '',
    password_confirmation: '',
})

const initials = (name) => {
    const parts = String(name || '').trim().split(/\s+/)
    return ((parts[0]?.[0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() || '?'
}

function openCreate() {
    editingId.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
}

function openEdit(user) {
    editingId.value = user.id
    form.clearErrors()
    form.name = user.name
    form.email = user.email
    form.role = user.role || 'admin'
    form.password = ''
    form.password_confirmation = ''
    showModal.value = true
}

function closeModal() {
    if (form.processing) return
    showModal.value = false
}

function submit() {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false
            form.reset()
        },
    }
    if (editingId.value) {
        form.put(route('admin.users.update', editingId.value), opts)
    } else {
        form.post(route('admin.users.store'), opts)
    }
}

function remove(user) {
    if (!confirm(`Delete user "${user.name}"?`)) return
    router.delete(route('admin.users.destroy', user.id), { preserveScroll: true })
}
</script>

<template>
    <Head title="Users" />

    <AuthenticatedLayout>
        <div class="w-full space-y-5 sm:space-y-6">
            <!-- Header -->
            <div class="flex flex-col gap-3 min-[480px]:flex-row min-[480px]:items-end min-[480px]:justify-between">
                <div>
                    <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Users</h1>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ users.total }} user{{ users.total === 1 ? '' : 's' }}</p>
                </div>
                <button
                    type="button"
                    @click="openCreate"
                    class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-md shadow-brand-600/30 transition hover:bg-brand-700 min-[480px]:w-auto"
                >
                    + Add user
                </button>
            </div>

            <div
                v-if="flashSuccess"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
            >
                {{ flashSuccess }}
            </div>

            <div
                v-if="topError"
                class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
            >
                {{ topError }}
            </div>

            <div class="grid gap-2 sm:grid-cols-[1fr_auto]">
                <input v-model="f.search" type="search" placeholder="Search name or email" aria-label="Search users" :class="field" />
                <select v-model="f.role" aria-label="Role" :class="[field, 'pr-9']"><option value="">All roles</option><option value="admin">Admin</option><option value="manager">Manager</option></select>
            </div>
            <p v-if="!users.data.length" class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">No user matches this filter.</p>

            <!-- Users table -->
            <section v-if="users.data.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <tr class="border-b border-slate-100 dark:border-slate-700">
                                <th class="px-5 py-3 font-semibold">User</th>
                                <th class="px-5 py-3 font-semibold">Email</th>
                                <th class="px-5 py-3 font-semibold">Role</th>
                                <th class="px-5 py-3 font-semibold">Created</th>
                                <th class="px-5 py-3 text-right font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            <tr v-for="u in users.data" :key="u.id">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <img v-if="u.avatar" :src="u.avatar" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover" loading="lazy" />
                                        <div v-else class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-400 to-brand-600 text-sm font-bold text-white">
                                            {{ initials(u.name) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-800 dark:text-white">{{ u.name }}</p>
                                            <div class="mt-0.5 flex flex-wrap gap-1">
                                                <span v-if="u.is_first" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">🔒 First admin</span>
                                                <span v-if="u.is_me" class="rounded-full bg-brand-100 px-2 py-0.5 text-[10px] font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">You</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-slate-600 dark:text-slate-300">{{ u.email }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize"
                                        :class="u.role === 'manager' ? 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300' : 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300'"
                                    >{{ u.role }}</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-600 dark:text-slate-300">{{ u.created_at || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right">
                                    <button
                                        v-if="u.can_edit"
                                        type="button"
                                        @click="openEdit(u)"
                                        class="rounded-md px-2 py-1 text-xs font-semibold text-brand-600 hover:bg-brand-50 dark:text-brand-400 dark:hover:bg-slate-700"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        v-if="u.can_edit && !u.is_me"
                                        type="button"
                                        @click="openEdit(u)"
                                        class="rounded-md px-2 py-1 text-xs font-semibold text-amber-600 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-slate-700"
                                    >
                                        Reset password
                                    </button>
                                    <button
                                        v-if="u.can_delete"
                                        type="button"
                                        @click="remove(u)"
                                        class="rounded-md px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-slate-700"
                                    >
                                        Delete
                                    </button>
                                    <span v-if="!u.can_edit && !u.can_delete" class="text-xs text-slate-400 dark:text-slate-500">Protected</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile: card list -->
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-700">
                    <li v-for="u in users.data" :key="'m' + u.id" class="space-y-3 p-4">
                        <div class="flex items-start gap-3">
                            <img v-if="u.avatar" :src="u.avatar" alt="" class="h-11 w-11 shrink-0 rounded-full object-cover" loading="lazy" />
                            <div v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-400 to-brand-600 text-sm font-bold text-white">
                                {{ initials(u.name) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="truncate font-semibold text-slate-800 dark:text-white">{{ u.name }}</p>
                                    <span
                                        class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize"
                                        :class="u.role === 'manager' ? 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300' : 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300'"
                                    >{{ u.role }}</span>
                                </div>
                                <p class="mt-0.5 break-all text-xs text-slate-500 dark:text-slate-400">{{ u.email }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span v-if="u.is_first" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">🔒 First admin</span>
                                    <span v-if="u.is_me" class="rounded-full bg-brand-100 px-2 py-0.5 text-[10px] font-bold text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">You</span>
                                    <span class="text-[11px] text-slate-400 dark:text-slate-500">Created {{ u.created_at || '—' }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button v-if="u.can_edit" type="button" @click="openEdit(u)" class="flex-1 rounded-lg border border-brand-200 px-3 py-2 text-xs font-semibold text-brand-600 hover:bg-brand-50 dark:border-brand-500/30 dark:text-brand-400 dark:hover:bg-slate-700">Edit</button>
                            <button v-if="u.can_edit && !u.is_me" type="button" @click="openEdit(u)" class="flex-1 rounded-lg border border-amber-200 px-3 py-2 text-xs font-semibold text-amber-600 hover:bg-amber-50 dark:border-amber-500/30 dark:text-amber-400 dark:hover:bg-slate-700">Reset password</button>
                            <button v-if="u.can_delete" type="button" @click="remove(u)" class="flex-1 rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:text-rose-400 dark:hover:bg-slate-700">Delete</button>
                            <span v-if="!u.can_edit && !u.can_delete" class="text-xs text-slate-400 dark:text-slate-500">Protected</span>
                        </div>
                    </li>
                </ul>
            </section>
            <Pager :list="users" :only="['users', 'filters']" />
        </div>

        <!-- Add / Edit modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 backdrop-blur-sm sm:items-center sm:p-4"
            @click.self="closeModal"
        >
            <div class="max-h-[92dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-t-3xl border border-slate-200 bg-white p-4 shadow-2xl sm:rounded-2xl sm:p-6 dark:border-slate-700 dark:bg-slate-800" style="padding-bottom: max(1rem, env(safe-area-inset-bottom))">
                <h2 class="text-lg font-bold text-slate-800 dark:text-white">{{ editingId ? 'Edit user' : 'Add user' }}</h2>

                <form class="mt-4 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-base text-slate-800 outline-none focus:border-brand-500 sm:text-sm dark:border-slate-600 dark:text-white"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-red-500">{{ form.errors.name }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Email</label>
                        <input
                            v-model="form.email"
                            type="email"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-base text-slate-800 outline-none focus:border-brand-500 sm:text-sm dark:border-slate-600 dark:text-white"
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs text-red-500">{{ form.errors.email }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Role</label>
                        <select
                            v-model="form.role"
                            :disabled="!!editingId && users.find((x) => x.id === editingId)?.is_first || !!editingId && users.find((x) => x.id === editingId)?.is_me"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-base text-slate-800 outline-none focus:border-brand-500 sm:text-sm disabled:opacity-60 dark:border-slate-600 dark:bg-slate-800 dark:text-white"
                        >
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                            {{ form.role === 'admin' ? 'Admin: full access to everything.' : 'Manager: bookings, dues, slots on/off, reports, add income/expense. No settings, users, delete or edit of money.' }}
                        </p>
                        <p v-if="form.errors.role" class="mt-1 text-xs text-red-500">{{ form.errors.role }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">
                            Password
                            <span v-if="editingId" class="font-normal">— type a new password to reset it, or leave empty to keep the current one</span>
                        </label>
                        <input
                            v-model="form.password"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Min 10 chars, upper + lower case + number"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-base text-slate-800 outline-none focus:border-brand-500 sm:text-sm dark:border-slate-600 dark:text-white"
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs text-red-500">{{ form.errors.password }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Confirm password</label>
                        <input
                            v-model="form.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Type the password again"
                            class="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-base text-slate-800 outline-none focus:border-brand-500 sm:text-sm dark:border-slate-600 dark:text-white"
                        />
                    </div>

                    <p v-if="form.errors.user" class="text-xs font-semibold text-red-500">{{ form.errors.user }}</p>

                    <div class="flex flex-col-reverse gap-2 pt-1 min-[420px]:flex-row">
                        <button
                            type="button"
                            @click="closeModal"
                            class="flex-1 rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex-1 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-brand-700 disabled:opacity-60"
                        >
                            {{ form.processing ? 'Saving…' : 'Save' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>