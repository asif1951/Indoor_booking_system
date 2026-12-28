<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SearchSelect from '@/Components/SearchSelect.vue'
import ShopSaleEdit from '@/Components/ShopSaleEdit.vue'
import ShopCollect from '@/Components/ShopCollect.vue'
import { notify } from '@/toast'

const props = defineProps({
  tab: { type: String, default: 'sell' },
  filters: { type: Object, required: true },
  list: { type: Object, required: true },
  listTotal: { type: Number, default: null },
  options: { type: Array, default: () => [] },
  due: { type: Number, default: 0 }, // shob somoyer mot baki
  dueCount: { type: Number, default: 0 }, // koyjon er baki ache
  stats: { type: Object, default: null }, // bachai kora period er hisab (Sell / Sales tab)
})

const tabs = [['sell', 'Sell'], ['products', 'Products'], ['purchases', 'Purchases'], ['sales', 'Sales'], ['dues', 'Dues']]
const collecting = ref(null) // jar baki collect hocche

// ---------- filter (backend) ----------
const f = ref({ ...props.filters })
let timer = null
// date shudhu custom range e jay; baki range backend nijei hisab kore
const query = (extra = {}) => {
  const q = { tab: props.tab, ...f.value, ...extra }
  if (q.range !== 'custom') { delete q.from; delete q.to }
  if (q.range === 'today') delete q.range
  return Object.fromEntries(Object.entries(q).filter(([, v]) => v !== ''))
}
const apply = () => {
  clearTimeout(timer)
  router.get(route('admin.shop.index'), query(), { preserveState: true, preserveScroll: true, replace: true })
}
const typed = () => { clearTimeout(timer); timer = setTimeout(apply, 350) }
const blank = () => ({ search: '', status: '', method: '' })
const openTab = (tab) => {
  clearTimeout(timer)
  f.value = { ...f.value, ...blank() } // period tab bodlaleo thake
  router.get(route('admin.shop.index'), query({ tab: tab === 'sell' ? '' : tab }), { preserveState: true })
}
const filtered = computed(() => Object.keys(blank()).some((k) => f.value[k] !== ''))
const reset = () => { f.value = { ...f.value, ...blank() }; apply() }

// ---------- period ----------
const ranges = [['today', 'Today'], ['week', 'This Week'], ['month', 'This Month'], ['all', 'All Time'], ['custom', 'Custom']]
const periodName = computed(() => ranges.find((r) => r[0] === props.filters.range)?.[1] ?? '')
const setRange = (range) => {
  f.value.range = range
  apply()
}
onBeforeUnmount(() => clearTimeout(timer))

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin')
const money = (v) => '৳' + Number(v || 0).toLocaleString('en-IN')
const onError = (errors) => notify.error(Object.values(errors)[0])

// ---------- sell ----------
const cart = ref({}) // id => { id, name, price, stock, qty } (page / search bodlaleo thake)
const method = ref('cash')
const selling = ref(false)
const customer = ref({ name: '', phone: '', paid: '' })
const methods = ['cash', 'bkash', 'nagad', 'due']
const clearCart = () => {
  cart.value = {}
  discount.value = 0
  method.value = 'cash'
  customer.value = { name: '', phone: '', paid: '' }
}

const lines = computed(() => Object.values(cart.value))
const subtotal = computed(() => lines.value.reduce((s, l) => s + l.price * l.qty, 0))
const discount = ref(0)
const total = computed(() => Math.max(0, Math.round((subtotal.value - Number(discount.value || 0)) * 100) / 100))

const change = (p, step) => {
  let qty = (cart.value[p.id]?.qty || 0) + step
  if (p.stock !== null && qty > p.stock) {
    notify.error(`Only ${p.stock} ${p.name} left.`)
    qty = p.stock
  }
  if (qty > 0) cart.value = { ...cart.value, [p.id]: { id: p.id, name: p.name, price: p.price, stock: p.stock, qty } }
  else {
    const { [p.id]: _, ...rest } = cart.value
    cart.value = rest
  }
}

// cart theke-i aro product add (stock shesh / inactive bad)
const addOptions = computed(() =>
  props.options
    .filter((p) => p.is_active && p.stock !== 0)
    .map((p) => ({ value: p.id, label: `${p.name} · ${money(p.price)}` + (p.stock === null ? '' : ` (${p.stock} in stock)`) }))
)
const addToCart = (id) => {
  const p = props.options.find((o) => o.id === id)
  if (p) change(p, 1)
}

