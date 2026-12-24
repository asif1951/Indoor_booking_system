<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SearchSelect from '@/Components/SearchSelect.vue'
import { notify } from '@/toast'

const props = defineProps({
  products: { type: Array, default: () => [] },
  sales: { type: Object, required: true },
  purchases: { type: Array, default: () => [] },
  today: { type: Number, default: 0 },
  month: { type: Number, default: 0 },
  due: { type: Number, default: 0 },
  profit: { type: Object, default: null },
})

const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin')
const money = (v) => '৳' + Number(v || 0).toLocaleString('en-IN')
const onError = (errors) => notify.error(Object.values(errors)[0])

// ---------- sell ----------
const search = ref('')
const cart = ref({}) // id => qty
const method = ref('cash')
const selling = ref(false)
const customer = ref({ name: '', phone: '', paid: '' })
const methods = ['cash', 'bkash', 'nagad', 'due']
const clearCart = () => {
  cart.value = {}
  method.value = 'cash'
  customer.value = { name: '', phone: '', paid: '' }
}

const forSale = computed(() => {
  const q = search.value.trim().toLowerCase()
  return props.products.filter((p) => p.is_active && (!q || p.name.toLowerCase().includes(q)))
})
const lines = computed(() =>
  props.products.filter((p) => cart.value[p.id]).map((p) => ({ ...p, qty: cart.value[p.id] }))
)
const total = computed(() => lines.value.reduce((s, l) => s + l.price * l.qty, 0))

const change = (p, step) => {
  let qty = (cart.value[p.id] || 0) + step
  if (p.stock !== null && qty > p.stock) {
    notify.error(`Only ${p.stock} ${p.name} left.`)
    qty = p.stock
  }
  if (qty > 0) cart.value = { ...cart.value, [p.id]: qty }
  else {
    const { [p.id]: _, ...rest } = cart.value
    cart.value = rest
  }
}

const sell = () => {
  if (!lines.value.length || selling.value) return
  const isDue = method.value === 'due'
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
  props.products.map((p) => ({ value: p.id, label: p.name + (p.stock === null ? '' : ` (${p.stock} in stock)`) }))
)
// kena dam jana thakle mot dam nije boshe (hate likhle ar bodlay na)
const fillCost = (row) => {
  const unit = Number(props.products.find((p) => p.id === row.id)?.cost_price || 0)
  if (!row.typed) row.cost = unit && row.qty ? Math.round(row.qty * unit * 100) / 100 : ''
}
const buyTotal = computed(() => buy.items.reduce((s, r) => s + Number(r.cost || 0), 0))
const close = () => { modal.value = null }

