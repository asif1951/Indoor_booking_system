<script setup>
// Type kore khuje paoa jay emon dropdown. List body te teleport hoy, tai modal / table er bhitore kete jay na.
import { computed, nextTick, onBeforeUnmount, ref } from 'vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
  modelValue: { type: [String, Number, null], default: '' },
  options: { type: Array, default: () => [] }, // [{ value, label }]
  placeholder: { type: String, default: 'Select…' },
})
const emit = defineEmits(['update:modelValue'])

const input = ref(null)
const list = ref(null)
const open = ref(false)
const query = ref('')
const active = ref(0)
const style = ref({})

const same = (a, b) => String(a ?? '') === String(b ?? '')
const selected = computed(() => props.options.find((o) => same(o.value, props.modelValue)))
const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  return q ? props.options.filter((o) => String(o.label).toLowerCase().includes(q)) : props.options
})

const place = () => {
  if (!input.value) return
  const r = input.value.getBoundingClientRect()
  const below = window.innerHeight - r.bottom
  const up = below < 220 && r.top > below
  style.value = {
    left: r.left + 'px',
    width: r.width + 'px',
    maxHeight: Math.max(120, Math.min(260, (up ? r.top : below) - 12)) + 'px',
    ...(up ? { bottom: window.innerHeight - r.top + 4 + 'px' } : { top: r.bottom + 4 + 'px' }),
  }
}

const listen = (on) => {
  const fn = on ? 'addEventListener' : 'removeEventListener'
  window[fn]('scroll', place, true)
  window[fn]('resize', place)
}

const show = () => {
  if (open.value) return
  query.value = ''
  active.value = Math.max(0, props.options.findIndex((o) => same(o.value, props.modelValue)))
  place()
  open.value = true
  listen(true)
}
const hide = () => {
  open.value = false
  listen(false)
}
const pick = (o) => {
  emit('update:modelValue', o.value)
  hide()
  input.value?.blur()
}
const onInput = (e) => {
  show()
  query.value = e.target.value
  active.value = 0
}
const move = (step) => {
  if (!open.value) return show()
  const n = filtered.value.length
  if (!n) return
  active.value = (active.value + step + n) % n
  nextTick(() => list.value?.children[active.value]?.scrollIntoView({ block: 'nearest' }))
}
const onEnter = (e) => {
  if (!open.value) return
  e.preventDefault()
  const o = filtered.value[active.value]
  if (o) pick(o)
}
const onEsc = (e) => {
  if (!open.value) return
  e.stopPropagation() // modal bondho na hoye shudhu list bondho hobe
  hide()
}

onBeforeUnmount(() => listen(false))
</script>

<template>
  <input
    ref="input"
    v-bind="$attrs"
    type="text"
    role="combobox"
    autocomplete="off"
    :aria-expanded="open"
    :value="open ? query : selected?.label ?? ''"
    :placeholder="open ? 'Type to search…' : placeholder"
    @focus="show"
    @click="show"
    @blur="hide"
    @input="onInput"
    @keydown.down.prevent="move(1)"
    @keydown.up.prevent="move(-1)"
    @keydown.enter="onEnter"
    @keydown.esc="onEsc"
  />
  <Teleport to="body">
    <ul
      v-if="open"
      ref="list"
      role="listbox"
      :style="style"
      class="fixed z-[110] overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-xl dark:border-slate-700 dark:bg-slate-800"
      @mousedown.prevent
    >
      <li
        v-for="(o, i) in filtered"
        :key="o.value"
        role="option"
        :aria-selected="same(o.value, modelValue)"
        class="cursor-pointer px-4 py-2.5"
        :class="[
          i === active ? 'bg-emerald-50 dark:bg-slate-700' : '',
          same(o.value, modelValue) ? 'font-bold text-emerald-700 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-200',
        ]"
        @mouseenter="active = i"
        @click="pick(o)"
      >
        {{ o.label }}
      </li>
      <li v-if="!filtered.length" class="px-4 py-2.5 text-slate-500">No match</li>
    </ul>
  </Teleport>
</template>
