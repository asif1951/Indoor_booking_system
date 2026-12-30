<script setup>
import { useForm, usePage } from '@inertiajs/vue3'
import SuperLayout from '@/Layouts/SuperLayout.vue'
import SuperField from '@/Components/SuperField.vue'
import { card, input, primary } from '@/superUi'

const me = usePage().props.superAdmin || {}
const form = useForm({ name: me.name, email: me.email, current_password: '', password: '', password_confirmation: '' })
const save = () => form.put(route('super.account.update'), { preserveScroll: true, onSuccess: () => form.reset('current_password', 'password', 'password_confirmation') })
</script>

<template>
    <SuperLayout title="Account" hint="Your super admin login. Clients never see this.">
        <form :class="[card, 'grid max-w-2xl gap-4 p-4 sm:grid-cols-2 sm:p-6']" @submit.prevent="save">
            <SuperField label="Name" :error="form.errors.name"><input v-model="form.name" required :class="input" /></SuperField>
            <SuperField label="Email" :error="form.errors.email"><input v-model="form.email" type="email" required :class="input" /></SuperField>
            <SuperField label="New password" hint="Leave empty to keep the old one" :error="form.errors.password"><input v-model="form.password" type="password" autocomplete="new-password" :class="input" /></SuperField>
            <SuperField label="New password again"><input v-model="form.password_confirmation" type="password" autocomplete="new-password" :class="input" /></SuperField>
            <SuperField class="sm:col-span-2" label="Current password" :error="form.errors.current_password"><input v-model="form.current_password" type="password" autocomplete="current-password" required :class="input" /></SuperField>
            <div class="sm:col-span-2"><button type="submit" :disabled="form.processing" :class="primary">Save account</button></div>
        </form>
    </SuperLayout>
</template>
