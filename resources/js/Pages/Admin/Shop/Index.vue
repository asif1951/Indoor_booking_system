<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SearchSelect from '@/Components/SearchSelect.vue'
import ShopSaleEdit from '@/Components/ShopSaleEdit.vue'
import { notify } from '@/toast'

const props = defineProps({
  tab: { type: String, default: 'sell' },
  filters: { type: Object, required: true },
  list: { type: Object, required: true },
  listTotal: { type: Number, default: null },
  options: { type: Array, default: () => [] },
  due: { type: Number, default: 0 }, // shob somoyer mot baki
  stats: { type: Object, required: true }, // bachai kora period er hisab
})

const tabs = [['sell', 'Sell'], ['products', 'Products'], ['purchases', 'Purchases'], ['sales', 'Sales']]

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

const card = 'rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800'
const input = 'w-full rounded-xl border-slate-200 bg-slate-50 px-3 py-2.5 text-base text-slate-800 focus:border-blue-500 focus:ring-blue-500 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white'
const label = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-300'
const field = 'h-11 w-full min-w-0 rounded-xl border-slate-200 bg-white px-3 text-base text-slate-800 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 sm:text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white'
</script>

<template>
  <Head title="Shop" />

  <AuthenticatedLayout>
    <div class="w-full space-y-5" :class="tab === 'sell' && lines.length ? (method === 'due' ? 'pb-[28rem] sm:pb-80' : 'pb-72 sm:pb-52') : ''">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Shop</h1>
          <p class="mt-1 text-xs text-slate-500 sm:text-sm dark:text-slate-400">Water, cold drinks and other items. Tap a product to sell it.</p>
        </div>
        <div class="flex gap-2">
          <button v-if="options.length" type="button" @click="openPurchase()" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">+ Purchase</button>
          <button v-if="isAdmin" type="button" @click="openProduct()" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">+ Add product</button>
        </div>
      </div>

      <nav class="flex gap-1 overflow-x-auto rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700" aria-label="Shop sections">
        <button v-for="t in tabs" :key="t[0]" type="button" @click="openTab(t[0])" :aria-current="tab === t[0] ? 'page' : undefined"
          class="flex-1 whitespace-nowrap rounded-lg px-3 py-2.5 text-xs font-bold sm:text-sm"
          :class="tab === t[0] ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'">
          {{ t[1] }}
        </button>
      </nav>

      <!-- period filter -->
      <div v-if="tab !== 'products'" class="flex flex-wrap items-end gap-2">
        <div class="flex max-w-full gap-1 overflow-x-auto rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700" role="group" aria-label="Period">
          <button v-for="r in ranges" :key="r[0]" type="button" @click="setRange(r[0])" :aria-pressed="f.range === r[0]"
            class="whitespace-nowrap rounded-lg px-3 py-2 text-xs font-bold sm:text-sm"
            :class="f.range === r[0] ? 'bg-emerald-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'">{{ r[1] }}</button>
        </div>
        <div v-if="f.range === 'custom'" class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
          <label class="min-w-0">
            <span :class="label">From</span>
            <input v-model="f.from" @change="apply" type="date" :max="f.to || undefined" :class="[field, 'appearance-none']" />
          </label>
          <label class="min-w-0">
            <span :class="label">To</span>
            <input v-model="f.to" @change="apply" type="date" :min="f.from || undefined" :class="[field, 'appearance-none']" />
          </label>
        </div>
      </div>

      <div v-if="tab === 'sell' || tab === 'sales'" class="grid grid-cols-2 gap-2 sm:gap-3" :class="stats.profit === null ? 'lg:grid-cols-3' : 'lg:grid-cols-4'">
        <div :class="card">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300">Sales · {{ periodName }}</p>
          <p class="break-words text-lg font-extrabold text-slate-800 sm:text-2xl dark:text-white">{{ money(stats.sold) }}</p>
          <p class="text-xs text-slate-500 dark:text-slate-400">{{ stats.count }} sale(s)<template v-if="stats.discount > 0"> · discount {{ money(stats.discount) }}</template></p>
        </div>
        <div :class="card">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300">Money received</p>
          <p class="break-words text-lg font-extrabold text-emerald-600 dark:text-emerald-400 sm:text-2xl">{{ money(stats.received) }}</p>
          <p class="text-xs text-slate-500 dark:text-slate-400">includes due collected</p>
        </div>
        <Link :href="route('admin.dues.index')" :class="card">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300">Due</p>
          <p class="break-words text-lg font-extrabold text-rose-600 dark:text-rose-400 sm:text-2xl">{{ money(stats.due) }}</p>
          <p class="text-xs text-slate-500 dark:text-slate-400">all time {{ money(due) }}</p>
        </Link>
        <div v-if="stats.profit !== null" :class="card">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-300">Profit</p>
          <p class="break-words text-lg font-extrabold sm:text-2xl" :class="stats.profit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">{{ money(stats.profit) }}</p>
          <p class="text-xs text-slate-500 dark:text-slate-400">sale price − purchase price</p>
        </div>
      </div>

      <section :class="card">
        <!-- filters: phone e 2 column, tablet / desktop e ek shari -->
        <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-900/40">
          <div class="grid grid-cols-2 gap-2.5 md:grid-cols-12">
            <div class="col-span-2 min-w-0" :class="{ sell: 'md:col-span-12 lg:col-span-6', products: 'md:col-span-8 lg:col-span-9', purchases: 'md:col-span-12', sales: 'md:col-span-8 lg:col-span-9' }[tab]">
              <label for="shop-search" :class="label">Search</label>
              <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400 dark:text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                <input id="shop-search" v-model="f.search" @input="typed" type="search" enterkeyhint="search"
                  :placeholder="tab === 'sales' ? 'Item, name or mobile' : 'Product name'" :class="[field, 'pl-9']" />
              </div>
            </div>
            <label v-if="tab === 'products'" class="col-span-2 min-w-0 md:col-span-4 lg:col-span-3">
              <span :class="label">Status</span>
              <select v-model="f.status" @change="apply" :class="field">
                <option value="">All products</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="low">Low stock (5 or less)</option>
              </select>
            </label>
            <label v-if="tab === 'sales'" class="col-span-2 min-w-0 md:col-span-4 lg:col-span-3">
              <span :class="label">Payment</span>
              <select v-model="f.method" @change="apply" :class="field">
                <option value="">All payments</option>
                <option value="cash">Cash</option>
                <option value="bkash">bKash</option>
                <option value="nagad">Nagad</option>
                <option value="due">Due</option>
              </select>
            </label>
          </div>
          <div v-if="filtered" class="mt-2 flex justify-end">
            <button type="button" @click="reset" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">✕ Clear filter</button>
          </div>
        </div>

        <p v-if="listTotal !== null" class="mb-2 text-sm font-bold text-slate-700 dark:text-slate-200">
          {{ list.total }} record(s) · Total {{ money(listTotal) }}
        </p>

        <p v-if="!list.data.length" class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:text-slate-300 dark:border-slate-600">
          {{ filtered ? 'Nothing found.' : tab === 'sell' || tab === 'products' ? 'No products yet. Add water, cold drinks and so on.' : filters.range === 'all' ? 'Nothing here yet.' : 'Nothing in this period. Try “All Time”.' }}
        </p>

        <!-- sell -->
        <div v-if="tab === 'sell'" class="grid grid-cols-2 gap-2.5 sm:[grid-template-columns:repeat(auto-fill,minmax(170px,1fr))]">
          <div v-for="p in list.data" :key="p.id" class="overflow-hidden rounded-xl border" :class="cart[p.id] ? 'border-blue-600 ring-2 ring-blue-600' : 'border-slate-200 dark:border-slate-600'">
            <button type="button" @click="change(p, 1)" :disabled="p.stock === 0" class="block w-full p-3 text-left active:bg-blue-50 disabled:opacity-50 dark:active:bg-slate-700">
              <span class="block truncate text-sm font-bold text-slate-800 dark:text-white">{{ p.name }}</span>
              <span class="block text-lg font-extrabold text-blue-600 dark:text-blue-400">{{ money(p.price) }}</span>
              <span class="block text-xs font-semibold" :class="p.stock !== null && p.stock <= 5 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-300'">
                {{ p.stock === null ? 'No stock count' : p.stock === 0 ? 'Out of stock' : p.stock + ' in stock' }}
              </span>
            </button>
            <button type="button" @click="openPurchase(p)" class="w-full border-t border-slate-200 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">+ Purchase</button>
          </div>
        </div>

        <!-- products -->
        <ul v-else-if="tab === 'products'" class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="p in list.data" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <div class="min-w-0">
              <p class="break-words text-sm font-bold text-slate-800 dark:text-white">{{ p.name }}
                <span v-if="!p.is_active" class="ml-1 text-xs text-slate-400 dark:text-slate-300">(inactive)</span>
              </p>
              <p class="text-xs text-slate-500 dark:text-slate-300">
                Sale {{ money(p.price) }}<span v-if="p.cost_price != null"> · Buy {{ money(p.cost_price) }}</span>
                · <span :class="p.stock !== null && p.stock <= 5 ? 'font-bold text-rose-600 dark:text-rose-400' : ''">{{ p.stock === null ? 'No stock count' : p.stock + ' in stock' }}</span>
              </p>
            </div>
            <span class="flex shrink-0 gap-4 text-xs font-bold">
              <button type="button" @click="openPurchase(p)" class="text-emerald-600 dark:text-emerald-400">Purchase</button>
              <button v-if="isAdmin" type="button" @click="openProduct(p)" class="text-blue-600 dark:text-blue-400">Edit</button>
              <button v-if="isAdmin" type="button" @click="removeProduct(p)" class="text-rose-600 dark:text-rose-400">Delete</button>
            </span>
          </li>
        </ul>

        <!-- purchases -->
        <ul v-else-if="tab === 'purchases'" class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="b in list.data" :key="b.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
            <span class="min-w-0 break-words text-slate-700 dark:text-slate-200">{{ b.title }}<span class="block text-xs text-slate-500 dark:text-slate-300">{{ b.date }}</span></span>
            <span class="shrink-0 font-bold text-rose-600 dark:text-rose-400">{{ money(b.amount) }}</span>
          </li>
        </ul>

        <!-- sales -->
        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="s in list.data" :key="s.id" class="flex items-start justify-between gap-3 py-2.5">
            <div class="min-w-0">
              <p class="break-words text-sm font-semibold text-slate-700 dark:text-slate-200">{{ s.items }}</p>
              <p class="break-words text-xs text-slate-500 dark:text-slate-300">{{ s.time }} · {{ s.method }}<span v-if="s.customer"> · {{ s.customer }} ({{ s.phone }})</span><span v-if="s.by"> · {{ s.by }}</span></p>
              <p v-if="s.edited" class="mt-0.5 break-words text-xs text-amber-700 dark:text-amber-400">
                Edited by {{ s.edited.by }}, {{ s.edited.at }} · was {{ s.edited.before.items }}, total {{ money(s.edited.before.total) }}, paid {{ money(s.edited.before.paid) }}<template v-if="s.edited.note"> · {{ s.edited.note }}</template>
              </p>
            </div>
            <div class="shrink-0 text-right">
              <p class="text-sm font-extrabold text-slate-800 dark:text-white">{{ money(s.total) }}</p>
              <p v-if="s.discount > 0" class="text-xs font-semibold text-amber-600 dark:text-amber-400">Discount {{ money(s.discount) }}</p>
              <p v-if="s.due > 0" class="text-xs font-bold text-rose-600 dark:text-rose-400">Due {{ money(s.due) }}</p>
              <span v-if="isAdmin" class="mt-1 flex justify-end gap-3 text-xs font-bold">
                <button type="button" @click="editing = s" class="text-blue-600 dark:text-blue-400">Edit</button>
                <button type="button" @click="removeSale(s)" class="text-rose-600 dark:text-rose-400">Delete</button>
              </span>
            </div>
          </li>
        </ul>

        <div v-if="list.last_page > 1" class="mt-4 flex items-center justify-between gap-2 text-xs font-bold">
          <Link v-if="list.prev_page_url" :href="list.prev_page_url" preserve-state class="rounded-lg border border-slate-200 px-3 py-2 text-blue-600 dark:text-blue-400 dark:border-slate-600">← Previous</Link>
          <span v-else></span>
          <span class="text-slate-500 dark:text-slate-300">Page {{ list.current_page }} / {{ list.last_page }}</span>
          <Link v-if="list.next_page_url" :href="list.next_page_url" preserve-state class="rounded-lg border border-slate-200 px-3 py-2 text-blue-600 dark:text-blue-400 dark:border-slate-600">Next →</Link>
          <span v-else></span>
        </div>
      </section>
    </div>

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
            </span>
          </div>
        </div>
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
            <button v-for="m in methods" :key="m" type="button" @click="method = m" class="rounded-lg border px-3 py-2 text-xs font-bold capitalize" :class="method === m ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 text-slate-600 dark:border-slate-600 dark:text-slate-300'">{{ m }}</button>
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
      <form class="max-h-[92dvh] w-full space-y-3 overflow-y-auto rounded-t-3xl bg-white p-5 sm:max-w-md sm:rounded-2xl dark:bg-slate-800" @submit.prevent="modal === 'product' ? saveProduct() : savePurchase()">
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
            <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600 dark:text-blue-400" /> Active (show for sale)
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
          <button type="button" @click="buy.items.push(newRow())" class="text-sm font-bold text-blue-600 dark:text-blue-400">+ Another product</button>
          <p class="text-sm font-extrabold text-slate-800 dark:text-white">Total {{ money(buyTotal) }}</p>
          <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">
            <input v-model="buy.add_expense" type="checkbox" class="mt-0.5 rounded border-slate-300 text-blue-600 dark:text-blue-400" />
            <span>
              Save to Expenses
              <span class="block text-xs font-medium text-slate-500 dark:text-slate-300">Untick if you add this cost from the Expenses page yourself.</span>
            </span>
          </label>
          <p v-if="Object.keys(buy.errors).length" class="text-xs text-red-500">{{ Object.values(buy.errors)[0] }}</p>
        </template>

        <div class="flex gap-2 pt-1">
          <button type="button" @click="close" class="flex-1 rounded-xl border border-slate-200 py-2.5 text-sm font-bold text-slate-600 dark:border-slate-600 dark:text-slate-300">Cancel</button>
          <button type="submit" :disabled="form.processing || buy.processing" class="flex-1 rounded-xl bg-blue-600 py-2.5 text-sm font-bold text-white disabled:opacity-50">Save</button>
        </div>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