const sell = () => {
  if (!lines.value.length || selling.value) return
  const isDue = method.value === 'due'
  if (Number(discount.value || 0) < 0 || Number(discount.value || 0) > subtotal.value) return notify.error('Discount cannot be more than the total.')
  if (isDue) {
    if (!customer.value.name.trim()) return notify.error('Customer name is required for a due sale.')
    if (!/^01[3-9]\d{8}$/.test(customer.value.phone.trim())) return notify.error('Enter a valid 11-digit mobile number.')
    if (Number(customer.value.paid || 0) >= total.value) return notify.error('Paid amount must be less than the total.')
  }
  selling.value = true
  router.post(
    route('admin.shop.sell'),
    {
      items: lines.value.map((l) => ({ id: l.id, qty: l.qty })),
      payment_method: method.value,
      discount: discount.value || 0,
      ...(isDue ? { customer_name: customer.value.name.trim(), customer_phone: customer.value.phone.trim(), paid: customer.value.paid || 0 } : {}),
    },
    { preserveScroll: true, onSuccess: clearCart, onError, onFinish: () => { selling.value = false } }
  )
}

// ---------- product add / edit / stock ----------
const modal = ref(null) // 'product' | 'purchase'
const current = ref(null)
const form = useForm({ name: '', cost_price: '', price: '', stock: '', is_active: true })
const buy = useForm({ items: [], add_expense: true })

const openProduct = (p = null) => {
  current.value = p
  form.clearErrors()
  form.name = p?.name ?? ''
  form.cost_price = p?.cost_price ?? ''
  form.price = p?.price ?? ''
  form.stock = p?.stock ?? ''
  form.is_active = p?.is_active ?? true
  modal.value = 'product'
}
// ---------- purchase (maal kena) ----------
let rowKey = 0
const newRow = (id = '') => ({ key: ++rowKey, id, qty: '', cost: '', typed: false })
const openPurchase = (p = null) => {
  buy.items = [newRow(p?.id ?? '')]
  buy.add_expense = true
  buy.clearErrors()
  modal.value = 'purchase'
}
const productOptions = computed(() =>
  props.options.map((p) => ({ value: p.id, label: p.name + (p.stock === null ? '' : ` (${p.stock} in stock)`) }))
)
// kena dam jana thakle mot dam nije boshe (hate likhle ar bodlay na)
const fillCost = (row) => {
  const unit = Number(props.options.find((p) => p.id === row.id)?.cost_price || 0)
  if (!row.typed) row.cost = unit && row.qty ? Math.round(row.qty * unit * 100) / 100 : ''
}
const buyTotal = computed(() => buy.items.reduce((s, r) => s + Number(r.cost || 0), 0))
const close = () => { modal.value = null }

const unitProfit = computed(() =>
  form.price !== '' && form.cost_price !== '' ? Math.round((form.price - form.cost_price) * 100) / 100 : null
)

const saveProduct = () => {
  const opts = { preserveScroll: true, onSuccess: close }
  // notun product e stock pathai na (Purchase diye barbe)
  form.transform((d) => (current.value ? d : { name: d.name, cost_price: d.cost_price, price: d.price, is_active: d.is_active }))
  if (current.value) form.put(route('admin.shop.products.update', current.value.id), opts)
  else form.post(route('admin.shop.products.store'), opts)
}
const savePurchase = () =>
  buy
    .transform((d) => ({ add_expense: d.add_expense, items: d.items.map((r) => ({ id: r.id, qty: r.qty, cost: r.cost })) }))
    .post(route('admin.shop.purchase'), { preserveScroll: true, onSuccess: close, onError })
const removeProduct = (p) => {
  if (confirm(`Delete ${p.name}?`)) router.delete(route('admin.shop.products.destroy', p.id), { preserveScroll: true, onError })
}
const editing = ref(null) // je sale edit hocche
const removeSale = (s) => {
  if (confirm(`Delete this sale (${money(s.total)})? Stock will be restored.`)) {
    router.delete(route('admin.shop.sales.destroy', s.id), { preserveScroll: true, onError })
  }
}

