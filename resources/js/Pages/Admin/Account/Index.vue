<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { notify } from '@/toast'

const page = usePage()
const user = computed(() => page.props.auth.user)
const avatarUrl = computed(() => (user.value.avatar ? '/storage/' + user.value.avatar : ''))

const field =
    'w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none focus:border-blue-500 dark:border-slate-600 dark:text-white'
const card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800'
const label = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400'
const btn =
    'rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700 disabled:opacity-60'

/* ---------- Photo ---------- */
const fileInput = ref(null)
const uploading = ref(false)
const MAX_MB = 100

// Browser-ei chobi 512x512 WebP te chhoto kore nei, tai joto boro file-i hok upload fast hoy
async function shrink(file) {
    try {
        const bmp = await createImageBitmap(file)
        const size = 512
        const side = Math.min(bmp.width, bmp.height)
        const canvas = document.createElement('canvas')
        canvas.width = canvas.height = size
        const ctx = canvas.getContext('2d')
        ctx.imageSmoothingQuality = 'high'
        ctx.drawImage(bmp, (bmp.width - side) / 2, (bmp.height - side) / 2, side, side, 0, 0, size, size)
        bmp.close?.()
        const blob = await new Promise((res) => canvas.toBlob(res, 'image/webp', 0.86))
        return blob ? new File([blob], 'avatar.webp', { type: 'image/webp' }) : file
    } catch (e) {
        return file
    }
}

async function pickFile(e) {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    if (file.size > MAX_MB * 1024 * 1024) {
        notify.error(`Photo is too large (max ${MAX_MB} MB).`)
        return
    }
    uploading.value = true
    const small = await shrink(file)
    router.post(
        route('admin.account.avatar.update'),
        { avatar: small },
        { forceFormData: true, preserveScroll: true, onFinish: () => (uploading.value = false) }
    )
}

function removePhoto() {
    if (!confirm('Remove your profile photo?')) return
    router.delete(route('admin.account.avatar.destroy'), { preserveScroll: true })
}

/* ---------- Profile ---------- */
const profile = useForm({ name: user.value.name, email: user.value.email, current_password: '' })
const emailChanged = computed(() => profile.email.trim().toLowerCase() !== String(user.value.email).toLowerCase())

const saveProfile = () =>
    profile.put(route('admin.account.profile.update'), {
        preserveScroll: true,
        onSuccess: () => profile.reset('current_password'),
        onError: () => profile.reset('current_password'),
    })

/* ---------- Password ---------- */
const pw = useForm({ current_password: '', password: '', password_confirmation: '' })
const show = ref(false)

const savePassword = () =>
    pw.put(route('admin.account.password.update'), {
        preserveScroll: true,
        onSuccess: () => pw.reset(),
        onError: () => pw.reset('password', 'password_confirmation'),
    })
</script>

<template>
    <Head title="My profile" />

    <AuthenticatedLayout>
        <div class="mx-auto w-full max-w-2xl space-y-5">
            <div>
                <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">My profile</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Update your photo, name, email and password.</p>
            </div>

            <!-- Photo -->
            <section :class="card">
                <h2 class="text-sm font-bold text-slate-800 dark:text-white">Profile photo</h2>
                <div class="mt-4 flex flex-wrap items-center gap-4">
                    <img v-if="avatarUrl" :src="avatarUrl" alt="" class="h-20 w-20 rounded-full object-cover ring-2 ring-slate-200 dark:ring-slate-600" />
                    <div v-else class="flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-blue-500 to-blue-700 text-2xl font-bold uppercase text-white">
                        {{ (user.name || 'A').charAt(0) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" :disabled="uploading" :class="btn" @click="fileInput.click()">
                                {{ uploading ? 'Uploading…' : avatarUrl ? 'Change photo' : 'Upload photo' }}
                            </button>
                            <button
                                v-if="avatarUrl"
                                type="button"
                                class="rounded-xl border border-rose-200 px-4 py-2.5 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                @click="removePhoto"
                            >
                                Remove
                            </button>
                        </div>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                            Any JPG, PNG, WebP or GIF, any size. It is automatically cropped and compressed to a small, sharp image.
                        </p>
                        <p v-if="page.props.errors?.avatar" class="mt-1 text-xs text-red-500">{{ page.props.errors.avatar }}</p>
                    </div>
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="pickFile" />
                </div>
            </section>

            <!-- Name + email -->
            <form :class="[card, 'space-y-4']" @submit.prevent="saveProfile">
                <h2 class="text-sm font-bold text-slate-800 dark:text-white">Name &amp; email</h2>
                <div>
                    <label :class="label">Name</label>
                    <input v-model="profile.name" type="text" autocomplete="name" :class="field" />
                    <p v-if="profile.errors.name" class="mt-1 text-xs text-red-500">{{ profile.errors.name }}</p>
                </div>
                <div>
                    <label :class="label">Email</label>
                    <input v-model="profile.email" type="email" autocomplete="email" :class="field" />
                    <p v-if="profile.errors.email" class="mt-1 text-xs text-red-500">{{ profile.errors.email }}</p>
                </div>
                <div v-if="emailChanged" class="rounded-xl border border-amber-200 bg-amber-50 p-3 dark:border-amber-500/30 dark:bg-amber-500/10">
                    <label :class="label">Current password <span class="font-normal">(required to change email)</span></label>
                    <input v-model="profile.current_password" type="password" autocomplete="current-password" :class="field" />
                    <p v-if="profile.errors.current_password" class="mt-1 text-xs text-red-500">{{ profile.errors.current_password }}</p>
                </div>
                <button type="submit" :disabled="profile.processing" :class="btn">{{ profile.processing ? 'Saving…' : 'Save changes' }}</button>
            </form>

            <!-- Password -->
            <form :class="[card, 'space-y-4']" @submit.prevent="savePassword">
                <div>
                    <h2 class="text-sm font-bold text-slate-800 dark:text-white">Change password</h2>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">At least 10 characters with upper case, lower case and a number.</p>
                </div>
                <div>
                    <label :class="label">Current password</label>
                    <input v-model="pw.current_password" :type="show ? 'text' : 'password'" autocomplete="current-password" :class="field" />
                    <p v-if="pw.errors.current_password" class="mt-1 text-xs text-red-500">{{ pw.errors.current_password }}</p>
                </div>
                <div>
                    <label :class="label">New password</label>
                    <input v-model="pw.password" :type="show ? 'text' : 'password'" autocomplete="new-password" :class="field" />
                    <p v-if="pw.errors.password" class="mt-1 text-xs text-red-500">{{ pw.errors.password }}</p>
                </div>
                <div>
                    <label :class="label">Confirm new password</label>
                    <input v-model="pw.password_confirmation" :type="show ? 'text' : 'password'" autocomplete="new-password" :class="field" />
                </div>
                <label class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                    <input v-model="show" type="checkbox" class="rounded border-slate-300" /> Show passwords
                </label>
                <button type="submit" :disabled="pw.processing" :class="btn">{{ pw.processing ? 'Saving…' : 'Update password' }}</button>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
