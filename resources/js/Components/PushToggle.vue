<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import {
    pushSupported, isIOS, isStandalone, currentSubscription,
    enablePush, disablePush, resyncSubscription, sendTestPush, unlockAudio, playChime,
} from '@/utils/bookingAlerts'

const props = defineProps({
    vapidKey: { type: String, default: '' },
})

// off | on | blocked | unsupported | ios-install
const state = ref('off')
const busy = ref(false)
const open = ref(false)
const message = ref('')
const root = ref(null)

const detect = async () => {
    if (isIOS() && !isStandalone()) {
        state.value = 'ios-install'
        return
    }
    if (!pushSupported()) {
        state.value = 'unsupported'
        return
    }
    if (Notification.permission === 'denied') {
        state.value = 'blocked'
        return
    }
    try {
        const sub = await currentSubscription()
        state.value = sub && Notification.permission === 'granted' ? 'on' : 'off'
        if (state.value === 'on') resyncSubscription()
    } catch (e) {
        state.value = 'off'
    }
}

const turnOn = async () => {
    busy.value = true
    message.value = ''
    // user-gesture er moddhei permission chaite hobe, tai age unlock/permission, tarpor baki
    const r = await enablePush(props.vapidKey)
    if (r.ok) {
        state.value = 'on'
        message.value = 'Alerts are on for this device.'
    } else if (r.reason === 'denied') {
        state.value = 'blocked'
    } else if (r.reason === 'dismissed') {
        message.value =
            'The permission popup was closed. Tap “Turn on alerts” again and choose Allow. If no popup appears, click the lock / bell icon next to the address bar → Notifications → Allow, then try again.'
    } else if (r.reason === 'server') {
        message.value = `Could not save this device (${r.detail}). Please reload the page and try again.`
    } else {
        message.value = `Could not turn on alerts [${r.step}: ${r.detail}]. On Brave, enable “Use Google services for push messaging” in Settings → Privacy.`
    }
    busy.value = false
}

const turnOff = async () => {
    busy.value = true
    message.value = ''
    try {
        await disablePush()
        state.value = 'off'
        message.value = 'Alerts turned off for this device.'
    } finally {
        busy.value = false
    }
}

const test = async () => {
    busy.value = true
    message.value = ''
    unlockAudio()
    const r = await sendTestPush()
    playChime()
    message.value = r.ok ? 'Test sent — check your notifications.' : 'Test failed. Turn alerts off and on again.'
    busy.value = false
}

const onClickOutside = (e) => {
    if (root.value && !root.value.contains(e.target)) open.value = false
}

const active = computed(() => state.value === 'on')

onMounted(() => {
    detect()
    document.addEventListener('click', onClickOutside)
})
onBeforeUnmount(() => document.removeEventListener('click', onClickOutside))
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            @click="open = !open; message = ''"
            class="relative flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
            :title="active ? 'Booking alerts: on' : 'Booking alerts'"
            aria-label="Booking alerts"
        >
            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9" />
            </svg>
            <span
                class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full ring-2 ring-white dark:ring-slate-900"
                :class="active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
            ></span>
        </button>

        <div
            v-if="open"
            class="fixed inset-x-3 top-16 z-50 mt-2 max-h-[calc(100dvh-5.5rem)] overflow-y-auto overscroll-contain break-words rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-800 min-[420px]:inset-x-auto min-[420px]:right-3 min-[420px]:w-80 sm:absolute sm:right-0 sm:top-full sm:w-80 lg:w-96"
        >
            <p class="font-bold text-slate-800 dark:text-white">New booking alerts</p>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                Get a notification with sound on this device whenever someone books — even when the screen is locked.
            </p>

            <p v-if="state === 'ios-install'" class="mt-3 rounded-lg bg-amber-50 p-2.5 text-xs leading-relaxed text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                On iPhone: tap <b>Share</b> → <b>Add to Home Screen</b>, then open the panel from the Home Screen icon and turn alerts on here.
            </p>
            <p v-else-if="state === 'unsupported'" class="mt-3 rounded-lg bg-slate-100 p-2.5 text-xs leading-relaxed text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                This browser does not support notifications. Please use Chrome, Edge, Firefox or Safari (iPhone 16.4+).
            </p>
            <p v-else-if="state === 'blocked'" class="mt-3 rounded-lg bg-rose-50 p-2.5 text-xs leading-relaxed text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                Notifications are blocked for this site. Allow them in your browser / phone site settings, then reload this page.
            </p>

            <div v-else class="mt-3 space-y-2">
                <button
                    v-if="state === 'off'"
                    type="button"
                    :disabled="busy"
                    @click="turnOn"
                    class="w-full rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white transition hover:bg-slate-700 disabled:opacity-60 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                >
                    {{ busy ? 'Please wait…' : 'Turn on alerts' }}
                </button>
                <template v-else>
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span> Alerts are on for this device
                    </p>
                    <div class="grid grid-cols-1 gap-2 min-[360px]:grid-cols-2">
                        <button type="button" :disabled="busy" @click="test" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                            Send test
                        </button>
                        <button type="button" :disabled="busy" @click="turnOff" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700">
                            Turn off
                        </button>
                    </div>
                </template>
            </div>

            <p v-if="message" class="mt-3 text-xs font-medium text-slate-600 dark:text-slate-300">{{ message }}</p>

            <p class="mt-3 border-t border-slate-100 pt-2 text-[11px] leading-relaxed text-slate-400 dark:border-slate-700">
                Lock-screen alerts show only the slot time — never the customer's name or phone. A “ting ting” sound also plays while this panel is open.
            </p>
        </div>
    </div>
</template>
