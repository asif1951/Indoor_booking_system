<script setup>
import { notify } from '@/toast'
import { ref, watch } from 'vue'
import { useForm, router, usePage, Link, Head } from '@inertiajs/vue3'
import { shrinkImage } from '@/utils/shrinkImage'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    images: {
        type: Object, // Paginator object (data, links, etc.)
        default: () => ({ data: [], links: [] }),
    },
})

const page = usePage()

// ─── Toast State ───
const toast = ref({ show: false, message: '', type: 'success' })

const showToast = (message, type = 'success') => (type === 'error' ? notify.error(message) : notify.success(message))

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) showToast(flash.success, 'success')
        if (flash?.error) showToast(flash.error, 'error')
    },
    { immediate: true, deep: true }
)

// ─── Upload Form ───
const form = useForm({
    image: null,
    title: '',
})

const previewUrl = ref(null)

// browser e chhoto kore tarpor upload, tai fast
let ready = Promise.resolve()
const shrinkInto = (target, file) => {
    ready = shrinkImage(file, 1600).then((small) => {
        if (target.image === file) target.image = small
    })
}

const handleFileChange = (e) => {
    const file = e.target.files[0]
    if (file) {
        form.image = file
        previewUrl.value = URL.createObjectURL(file)
        shrinkInto(form, file)
    }
}

const submit = async () => {
    await ready
    if (form.processing) return
    form.post(route('admin.gallery.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset()
            previewUrl.value = null
            showToast('Image uploaded & compressed successfully!', 'success')
        },
        onError: () => {
            showToast('Upload failed. Please check the file.', 'error')
        },
    })
}

// ─── Delete ───
const deleteImage = (id) => {
    if (confirm('Are you sure you want to delete this image?')) {
        router.delete(route('admin.gallery.destroy', id), {
            preserveScroll: true,
            onSuccess: () => showToast('Image deleted successfully!', 'success'),
            onError: () => showToast('Failed to delete image.', 'error'),
        })
    }
}

// ─── Edit / Update ───
const showEditModal = ref(false)
const editingImage = ref(null)
const editPreviewUrl = ref(null)

const editForm = useForm({
    image: null,
    title: '',
})

const openEdit = (image) => {
    editingImage.value = image
    editForm.image = null
    editForm.title = image.title || ''
    editPreviewUrl.value = null
    showEditModal.value = true
}

const closeEdit = () => {
    showEditModal.value = false
    editingImage.value = null
    editPreviewUrl.value = null
    editForm.reset()
}

const handleEditFile = (e) => {
    const file = e.target.files[0]
    if (file) {
        editForm.image = file
        editPreviewUrl.value = URL.createObjectURL(file)
        shrinkInto(editForm, file)
    }
}

const submitEdit = async () => {
    await ready
    if (editForm.processing || !editingImage.value) return
    editForm.transform((data) => ({
        ...data,
        _method: 'put',
    })).post(route('admin.gallery.update', editingImage.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            closeEdit()
            showToast('Image updated successfully!', 'success')
        },
        onError: () => showToast('Update failed.', 'error'),
    })
}
</script>