const card = 'rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700/70'
const input = 'w-full rounded-xl border-slate-200 bg-slate-50 px-3 py-2.5 text-base text-slate-800 placeholder-slate-400 focus:border-emerald-500 focus:ring-emerald-500 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:placeholder-slate-500'
const label = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400'
const field = 'h-10 w-full min-w-0 rounded-xl border-slate-200 bg-white px-3 text-base text-slate-800 placeholder-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:placeholder-slate-500'
const muted = 'text-xs text-slate-500 dark:text-slate-400'
const head = 'hidden gap-4 border-b border-slate-200 bg-slate-50 px-5 py-2.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 md:grid dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-400'
const action = 'rounded-lg px-2.5 py-1.5 text-xs font-bold ring-1 ring-inset transition'
const actions = {
  edit: action + ' text-slate-700 ring-slate-200 hover:bg-slate-100 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-800',
  buy: action + ' text-emerald-700 ring-emerald-200 hover:bg-emerald-50 dark:text-emerald-400 dark:ring-emerald-500/30 dark:hover:bg-emerald-500/10',
  remove: action + ' text-rose-600 ring-rose-200 hover:bg-rose-50 dark:text-rose-400 dark:ring-rose-500/30 dark:hover:bg-rose-500/10',
}
const methodBadge = {
  cash: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
  bkash: 'bg-pink-50 text-pink-700 ring-pink-200 dark:bg-pink-500/10 dark:text-pink-300 dark:ring-pink-500/30',
  nagad: 'bg-orange-50 text-orange-700 ring-orange-200 dark:bg-orange-500/10 dark:text-orange-300 dark:ring-orange-500/30',
  due: 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30',
}
const stockBadge = (stock) => stock === null
  ? 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
  : stock <= 5 ? 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'
const stockText = (stock) => (stock === null ? 'No stock count' : stock === 0 ? 'Out of stock' : stock + ' in stock')

