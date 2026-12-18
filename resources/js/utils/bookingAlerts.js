// Booking alerts: "ting ting" sound (panel khola thakle) + Web Push helpers (phone / laptop).

let ctx = null
let lastChime = 0

export function unlockAudio() {
    try {
        const AC = window.AudioContext || window.webkitAudioContext
        if (!AC) return
        if (!ctx) ctx = new AC()
        if (ctx.state === 'suspended') ctx.resume()
    } catch (e) {
        /* ignore */
    }
}

/** Browser e prothom click/tap er por-i sound bajano jay — tai ekbar unlock kore rakhi. */
export function installAudioUnlock() {
    const handler = () => {
        unlockAudio()
        ;['click', 'keydown', 'touchstart'].forEach((ev) => document.removeEventListener(ev, handler))
    }
    ;['click', 'keydown', 'touchstart'].forEach((ev) => document.addEventListener(ev, handler, { passive: true }))
}

/** "Ting ting" — notun booking alert. 4 second er moddhe dubar bajbe na (poll + push dutoi ashle). */
export function playChime() {
    const now = Date.now()
    if (now - lastChime < 4000) return
    lastChime = now

    try {
        unlockAudio()
        if (!ctx || ctx.state !== 'running') return
        const t0 = ctx.currentTime
        ;[[880, 0], [1318.5, 0.22], [880, 0.75], [1318.5, 0.97]].forEach(([freq, delay]) => {
            const osc = ctx.createOscillator()
            const gain = ctx.createGain()
            osc.type = 'sine'
            osc.frequency.value = freq
            gain.gain.setValueAtTime(0.0001, t0 + delay)
            gain.gain.exponentialRampToValueAtTime(0.35, t0 + delay + 0.02)
            gain.gain.exponentialRampToValueAtTime(0.0001, t0 + delay + 0.6)
            osc.connect(gain)
            gain.connect(ctx.destination)
            osc.start(t0 + delay)
            osc.stop(t0 + delay + 0.65)
        })
    } catch (e) {
        /* ignore */
    }
}

// ───────────── Web Push ─────────────

export const pushSupported = () =>
    typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window

export const isIOS = () =>
    /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)

export const isStandalone = () =>
    window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true

const urlBase64ToUint8Array = (base64) => {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4)
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'))
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)))
}

const xsrf = () => decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '')

const post = (url, body = {}) =>
    fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: JSON.stringify(body),
    })

export async function currentSubscription() {
    const reg = await navigator.serviceWorker.getRegistration('/sw.js')
    return reg ? reg.pushManager.getSubscription() : null
}

/**
 * Permission chay, subscribe kore, server e save kore.
 * Fail hole { ok:false, reason, step, detail } ferot dey — kon dhaape atkeche bojha jabe.
 */
export async function enablePush(vapidKey) {
    let step = 'permission'
    try {
        let permission = Notification.permission
        if (permission === 'default') permission = await Notification.requestPermission()
        if (permission === 'denied') return { ok: false, reason: 'denied', step }
        if (permission !== 'granted') return { ok: false, reason: 'dismissed', step }

        step = 'service-worker'
        const reg = await navigator.serviceWorker.register('/sw.js')
        await navigator.serviceWorker.ready

        step = 'subscribe'
        let sub = await reg.pushManager.getSubscription()
        if (!sub) {
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(vapidKey),
            })
        }

        step = 'save'
        const res = await post('/admin/push/subscribe', sub.toJSON())
        if (!res.ok) return { ok: false, reason: 'server', step, detail: 'HTTP ' + res.status }
        return { ok: true }
    } catch (e) {
        return { ok: false, reason: 'error', step, detail: (e && e.name ? e.name : 'Error') + (e && e.message ? ': ' + String(e.message).slice(0, 80) : '') }
    }
}

export async function disablePush() {
    const sub = await currentSubscription()
    if (sub) {
        await post('/admin/push/unsubscribe', { endpoint: sub.endpoint })
        await sub.unsubscribe()
    }
}

/** Login er por server e subscription ache kina nishchit kore (ekbar per session). */
export async function resyncSubscription() {
    if (Notification.permission !== 'granted') return
    const sub = await currentSubscription()
    if (!sub) return
    if (sessionStorage.getItem('push_synced') === sub.endpoint) return
    const res = await post('/admin/push/subscribe', sub.toJSON())
    if (res.ok) sessionStorage.setItem('push_synced', sub.endpoint)
}

export async function sendTestPush() {
    const res = await post('/admin/push/test')
    try {
        return await res.json()
    } catch (e) {
        return { ok: false }
    }
}