<template>
    <Head title="Gallery" />

    <AuthenticatedLayout>
        <!-- Toast -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="toast.show"
                class="fixed left-3 right-3 top-20 z-[100] flex items-center gap-3 rounded-2xl border px-4 py-3 shadow-lg backdrop-blur sm:left-auto sm:right-6 sm:top-24"
                :class="toast.type === 'success'
                    ? 'border-emerald-200 bg-emerald-50/95 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-900/50 dark:text-emerald-300'
                    : 'border-rose-200 bg-rose-50/95 text-rose-800 dark:border-rose-500/30 dark:bg-rose-900/50 dark:text-rose-300'"
                role="status"
            >
                <svg v-if="toast.type === 'success'" class="h-5 w-5 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <svg v-else class="h-5 w-5 shrink-0 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span class="text-sm font-medium">{{ toast.message }}</span>
            </div>
        </Transition>

        <div>
            <div class="w-full space-y-5 sm:space-y-6 lg:space-y-8">

                <!-- Header -->
                <div>
                    <h1 class="text-xl font-bold text-stone-800 sm:text-2xl dark:text-white">Gallery</h1>
                    <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Upload and manage the images shown on your website.</p>
                </div>

                <div class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-3 lg:items-start">
                    <!-- Upload card -->
                    <section class="rounded-2xl border border-amber-100 bg-white p-4 shadow-sm sm:p-6 lg:sticky lg:top-6 dark:border-slate-700 dark:bg-slate-800">
                        <h2 class="font-semibold text-stone-800 dark:text-white">Upload new image</h2>
                        <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Choose a photo to add to the gallery.</p>

                        <form @submit.prevent="submit" class="mt-5 space-y-4">
                            <div class="rounded-xl border-2 border-dashed border-amber-200 bg-amber-50/50 p-3 transition hover:border-emerald-400 dark:border-slate-600 dark:bg-slate-700/40 dark:hover:border-emerald-500">
                                <div v-if="previewUrl" class="relative">
                                    <img :src="previewUrl" alt="Preview" class="h-48 w-full rounded-lg object-cover" />
                                    <button
                                        type="button"
                                        @click="previewUrl = null; form.image = null"
                                        class="absolute right-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-stone-900/70 text-white backdrop-blur transition hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                        aria-label="Remove selected image"
                                    >
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                        </svg>
                                    </button>
                                </div>
                                <label v-else class="flex cursor-pointer flex-col items-center gap-2 py-8 text-center">
                                    <span class="flex h-12 w-12 items-center justify-center rounded-full bg-gradient-to-br from-emerald-400 to-teal-500 text-white shadow-md">
                                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2" />
                                        </svg>
                                    </span>
                                    <span class="text-sm font-medium text-stone-700 dark:text-slate-200">Click to choose an image</span>
                                    <span class="text-xs text-stone-500 dark:text-slate-400">PNG, JPG or WEBP, up to 10 MB (auto-compressed)</span>
                                    <input type="file" class="sr-only" accept="image/*" @change="handleFileChange" />
                                </label>
                            </div>

                            <p v-if="form.errors.image" class="text-sm text-rose-600 dark:text-rose-400">{{ form.errors.image }}</p>

                            <div>
                                <label for="upload-title" class="mb-1.5 block text-[11px] uppercase tracking-wider text-stone-500 sm:text-xs dark:text-slate-400">
                                    Image title (optional)
                                </label>
                                <input
                                    id="upload-title"
                                    v-model="form.title"
                                    type="text"
                                    placeholder="e.g. Indoor arena view"
                                    class="w-full rounded-lg border-amber-200 bg-white px-3 py-2 text-sm text-stone-700 placeholder-stone-400 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 dark:placeholder-slate-400"
                                />
                            </div>

                            <button
                                type="submit"
                                :disabled="!form.image || form.processing"
                                class="flex w-full items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white shadow-md shadow-emerald-600/30 transition hover:bg-emerald-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none dark:focus-visible:ring-offset-slate-800"
                            >
                                <svg v-if="form.processing" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                                <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                </svg>
                                {{ form.processing ? 'Uploading…' : 'Upload image' }}
                            </button>
                        </form>
                    </section>

                    <!-- Gallery grid -->
                    <section class="rounded-2xl border border-amber-100 bg-white p-4 shadow-sm sm:p-6 lg:col-span-2 dark:border-slate-700 dark:bg-slate-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-semibold text-stone-800 dark:text-white">Gallery images</h2>
                            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                {{ images.total ?? images.data.length }} {{ (images.total ?? images.data.length) === 1 ? 'image' : 'images' }}
                            </span>
                        </div>

                        <!-- Empty state -->
                        <div
                            v-if="!images.data.length"
                            class="mt-6 rounded-2xl border border-dashed border-amber-300 px-6 py-14 text-center dark:border-slate-600"
                        >
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-500 dark:bg-slate-700 dark:text-slate-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <p class="mt-4 font-semibold text-stone-800 dark:text-slate-100">No images uploaded yet</p>
                            <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Upload your first image using the form.</p>
                        </div>

                        <!-- Grid -->
                        <div v-else class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
                            <figure
                                v-for="image in images.data"
                                :key="image.id"
                                class="group relative aspect-[4/3] overflow-hidden rounded-xl border border-amber-100 bg-amber-50 shadow-sm dark:border-slate-700 dark:bg-slate-700"
                            >
                                <img
                                    :src="image.url"
                                    :alt="image.title || 'Gallery image'"
                                    class="h-full w-full object-cover transition duration-500 group-hover:scale-105 motion-reduce:transition-none"
                                    loading="lazy"
                                />

                                <div class="absolute inset-0 flex flex-col justify-between bg-gradient-to-t from-stone-950/70 via-transparent to-stone-950/20 p-2.5 sm:p-3">
                                    <div class="flex justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEdit(image)"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/90 text-stone-700 shadow-md backdrop-blur transition hover:bg-white hover:text-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                                            title="Edit image"
                                            aria-label="Edit image"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteImage(image.id)"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/90 text-rose-600 shadow-md backdrop-blur transition hover:bg-rose-600 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                            title="Delete image"
                                            aria-label="Delete image"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                    <figcaption v-if="image.title" class="truncate text-xs font-medium text-white">
                                        {{ image.title }}
                                    </figcaption>
                                </div>
                            </figure>
                        </div>

                        <!-- Pagination -->
                        <nav v-if="images.links && images.links.length > 3" class="mt-8 flex flex-wrap items-center justify-center gap-1.5" aria-label="Pagination">
                            <template v-for="(link, index) in images.links" :key="index">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    class="flex min-w-[2.5rem] items-center justify-center rounded-full px-3.5 py-1.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                                    :class="link.active
                                        ? 'bg-emerald-600 text-white shadow-md shadow-emerald-600/30'
                                        : 'border border-amber-100 bg-white text-stone-600 hover:bg-amber-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'"
                                    v-html="link.label"
                                />
                                <span
                                    v-else
                                    class="flex min-w-[2.5rem] items-center justify-center rounded-full border border-amber-100 px-3.5 py-1.5 text-sm text-stone-300 dark:border-slate-700 dark:text-slate-600"
                                    v-html="link.label"
                                />
                            </template>
                        </nav>
                    </section>
                </div>
            </div>
        </div>

        <!-- Edit modal -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showEditModal"
                class="fixed inset-0 z-[90] flex items-center justify-center bg-stone-950/60 p-4 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-image-title"
                @click.self="closeEdit"
                @keydown.esc="closeEdit"
            >
                <div class="max-h-full w-full max-w-md overflow-y-auto rounded-2xl border border-amber-100 bg-white p-5 shadow-2xl sm:p-6 dark:border-slate-700 dark:bg-slate-800">
                    <div class="flex items-center justify-between">
                        <h3 id="edit-image-title" class="text-lg font-bold text-stone-800 dark:text-white">Edit image</h3>
                        <button
                            type="button"
                            @click="closeEdit"
                            class="rounded-lg p-1.5 text-stone-400 transition hover:bg-amber-50 hover:text-stone-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:hover:bg-slate-700 dark:hover:text-slate-200"
                            aria-label="Close"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                            </svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitEdit" class="mt-4 space-y-4">
                        <div class="rounded-xl border-2 border-dashed border-amber-200 bg-amber-50/50 p-3 dark:border-slate-600 dark:bg-slate-700/40">
                            <div v-if="editPreviewUrl" class="relative">
                                <img :src="editPreviewUrl" alt="New preview" class="h-48 w-full rounded-lg object-cover" />
                                <button
                                    type="button"
                                    @click="editPreviewUrl = null; editForm.image = null"
                                    class="absolute right-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-stone-900/70 text-white backdrop-blur transition hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                                    aria-label="Remove new image"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                    </svg>
                                </button>
                            </div>
                            <div v-else-if="editingImage">
                                <img :src="editingImage.url" alt="Current image" class="h-48 w-full rounded-lg object-cover" />
                                <label class="mt-2 flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-amber-200 bg-white px-3 py-2 text-sm font-medium text-stone-600 transition hover:bg-amber-50 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-300 dark:hover:bg-slate-600">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    Change image
                                    <input type="file" class="sr-only" accept="image/*" @change="handleEditFile" />
                                </label>
                            </div>
                        </div>

                        <p v-if="editForm.errors.image" class="text-sm text-rose-600 dark:text-rose-400">{{ editForm.errors.image }}</p>

                        <div>
                            <label for="edit-title" class="mb-1.5 block text-[11px] uppercase tracking-wider text-stone-500 sm:text-xs dark:text-slate-400">
                                Image title
                            </label>
                            <input
                                id="edit-title"
                                v-model="editForm.title"
                                type="text"
                                placeholder="e.g. Indoor arena view"
                                class="w-full rounded-lg border-amber-200 bg-white px-3 py-2 text-sm text-stone-700 placeholder-stone-400 focus:border-emerald-500 focus:ring-emerald-500 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 dark:placeholder-slate-400"
                            />
                        </div>

                        <div class="flex gap-2 pt-1">
                            <button
                                type="button"
                                @click="closeEdit"
                                class="flex-1 rounded-lg border border-amber-200 px-4 py-2 text-sm font-medium text-stone-700 transition hover:bg-amber-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="editForm.processing"
                                class="flex flex-1 items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-md shadow-emerald-600/30 transition hover:bg-emerald-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-slate-800"
                            >
                                <svg v-if="editForm.processing" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                                {{ editForm.processing ? 'Saving…' : 'Save changes' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>