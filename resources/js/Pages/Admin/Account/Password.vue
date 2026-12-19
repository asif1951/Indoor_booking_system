<script setup>
import { ref } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const form = useForm({ current_password: '', password: '', password_confirmation: '' })
const show = ref(false)

const submit = () =>
    form.put(route('admin.account.password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => form.reset('password', 'password_confirmation'),
    })

const field =
    'w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white'
</script>

<template>
    <Head title="Change password" />

    <AuthenticatedLayout>
        <div class="mx-auto w-full max-w-lg space-y-5">
            <div>
                <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Change password</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Use at least 10 characters with upper case, lower case and a number.</p>
            </div>

            <form class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800" @submit.prevent="submit">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Current password</label>
                    <input v-model="form.current_password" :type="show ? 'text' : 'password'" autocomplete="current-password" :class="field" />
                    <p v-if="form.errors.current_password" class="mt-1 text-xs text-red-500">{{ form.errors.current_password }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">New password</label>
                    <input v-model="form.password" :type="show ? 'text' : 'password'" autocomplete="new-password" :class="field" />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-red-500">{{ form.errors.password }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">Confirm new password</label>
                    <input v-model="form.password_confirmation" :type="show ? 'text' : 'password'" autocomplete="new-password" :class="field" />
                </div>

                <label class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                    <input v-model="show" type="checkbox" class="rounded border-slate-300" /> Show passwords
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700 disabled:opacity-60"
                >
                    {{ form.processing ? 'Saving…' : 'Update password' }}
                </button>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