const profit = computed(() =>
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
const removeSale = (s) => {
  if (confirm(`Delete this sale (${money(s.total)})? Stock will be restored.`)) {
    router.delete(route('admin.shop.sales.destroy', s.id), { preserveScroll: true, onError })
  }
}

const card = 'rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800'
const input = 'w-full rounded-xl border-slate-200 bg-slate-50 px-3 py-2.5 text-base text-slate-800 focus:border-blue-500 focus:ring-blue-500 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white'
const label = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400'
</script>

<template>
  <Head title="Shop" />

  <AuthenticatedLayout>
    <div class="w-full space-y-5" :class="lines.length ? (method === 'due' ? 'pb-96 sm:pb-64' : 'pb-56 sm:pb-40') : ''">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-xl font-bold text-slate-800 sm:text-2xl dark:text-white">Shop</h1>
          <p class="mt-1 text-xs text-slate-500 sm:text-sm dark:text-slate-400">Water, cold drinks and other items. Tap a product to sell it.</p>
        </div>
        <div class="flex gap-2">
          <button v-if="products.length" type="button" @click="openPurchase()" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">+ Purchase</button>
          <button v-if="isAdmin" type="button" @click="openProduct()" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">+ Add product</button>
        </div>
      </div>

      <div class="grid grid-cols-3 gap-2 sm:gap-3">
        <div :class="card">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Today</p>
          <p class="break-words text-lg font-extrabold text-emerald-600 sm:text-2xl">{{ money(today) }}</p>
        </div>
        <div :class="card">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">This month</p>
          <p class="break-words text-lg font-extrabold text-slate-800 sm:text-2xl dark:text-white">{{ money(month) }}</p>
        </div>
        <Link :href="route('admin.dues.index')" :class="card">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Due</p>
          <p class="break-words text-lg font-extrabold text-rose-600 sm:text-2xl">{{ money(due) }}</p>
        </Link>
      </div>

      <div v-if="profit" :class="card">
        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Profit (sale price − purchase price)</p>
        <div class="mt-2 grid grid-cols-3 gap-2">
          <div v-for="x in [['Today', profit.today], ['This month', profit.month], ['Total', profit.total]]" :key="x[0]">
            <p class="text-[11px] font-semibold text-slate-500">{{ x[0] }}</p>
            <p class="break-words text-lg font-extrabold sm:text-2xl" :class="x[1] < 0 ? 'text-rose-600' : 'text-emerald-600'">{{ money(x[1]) }}</p>
          </div>
        </div>
      </div>

      <section :class="card">
        <input v-model="search" type="search" placeholder="Search product…" aria-label="Search product" :class="[input, 'mb-3 sm:max-w-xs']" />

        <p v-if="!forSale.length" class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-600">
          {{ products.length ? 'No product found.' : 'No products yet. Add water, cold drinks and so on.' }}
        </p>

        <div class="grid grid-cols-2 gap-2.5 sm:[grid-template-columns:repeat(auto-fill,minmax(170px,1fr))]">
          <div v-for="p in forSale" :key="p.id" class="overflow-hidden rounded-xl border" :class="cart[p.id] ? 'border-blue-600 ring-2 ring-blue-600' : 'border-slate-200 dark:border-slate-600'">
            <button type="button" @click="change(p, 1)" :disabled="p.stock === 0" class="block w-full p-3 text-left active:bg-blue-50 disabled:opacity-50 dark:active:bg-slate-700">
              <span class="block truncate text-sm font-bold text-slate-800 dark:text-white">{{ p.name }}</span>
              <span class="block text-lg font-extrabold text-blue-600 dark:text-blue-400">{{ money(p.price) }}</span>
              <span class="block text-[11px] font-semibold" :class="p.stock !== null && p.stock <= 5 ? 'text-rose-600' : 'text-slate-500'">
                {{ p.stock === null ? 'No stock count' : p.stock === 0 ? 'Out of stock' : p.stock + ' in stock' }}
              </span>
            </button>
            <button type="button" @click="openPurchase(p)" class="w-full border-t border-slate-200 py-1.5 text-[11px] font-bold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700">+ Purchase</button>
          </div>
        </div>
      </section>

      <section v-if="isAdmin && products.length" :class="card">
        <h2 class="mb-2 text-sm font-bold text-slate-800 dark:text-white">Products</h2>
        <ul class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="p in products" :key="p.id" class="flex items-center justify-between gap-3 py-2 text-sm">
            <span class="min-w-0 break-words text-slate-700 dark:text-slate-200">
              {{ p.name }} · {{ money(p.price) }}
              <span v-if="p.cost_price != null" class="text-[11px] text-slate-500">· buy {{ money(p.cost_price) }}</span>
              <span v-if="!p.is_active" class="ml-1 text-[11px] font-bold text-slate-400">(inactive)</span>
            </span>
            <span class="flex shrink-0 gap-3 text-xs font-bold">
              <button type="button" @click="openProduct(p)" class="text-blue-600">Edit</button>
              <button type="button" @click="removeProduct(p)" class="text-rose-600">Delete</button>
            </span>
          </li>
        </ul>
      </section>

      <section v-if="purchases.length" :class="card">
        <h2 class="mb-2 text-sm font-bold text-slate-800 dark:text-white">Recent purchases (saved to Expenses)</h2>
        <ul class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="b in purchases" :key="b.id" class="flex items-center justify-between gap-3 py-2 text-sm">
            <span class="min-w-0 truncate text-slate-700 dark:text-slate-200">{{ b.title }} <span class="text-[11px] text-slate-500">· {{ b.date }}</span></span>
            <span class="shrink-0 font-bold text-rose-600">{{ money(b.amount) }}</span>
          </li>
        </ul>
      </section>

      <section :class="card">
        <h2 class="mb-2 text-sm font-bold text-slate-800 dark:text-white">Recent sales</h2>
        <p v-if="!sales.data.length" class="py-4 text-center text-sm text-slate-500">No sales yet.</p>
        <ul class="divide-y divide-slate-100 dark:divide-slate-700">
          <li v-for="s in sales.data" :key="s.id" class="flex items-start justify-between gap-3 py-2.5">
            <div class="min-w-0">
              <p class="truncate text-sm font-semibold text-slate-700 dark:text-slate-200">{{ s.items }}</p>
              <p class="text-[11px] text-slate-500">{{ s.time }} · {{ s.method }}<span v-if="s.customer"> · {{ s.customer }}</span><span v-if="s.by"> · {{ s.by }}</span></p>
            </div>
            <div class="shrink-0 text-right">
              <p class="text-sm font-extrabold text-slate-800 dark:text-white">{{ money(s.total) }}</p>
              <p v-if="s.due > 0" class="text-[11px] font-bold text-rose-600">Due {{ money(s.due) }}</p>
              <button v-if="isAdmin" type="button" @click="removeSale(s)" class="text-[11px] font-bold text-rose-600">Delete</button>
            </div>
          </li>
        </ul>
        <div v-if="sales.last_page > 1" class="mt-3 flex items-center justify-between text-xs font-bold">
          <Link v-if="sales.prev_page_url" :href="sales.prev_page_url" preserve-scroll preserve-state class="text-blue-600">← Newer</Link>
          <span v-else></span>
          <span class="text-slate-500">{{ sales.current_page }} / {{ sales.last_page }}</span>
          <Link v-if="sales.next_page_url" :href="sales.next_page_url" preserve-scroll preserve-state class="text-blue-600">Older →</Link>
          <span v-else></span>
        </div>
      </section>
    </div>

    <!-- cart bar -->
    <div v-if="lines.length" class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white px-4 py-3 shadow-[0_-8px_24px_rgba(15,23,42,0.12)] lg:left-64 dark:border-slate-700 dark:bg-slate-900" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))">
      <div class="mx-auto max-h-[70dvh] max-w-4xl overflow-y-auto">
        <div class="mb-1 flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Cart</span>
          <button type="button" @click="clearCart" class="rounded-lg px-2 py-1 text-xs font-bold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/10">✕ Cancel</button>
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
            <p v-if="profit !== null" class="mt-1 text-xs font-semibold" :class="profit < 0 ? 'text-rose-600' : 'text-emerald-600'">
              {{ profit < 0 ? 'Loss' : 'Profit' }} {{ money(Math.abs(profit)) }} per piece
            </p>
          </div>
          <div v-if="current">
            <label :class="label">Stock (only to correct a mistake; empty = no stock count)</label>
            <input v-model="form.stock" type="number" min="0" step="1" :class="input" />
            <p v-if="form.errors.stock" class="mt-1 text-xs text-red-500">{{ form.errors.stock }}</p>
          </div>
          <p v-else class="text-xs text-slate-500 dark:text-slate-400">Stock starts at 0. Use “+ Purchase” when goods arrive.</p>
          <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
            <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600" /> Active (show for sale)
          </label>
        </template>

        <template v-else>
          <h2 class="font-bold text-slate-800 dark:text-white">Purchase stock</h2>
          <div v-for="(row, i) in buy.items" :key="row.key" class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-600">
            <div class="flex items-center justify-between">
              <label :class="label">Product</label>
              <button v-if="buy.items.length > 1" type="button" @click="buy.items.splice(i, 1)" class="text-xs font-bold text-rose-600">Remove</button>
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
          <button type="button" @click="buy.items.push(newRow())" class="text-sm font-bold text-blue-600">+ Another product</button>
          <p class="text-sm font-extrabold text-slate-800 dark:text-white">Total {{ money(buyTotal) }}</p>
          <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">
            <input v-model="buy.add_expense" type="checkbox" class="mt-0.5 rounded border-slate-300 text-blue-600" />
            <span>
              Save to Expenses
              <span class="block text-xs font-medium text-slate-500">Untick if you add this cost from the Expenses page yourself.</span>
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
