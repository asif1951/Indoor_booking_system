<script setup>
import { onMounted } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import SuperField from '@/Components/SuperField.vue'
import { input, primary } from '@/superUi'

const form = useForm({ email: '', password: '' })
const submit = () => form.post(route('super.login.store'), { onFinish: () => form.reset('password') })
onMounted(() => { try { document.documentElement.classList.toggle('dark', localStorage.getItem('theme') === 'dark') } catch (e) { /* ignore */ } })
</script>

<template>
    <Head title="Super Admin — Log in" />
    <main class="grid min-h-screen place-items-center bg-slate-100 p-4 dark:bg-slate-950">
        <form class="w-full max-w-sm space-y-4 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="submit">
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white">Super Admin</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Log in to manage clients and plans.</p>
            </div>
            <SuperField label="Email" :error="form.errors.email"><input v-model="form.email" type="email" autocomplete="username" required autofocus :class="input" /></SuperField>
            <SuperField label="Password" :error="form.errors.password"><input v-model="form.password" type="password" autocomplete="current-password" required :class="input" /></SuperField>
            <button type="submit" :disabled="form.processing" :class="[primary, 'w-full']">{{ form.processing ? 'Logging in…' : 'Log in' }}</button>
        </form>
    </main>
</template>
