// Modal / drawer khola thakle pichoner page scroll hobe na.
// html e lagay, karon html er nijer overflow thakle body er lock kaj kore na.
export function lockScroll(on) {
    if (typeof document === 'undefined') return
    const root = document.documentElement
    if (on) {
        if (root.style.overflow === 'hidden') return
        // scrollbar chole gele page jeno na nore
        const bar = window.innerWidth - root.clientWidth
        root.style.overflow = 'hidden'
        if (bar > 0) document.body.style.paddingRight = bar + 'px'
    } else {
        root.style.overflow = ''
        document.body.style.paddingRight = ''
    }
}
