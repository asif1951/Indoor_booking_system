<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    offers: { type: Object, required: true },
    grounds: { type: Array, default: () => [] },
    today: { type: String, required: true },
    filters: { type: Object, default: () => ({ tab: 'current' }) },
})

const page = usePage()
const blank = () => ({ title: '', percent: 50, ground_id: '', start_date: props.today, end_date: props.today, start_time: '', end_time: '' })
const form = useForm(blank())
const editing = ref(null)
const timeMode = ref('day')

const presets = [
    { key: 'day', label: 'Full day', hint: 'All slots', start: '', end: '' },
    { key: 'morning', label: 'Morning', hint: '6 AM – 12 PM', start: '06:00', end: '12:00' },
    { key: 'noon', label: 'Afternoon', hint: '12 PM – 6 PM', start: '12:00', end: '18:00' },
    { key: 'evening', label: 'Evening', hint: '6 PM – 12 AM', start: '18:00', end: '00:00' },
    { key: 'custom', label: 'Custom', hint: 'Pick hours' },
]
const pickTime = (p) => {
    timeMode.value = p.key
    if (p.key !== 'custom') Object.assign(form, { start_time: p.start, end_time: p.end })
}

const reset = () => {
    editing.value = null
    timeMode.value = 'day'
    form.defaults(blank())
    form.reset()
    form.clearErrors()
}
const edit = (o) => {
    editing.value = o.id
    Object.assign(form, {
        title: o.title || '', percent: o.percent, ground_id: o.ground_id || '',
        start_date: o.start_date, end_date: o.end_date, start_time: o.start_time, end_time: o.end_time,
    })
    timeMode.value = presets.find((p) => p.start === o.start_time && p.end === o.end_time)?.key || 'custom'
    form.clearErrors()
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
const save = () => {
    const opts = { preserveScroll: true, onSuccess: reset }
    if (editing.value) form.put(route('admin.offers.update', editing.value), opts)
    else form.post(route('admin.offers.store'), opts)
}
const toggle = (o) => router.patch(route('admin.offers.toggle', o.id), {}, { preserveScroll: true })
const remove = (o) => {
    if (confirm(`Delete the ${o.percent}% offer (${o.dates})?`)) router.delete(route('admin.offers.destroy', o.id), { preserveScroll: true })
}
const setTab = (tab) => router.get(route('admin.offers.index'), { tab }, { preserveState: true, preserveScroll: true, replace: true })

const sample = computed(() => Math.round(600 * (100 - (Number(form.percent) || 0)) / 100))
const badge = {
    running: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    upcoming: 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    ended: 'bg-stone-200 text-stone-600 dark:bg-slate-800 dark:text-slate-400',
    off: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
}
const card = 'rounded-2xl bg-white p-4 shadow-sm ring-1 ring-stone-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-700'
const input = 'w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-base text-stone-900 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/30 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:[color-scheme:dark]'
const lbl = 'mb-1.5 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-slate-400'
const chip = (on) => ['rounded-full px-3 py-1.5 text-xs font-bold transition', on ? 'bg-emerald-700 text-white' : 'bg-stone-100 text-stone-700 hover:bg-stone-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700']
const act = 'rounded-lg px-3 py-1.5 text-xs font-bold ring-1 ring-stone-200 text-stone-700 hover:bg-stone-100 dark:ring-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'
</script>

<template>
    <Head title="Offers" />
    <AuthenticatedLayout>
        <div class="w-full space-y-5">
            <div>
                <h1 class="text-2xl font-extrabold text-stone-900 sm:text-3xl dark:text-white">Offers</h1>
                <p class="mt-1 text-sm text-stone-500 dark:text-slate-400">Give a discount by date, hour and ground. It shows on the home page and the price drops automatically.</p>
            </div>

            <p v-if="page.props.flash?.success" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">{{ page.props.flash.success }}</p>

            <div class="grid items-start gap-5 xl:grid-cols-3">
                <form @submit.prevent="save" class="space-y-4" :class="card">
                    <h2 class="text-base font-extrabold text-stone-900 dark:text-white">{{ editing ? 'Edit offer' : 'New offer' }}</h2>

                    <div>
                        <label :class="lbl">Discount (%)</label>
                        <input v-model="form.percent" type="number" min="1" max="99" :class="input" />
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button v-for="p in [10, 20, 25, 50]" :key="p" type="button" :class="chip(Number(form.percent) === p)" @click="form.percent = p">{{ p }}%</button>
                        </div>
                        <p class="mt-2 text-xs text-stone-500 dark:text-slate-400">Example: <s>৳600</s> <b class="text-emerald-700 dark:text-emerald-300">৳{{ sample }}</b></p>
                        <p v-if="form.errors.percent" class="mt-1 text-sm text-red-600">{{ form.errors.percent }}</p>
                    </div>

                    <!-- jayga kom hole date field niche niche jabe, icon lekhar upore uthbe na -->
                    <div class="grid grid-cols-[repeat(auto-fit,minmax(11rem,1fr))] gap-3">
                        <div class="min-w-0">
                            <label :class="lbl">From date</label>
                            <input v-model="form.start_date" type="date" :class="input" @change="form.end_date < form.start_date && (form.end_date = form.start_date)" />
                        </div>
                        <div class="min-w-0">
                            <label :class="lbl">To date</label>
                            <input v-model="form.end_date" type="date" :min="form.start_date" :class="input" />
                        </div>
                    </div>
                    <p v-if="form.errors.start_date || form.errors.end_date" class="text-sm text-red-600">{{ form.errors.start_date || form.errors.end_date }}</p>

                    <div>
                        <label :class="lbl">Time</label>
                        <div class="grid grid-cols-2 gap-2">
                            <button v-for="p in presets" :key="p.key" type="button" :aria-pressed="timeMode === p.key" @click="pickTime(p)"
                                class="rounded-xl px-3 py-2 text-center ring-1 transition first:col-span-2"
                                :class="timeMode === p.key ? 'bg-emerald-700 text-white ring-emerald-700' : 'bg-white text-stone-800 ring-stone-200 hover:ring-emerald-500 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700'">
                                <span class="block text-sm font-bold">{{ p.label }}</span>
                                <span class="block text-[11px] font-medium opacity-70">{{ p.hint }}</span>
                            </button>
                        </div>
                        <div v-if="timeMode === 'custom'" class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
                            <input v-model="form.start_time" type="time" :class="input" aria-label="Start time" />
                            <input v-model="form.end_time" type="time" :class="input" aria-label="End time" />
                        </div>
                        <p v-if="form.errors.start_time || form.errors.end_time" class="mt-1 text-sm text-red-600">{{ form.errors.start_time || form.errors.end_time }}</p>
                    </div>

                    <div>
                        <label :class="lbl">Ground</label>
                        <select v-model="form.ground_id" :class="input">
                            <option value="">All grounds</option>
                            <option v-for="g in grounds" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                        <p v-if="form.errors.ground_id" class="mt-1 text-sm text-red-600">{{ form.errors.ground_id }}</p>
                    </div>

                    <div>
                        <label :class="lbl">Offer name (optional)</label>
                        <input v-model="form.title" type="text" maxlength="100" placeholder="e.g. Winter Special" :class="input" />
                    </div>

                    <div class="flex gap-2">
                        <button type="submit" :disabled="form.processing" class="h-11 flex-1 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-600 disabled:opacity-60">
                            {{ form.processing ? 'Saving…' : editing ? 'Update offer' : 'Create offer' }}
                        </button>
                        <button v-if="editing" type="button" @click="reset" :class="act">Cancel</button>
                    </div>
                </form>

                <div class="min-w-0 space-y-4 xl:col-span-2">
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="t in [['current', 'Running & upcoming'], ['ended', 'Ended'], ['all', 'All']]" :key="t[0]" type="button" :class="chip(filters.tab === t[0])" @click="setTab(t[0])">{{ t[1] }}</button>
                    </div>

                    <p v-if="!offers.data.length" class="text-center text-sm text-stone-500 dark:text-slate-400" :class="card">No offers here yet.</p>

                    <div class="grid gap-4 md:grid-cols-2">
                        <article v-for="o in offers.data" :key="o.id" :class="card">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-3xl font-black text-rose-600 dark:text-rose-400">{{ o.percent }}% <span class="text-sm font-bold">OFF</span></p>
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-bold uppercase" :class="badge[o.state]">{{ o.state }}</span>
                            </div>
                            <p v-if="o.title" class="mt-1 break-words text-sm font-bold text-stone-900 dark:text-white">{{ o.title }}</p>
                            <dl class="mt-2 space-y-0.5 text-sm text-stone-600 dark:text-slate-300">
                                <div>📅 {{ o.dates }}</div>
                                <div>🕒 {{ o.hours || 'Full day' }}</div>
                                <div class="break-words">📍 {{ o.ground }}</div>
                            </dl>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <Link v-if="o.state === 'running' || o.state === 'upcoming'" :href="route('admin.customers.index', { offer: o.id })" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-600">Send SMS</Link>
                                <button type="button" :class="act" @click="edit(o)">Edit</button>
                                <button type="button" :class="act" @click="toggle(o)">{{ o.is_active ? 'Turn off' : 'Turn on' }}</button>
                                <button type="button" :class="act" class="!text-red-600" @click="remove(o)">Delete</button>
                            </div>
                        </article>
                    </div>

                    <div v-if="offers.last_page > 1" class="flex flex-wrap items-center justify-center gap-1">
                        <Link v-for="(l, i) in offers.links" :key="i" :href="l.url || ''" preserve-scroll
                            class="min-w-9 rounded-lg px-3 py-1.5 text-center text-xs font-bold"
                            :class="[l.active ? 'bg-emerald-700 text-white' : 'text-stone-600 dark:text-slate-300', !l.url && 'pointer-events-none opacity-40']"><span v-html="l.label" /></Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
