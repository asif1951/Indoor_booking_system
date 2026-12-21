// Scroll reveal (home page er moton zoom in / slide) — shob public page e v-reveal / v-reveal:zoom
// Shudhu opacity + transform animate hoy (GPU), IntersectionObserver ekta-i, reduced-motion e bondho.
let observer = null

const getObserver = () => {
  if (observer || typeof IntersectionObserver === 'undefined') return observer
  observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('cf-in')
          observer.unobserve(entry.target)
        }
      })
    },
    { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
  )
  return observer
}

export const vReveal = {
  mounted(el, binding) {
    if (typeof window === 'undefined') return
    const obs = getObserver()
    if (!obs || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    el.classList.add('cf-reveal')
    if (binding.arg) el.classList.add('cf-reveal-' + binding.arg)
    if (binding.value) el.style.animationDelay = `${binding.value}ms`
    obs.observe(el)
  },
  unmounted(el) {
    if (observer) observer.unobserve(el)
  },
}
