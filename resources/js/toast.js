import { reactive } from 'vue'

export const toasts = reactive([])
let nextId = 0
let lastType = ''
let lastAt = 0

function push(type, message, ms) {
    if (!message) return
    const now = Date.now()
    // flash + local onSuccess ekshathe ashle duplicate dekhabe na
    if (type === lastType && now - lastAt < 900) return
    lastType = type
    lastAt = now
    const t = { id: ++nextId, type, message: String(message) }
    toasts.push(t)
    if (toasts.length > 4) toasts.shift()
    setTimeout(() => dismiss(t.id), ms)
}

export function dismiss(id) {
    const i = toasts.findIndex((x) => x.id === id)
    if (i > -1) toasts.splice(i, 1)
}

export const notify = {
    success: (m) => push('success', m, 3800),
    error: (m) => push('error', m, 6000),
}