const cards = computed(() => {
  const s = props.stats
  return [
    { key: 'sold', title: 'Sales', value: s.sold, note: `${s.count} sale(s)` + (s.discount > 0 ? ` · discount ${money(s.discount)}` : ''),
      tone: 'bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400', icon: 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z' },
    { key: 'received', title: 'Money received', value: s.received, note: 'Includes due collected',
      tone: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400', icon: 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z' },
    { key: 'due', title: 'Due', value: s.due, note: `All time ${money(props.due)}`, href: route('admin.shop.index', { tab: 'dues' }),
      tone: 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400', icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z' },
    ...(s.profit === null ? [] : [{ key: 'profit', title: 'Profit', value: s.profit, note: 'Sale price − purchase price',
      tone: 'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-400', icon: 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6' }]),
  ]
})
</script>

<template>
  <Head title="Shop" />

  <AuthenticatedLayout>
    <div class="w-full space-y-5" :class="tab === 'sell' && lines.length ? (method === 'due' ? 'pb-[31rem] sm:pb-[23rem]' : 'pb-[21rem] sm:pb-64') : ''">
      <!-- header -->
      <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
          <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">Shop</h1>
          <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Water, cold drinks and other items</p>
        </div>
        <div class="flex gap-2">
          <button v-if="options.length" type="button" @click="openPurchase()" class="rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-800">+ Purchase</button>
          <button v-if="isAdmin" type="button" @click="openProduct()" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-emerald-700">+ Add product</button>
        </div>
      </header>

      <!-- tabs -->
      <nav class="flex overflow-x-auto sm:gap-1 border-b border-slate-200 dark:border-slate-700" aria-label="Shop sections">
        <button v-for="t in tabs" :key="t[0]" type="button" @click="openTab(t[0])" :aria-current="tab === t[0] ? 'page' : undefined"
          class="-mb-px flex-1 whitespace-nowrap border-b-2 px-1.5 sm:px-4 py-2.5 text-sm font-bold transition sm:flex-none"
          :class="tab === t[0] ? 'border-emerald-600 text-emerald-700 dark:border-emerald-400 dark:text-emerald-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'">
          {{ t[1] }}
          <span v-if="t[0] === 'dues' && dueCount" class="ml-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1.5 text-[11px] font-bold tabular-nums text-white" :aria-label="`${dueCount} customers with due`">{{ dueCount }}</span>
        </button>
      </nav>

      <!-- period filter -->
      <div v-if="tab !== 'products' && tab !== 'dues'" class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex max-w-full gap-1 overflow-x-auto rounded-xl bg-slate-200/60 p-1 dark:bg-slate-800" role="group" aria-label="Period">
          <button v-for="r in ranges" :key="r[0]" type="button" @click="setRange(r[0])" :aria-pressed="f.range === r[0]"
            class="whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-bold transition sm:px-4 sm:text-sm"
            :class="f.range === r[0] ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-600 dark:text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'">{{ r[1] }}</button>
        </div>
        <div v-if="f.range === 'custom'" class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:items-center">
          <input v-model="f.from" @change="apply" type="date" :max="f.to || undefined" aria-label="From date" :class="[field, 'appearance-none sm:!w-44']" />
          <input v-model="f.to" @change="apply" type="date" :min="f.from || undefined" aria-label="To date" :class="[field, 'appearance-none sm:!w-44']" />
        </div>
      </div>

      <!-- summary -->
      <div v-if="tab === 'sell' || tab === 'sales'" class="grid grid-cols-2 gap-3" :class="cards.length === 4 ? 'xl:grid-cols-4' : 'lg:grid-cols-3'">
        <component :is="c.href ? Link : 'div'" v-for="c in cards" :key="c.key" :href="c.href" :class="[card, 'p-4', c.href ? 'transition hover:ring-slate-300 dark:hover:ring-slate-500' : '']">
          <div class="flex items-center justify-between gap-2">
            <p class="min-w-0 truncate text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ c.title }}</p>
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" :class="c.tone">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" :d="c.icon" /></svg>
            </span>
          </div>
          <p class="mt-2 break-words text-xl font-extrabold tabular-nums sm:text-2xl" :class="c.value < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'">{{ money(c.value) }}</p>
          <p class="mt-1" :class="muted">{{ c.note }}</p>
        </component>
      </div>

      <!-- list -->
      <section :class="[card, 'overflow-hidden']">
        <div class="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700">
          <div class="min-w-0">
            <h2 class="text-base font-extrabold text-slate-900 dark:text-white">{{ { sell: 'Tap a product to sell', products: 'Products', purchases: 'Purchase history', sales: 'Sales history', dues: 'Customers with due' }[tab] }}</h2>
            <p :class="muted">{{ list.total }} {{ tab === 'dues' ? 'customer(s)' : 'record(s)' }}<template v-if="listTotal !== null"> · Total {{ money(listTotal) }}</template></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-0 flex-1 basis-48 sm:w-64 sm:flex-none">
              <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
              <input v-model="f.search" @input="typed" type="search" enterkeyhint="search" aria-label="Search" :placeholder="tab === 'sales' ? 'Item, name or mobile' : tab === 'dues' ? 'Name or mobile' : 'Product name'" :class="[field, 'pl-9']" />
            </div>
            <select v-if="tab === 'products'" v-model="f.status" @change="apply" aria-label="Status" :class="[field, '!w-auto pr-8']">
              <option value="">All products</option>
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="low">Low stock (5 or less)</option>
            </select>
            <select v-if="tab === 'sales'" v-model="f.method" @change="apply" aria-label="Payment" :class="[field, '!w-auto pr-8']">
              <option value="">All payments</option>
              <option value="cash">Cash</option>
              <option value="bkash">bKash</option>
              <option value="nagad">Nagad</option>
              <option value="due">Due</option>
            </select>
            <button v-if="filtered" type="button" @click="reset" :class="actions.remove">✕ Clear</button>
          </div>
        </div>

        <div v-if="!list.data.length" class="px-4 py-14 text-center">
          <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ filtered ? 'Nothing found.' : tab === 'dues' ? 'No dues left.' : tab === 'sell' || tab === 'products' ? 'No products yet.' : filters.range === 'all' ? 'Nothing here yet.' : 'Nothing in this period.' }}</p>
          <p class="mt-1" :class="muted">{{ filtered ? 'Try a different search.' : tab === 'dues' ? 'Every shop sale is fully paid.' : tab === 'sell' || tab === 'products' ? 'Add water, cold drinks and so on.' : filters.range === 'all' ? '' : 'Choose “All Time” to see older records.' }}</p>
        </div>

        <!-- sell -->
        <div v-else-if="tab === 'sell'" class="grid grid-cols-2 gap-3 p-4 sm:[grid-template-columns:repeat(auto-fill,minmax(180px,1fr))]">
          <div v-for="p in list.data" :key="p.id" class="relative flex flex-col overflow-hidden rounded-xl bg-white ring-1 transition dark:bg-slate-800/50"
            :class="cart[p.id] ? 'ring-2 ring-emerald-500' : 'ring-slate-200 hover:ring-slate-300 dark:ring-slate-700 dark:hover:ring-slate-500'">
            <span v-if="cart[p.id]" class="absolute right-2 top-2 flex h-6 min-w-6 items-center justify-center rounded-full bg-emerald-600 px-1.5 text-xs font-bold text-white">{{ cart[p.id].qty }}</span>
            <button type="button" @click="change(p, 1)" :disabled="p.stock === 0" class="block w-full flex-1 p-4 text-left active:bg-emerald-50 disabled:opacity-50 dark:active:bg-slate-700">
              <span class="block truncate pr-6 text-sm font-bold text-slate-800 dark:text-slate-100">{{ p.name }}</span>
              <span class="mt-1 block text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ money(p.price) }}</span>
              <span class="mt-2 inline-block rounded-md px-2 py-0.5 text-[11px] font-bold" :class="stockBadge(p.stock)">{{ stockText(p.stock) }}</span>
            </button>
            <button type="button" @click="openPurchase(p)" class="w-full border-t border-slate-100 py-2 text-xs font-bold text-slate-500 hover:bg-slate-50 hover:text-emerald-700 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-700 dark:hover:text-emerald-400">+ Purchase</button>
          </div>
        </div>

        <!-- products -->
        <template v-else-if="tab === 'products'">
          <div :class="[head, 'md:grid-cols-[minmax(0,1fr)_6rem_6rem_9rem_15rem]']">
            <span>Product</span><span class="text-right">Sale</span><span class="text-right">Buy</span><span>Stock</span><span class="text-right">Actions</span>
          </div>
          <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="p in list.data" :key="p.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 hover:bg-slate-50 md:grid md:grid-cols-[minmax(0,1fr)_6rem_6rem_9rem_15rem] md:px-5 dark:hover:bg-slate-800/40">
              <p class="w-full min-w-0 break-words text-sm font-bold text-slate-800 md:w-auto dark:text-slate-100">{{ p.name }}
                <span v-if="!p.is_active" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-slate-500 dark:bg-slate-800 dark:text-slate-400">Inactive</span>
              </p>
              <p class="text-sm font-bold tabular-nums text-slate-900 md:text-right dark:text-white"><span class="md:hidden" :class="muted">Sale </span>{{ money(p.price) }}</p>
              <p class="text-sm tabular-nums text-slate-500 md:text-right dark:text-slate-400"><span class="md:hidden" :class="muted">Buy </span>{{ p.cost_price != null ? money(p.cost_price) : '—' }}</p>
              <p><span class="rounded-md px-2 py-0.5 text-[11px] font-bold" :class="stockBadge(p.stock)">{{ stockText(p.stock) }}</span></p>
              <div class="flex w-full justify-end gap-2 md:w-auto">
                <button type="button" @click="openPurchase(p)" :class="actions.buy">Purchase</button>
                <button v-if="isAdmin" type="button" @click="openProduct(p)" :class="actions.edit">Edit</button>
                <button v-if="isAdmin" type="button" @click="removeProduct(p)" :class="actions.remove">Delete</button>
              </div>
            </li>
          </ul>
        </template>

        <!-- purchases -->
        <template v-else-if="tab === 'purchases'">
          <div :class="[head, 'md:grid-cols-[10rem_minmax(0,1fr)_8rem]']"><span>Date</span><span>Item</span><span class="text-right">Cost</span></div>
          <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="b in list.data" :key="b.id" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-50 md:grid md:grid-cols-[10rem_minmax(0,1fr)_8rem] md:gap-4 md:px-5 dark:hover:bg-slate-800/40">
              <p class="hidden md:block" :class="muted">{{ b.date }}</p>
              <p class="min-w-0 break-words text-sm font-semibold text-slate-800 dark:text-slate-100">{{ b.title }}<span class="block md:hidden" :class="muted">{{ b.date }}</span></p>
              <p class="shrink-0 text-right text-sm font-extrabold tabular-nums text-slate-900 dark:text-white">{{ money(b.amount) }}</p>
            </li>
          </ul>
        </template>

        <!-- dues -->
        <template v-else-if="tab === 'dues'">
          <div :class="[head, 'md:grid-cols-[minmax(0,13rem)_minmax(0,1fr)_7rem_7rem_6rem]']">
            <span>Customer</span><span>Items</span><span class="text-right">Paid</span><span class="text-right">Due</span><span></span>
          </div>
          <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="d in list.data" :key="d.phone" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-3 hover:bg-slate-50 md:grid-cols-[minmax(0,13rem)_minmax(0,1fr)_7rem_7rem_6rem] md:px-5 dark:hover:bg-slate-800/40">
              <div class="min-w-0">
                <p class="break-words text-sm font-bold text-slate-800 dark:text-slate-100">{{ d.name }}</p>
                <a :href="`tel:${d.phone}`" class="hover:underline" :class="muted">{{ d.phone }}</a>
              </div>
              <div class="order-3 min-w-0 md:order-none">
                <p class="break-words text-sm text-slate-600 dark:text-slate-300">{{ d.items }}</p>
                <p :class="muted">Since {{ d.since }}<span v-if="d.paid > 0" class="md:hidden"> · paid {{ money(d.paid) }}</span></p>
              </div>
              <p class="hidden text-right text-sm tabular-nums text-slate-500 md:block dark:text-slate-400">{{ money(d.paid) }}</p>
              <p class="order-2 text-right text-base font-extrabold tabular-nums text-rose-600 md:order-none md:text-sm dark:text-rose-400">{{ money(d.due) }}</p>
              <div class="order-4 text-right md:order-none">
                <button type="button" @click="collecting = d" class="rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-700">Collect</button>
              </div>
            </li>
          </ul>
        </template>

        <!-- sales -->
        <template v-else>
          <div :class="[head, 'md:grid-cols-[minmax(0,1fr)_minmax(0,13rem)_5rem_7rem_9rem]']">
            <span>Items</span><span>Sold by / customer</span><span>Payment</span><span class="text-right">Amount</span><span class="text-right">{{ isAdmin ? 'Actions' : '' }}</span>
          </div>
          <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="s in list.data" :key="s.id" class="px-4 py-3 hover:bg-slate-50 md:px-5 dark:hover:bg-slate-800/40">
              <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 md:grid-cols-[minmax(0,1fr)_minmax(0,13rem)_5rem_7rem_9rem]">
                <div class="min-w-0">
                  <p class="break-words text-sm font-bold text-slate-800 dark:text-slate-100">{{ s.items }}</p>
                  <p :class="muted">{{ s.time }}</p>
                </div>
                <div class="order-3 min-w-0 md:order-none" :class="muted">
                  <p class="truncate font-semibold text-slate-600 dark:text-slate-300">{{ s.by || '—' }}</p>
                  <p v-if="s.customer" class="break-words">{{ s.customer }} · {{ s.phone }}</p>
                </div>
                <div class="order-4 text-right md:order-none md:text-left">
                  <span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize ring-1 ring-inset" :class="methodBadge[s.method] ?? methodBadge.cash">{{ s.method }}</span>
                </div>
                <div class="order-2 text-right tabular-nums md:order-none">
                  <p class="text-sm font-extrabold text-slate-900 dark:text-white">{{ money(s.total) }}</p>
                  <p v-if="s.discount > 0" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400">Discount {{ money(s.discount) }}</p>
                  <p v-if="s.due > 0" class="text-[11px] font-bold text-rose-600 dark:text-rose-400">Due {{ money(s.due) }}</p>
                </div>
                <div v-if="isAdmin" class="order-5 col-span-2 flex justify-end gap-2 md:order-none md:col-span-1">
                  <button type="button" @click="editing = s" :class="actions.edit">Edit</button>
                  <button type="button" @click="removeSale(s)" :class="actions.remove">Delete</button>
                </div>
              </div>
              <p v-if="s.edited" class="mt-2 break-words rounded-lg bg-amber-50 px-3 py-1.5 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
                <b>Edited</b> by {{ s.edited.by }}, {{ s.edited.at }} · before: {{ s.edited.before.items }}, total {{ money(s.edited.before.total) }}, paid {{ money(s.edited.before.paid) }}<template v-if="s.edited.note"> · {{ s.edited.note }}</template>
              </p>
            </li>
          </ul>
        </template>

        <div v-if="list.last_page > 1" class="flex items-center justify-between gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-700">
          <Link v-if="list.prev_page_url" :href="list.prev_page_url" preserve-state :class="actions.edit">← Previous</Link>
          <span v-else></span>
          <span :class="muted">Page {{ list.current_page }} of {{ list.last_page }}</span>
          <Link v-if="list.next_page_url" :href="list.next_page_url" preserve-state :class="actions.edit">Next →</Link>
          <span v-else></span>
        </div>
      </section>
    </div>

    <ShopCollect :target="collecting" @close="collecting = null" />

    <!-- cart bar -->
    <div v-if="tab === 'sell' && lines.length" class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white px-4 py-3 shadow-[0_-8px_24px_rgba(15,23,42,0.12)] lg:left-64 dark:border-slate-700 dark:bg-slate-900" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))">
      <div class="mx-auto max-h-[70dvh] max-w-4xl overflow-y-auto">
        <div class="mb-1 flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-300">Cart</span>
          <button type="button" @click="clearCart" class="rounded-lg px-2 py-1 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10">✕ Cancel</button>
        </div>
        <div class="max-h-28 space-y-1 overflow-y-auto">
          <div v-for="l in lines" :key="l.id" class="flex items-center justify-between gap-2 text-sm">
            <span class="min-w-0 truncate font-semibold text-slate-700 dark:text-slate-200">{{ l.name }}</span>
            <span class="flex shrink-0 items-center gap-2">
              <button type="button" @click="change(l, -1)" class="h-7 w-7 rounded-lg border border-slate-300 font-bold dark:border-slate-600 dark:text-white" aria-label="Less">−</button>
              <span class="w-7 text-center font-bold dark:text-white">{{ l.qty }}</span>
              <button type="button" @click="change(l, 1)" class="h-7 w-7 rounded-lg border border-slate-300 font-bold dark:border-slate-600 dark:text-white" aria-label="More">+</button>
              <span class="w-16 text-right font-bold dark:text-white">{{ money(l.price * l.qty) }}</span>
              <button type="button" @click="change(l, -l.qty)" class="h-7 w-7 rounded-lg text-sm font-bold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" :aria-label="`Remove ${l.name}`" title="Remove">✕</button>
            </span>
          </div>
        </div>
        <SearchSelect :model-value="''" :options="addOptions" placeholder="+ Add another product" aria-label="Add another product" :class="[input, 'mt-2']" @update:model-value="addToCart" />
        <div class="mt-2 flex items-center justify-between gap-3 border-t border-slate-200 pt-2 text-sm dark:border-slate-700">
          <span class="text-slate-500 dark:text-slate-300">Subtotal <b class="text-slate-800 dark:text-white">{{ money(subtotal) }}</b></span>
          <label class="flex items-center gap-2 font-semibold text-slate-600 dark:text-slate-300">Discount ৳
            <input v-model="discount" @focus="$event.target.select()" type="number" min="0" :max="subtotal" step="any" inputmode="decimal" :class="[input, '!w-24 text-right']" />
          </label>
        </div>
        <div v-if="method === 'due'" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
          <input v-model="customer.name" type="text" maxlength="100" placeholder="Customer name *" aria-label="Customer name" :class="input" />
          <input v-model="customer.phone" type="tel" inputmode="numeric" maxlength="11" placeholder="Mobile 01XXXXXXXXX *" aria-label="Mobile number" :class="input" />
          <input v-model="customer.paid" type="number" min="0" step="any" placeholder="Paid now (optional)" aria-label="Paid now" :class="input" />
        </div>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
          <div class="flex gap-1.5">
            <button v-for="m in methods" :key="m" type="button" @click="method = m" class="rounded-lg border px-3 py-2 text-xs font-bold capitalize" :class="method === m ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-200 text-slate-600 dark:border-slate-600 dark:text-slate-300'">{{ m }}</button>
          </div>
          <button type="button" @click="sell" :disabled="selling" class="grow rounded-xl bg-emerald-600 px-6 py-3 text-sm font-bold text-white disabled:opacity-50 sm:grow-0">
            {{ selling ? 'Selling…' : method === 'due' ? 'Sell on due · ' + money(total - Number(customer.paid || 0)) : 'Sell · ' + money(total) }}
          </button>
        </div>
      </div>
    </div>

    <ShopSaleEdit v-if="editing" :sale="editing" :products="options" @close="editing = null" />

    <!-- add / edit / stock -->
    <div v-if="modal" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/60 sm:items-center sm:p-4" @click.self="close">
      <form class="max-h-[92dvh] w-full space-y-3 overflow-y-auto rounded-t-3xl bg-white p-5 sm:max-w-md sm:rounded-2xl dark:bg-slate-900 dark:ring-1 dark:ring-slate-700" @submit.prevent="modal === 'product' ? saveProduct() : savePurchase()">
        <template v-if="modal === 'product'">
          <h2 class="font-bold text-slate-800 dark:text-white">{{ current ? 'Edit product' : 'Add product' }}</h2>
          <div>
            <label :class="label">Name</label>
            <input v-model="form.name" type="text" required maxlength="80" placeholder="Water 500ml" :class="input" />
            <p v-if="form.errors.name" class="mt-1 text-xs text-red-500">{{ form.errors.name }}</p>
          </div>
          <div>
            <label :class="label">Purchase price per piece (৳)</label>
            <input v-model="form.cost_price" type="number" required min="0" step="any" :class="input" />
            <p v-if="form.errors.cost_price" class="mt-1 text-xs text-red-500">{{ form.errors.cost_price }}</p>
          </div>
          <div>
            <label :class="label">Sale price (৳)</label>
            <input v-model="form.price" type="number" required min="1" step="any" :class="input" />
            <p v-if="form.errors.price" class="mt-1 text-xs text-red-500">{{ form.errors.price }}</p>
            <p v-if="unitProfit !== null" class="mt-1 text-xs font-semibold" :class="unitProfit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
              {{ unitProfit < 0 ? 'Loss' : 'Profit' }} {{ money(Math.abs(unitProfit)) }} per piece
            </p>
          </div>
          <div v-if="current">
            <label :class="label">Stock (only to correct a mistake; empty = no stock count)</label>
            <input v-model="form.stock" type="number" min="0" step="1" :class="input" />
            <p v-if="form.errors.stock" class="mt-1 text-xs text-red-500">{{ form.errors.stock }}</p>
          </div>
          <p v-else class="text-xs text-slate-500 dark:text-slate-300">Stock starts at 0. Use “+ Purchase” when goods arrive.</p>
          <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
            <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-emerald-600 dark:text-emerald-400" /> Active (show for sale)
          </label>
        </template>

        <template v-else>
          <h2 class="font-bold text-slate-800 dark:text-white">Purchase stock</h2>
          <div v-for="(row, i) in buy.items" :key="row.key" class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-600">
            <div class="flex items-center justify-between">
              <label :class="label">Product</label>
              <button v-if="buy.items.length > 1" type="button" @click="buy.items.splice(i, 1)" class="text-xs font-bold text-rose-600 dark:text-rose-400">Remove</button>
            </div>
            <SearchSelect v-model="row.id" :options="productOptions" :class="input" aria-label="Product" @update:model-value="fillCost(row)" />
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label :class="label">Quantity</label>
                <input v-model="row.qty" @input="fillCost(row)" type="number" required min="1" step="1" :class="input" />
              </div>
              <div>
                <label :class="label">Total cost (৳)</label>
                <input v-model="row.cost" @input="row.typed = true" type="number" required min="0" step="any" :class="input" />
              </div>
            </div>
          </div>
          <button type="button" @click="buy.items.push(newRow())" class="text-sm font-bold text-emerald-600 dark:text-emerald-400">+ Another product</button>
          <p class="text-sm font-extrabold text-slate-800 dark:text-white">Total {{ money(buyTotal) }}</p>
          <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">
            <input v-model="buy.add_expense" type="checkbox" class="mt-0.5 rounded border-slate-300 text-emerald-600 dark:text-emerald-400" />
            <span>
              Save to Expenses
              <span class="block text-xs font-medium text-slate-500 dark:text-slate-300">Untick if you add this cost from the Expenses page yourself.</span>
            </span>
          </label>
          <p v-if="Object.keys(buy.errors).length" class="text-xs text-red-500">{{ Object.values(buy.errors)[0] }}</p>
        </template>

        <div class="flex gap-2 pt-1">
          <button type="button" @click="close" class="flex-1 rounded-xl border border-slate-200 py-2.5 text-sm font-bold text-slate-600 dark:border-slate-600 dark:text-slate-300">Cancel</button>
          <button type="submit" :disabled="form.processing || buy.processing" class="flex-1 rounded-xl bg-emerald-600 py-2.5 text-sm font-bold text-white disabled:opacity-50">Save</button>
        </div>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
