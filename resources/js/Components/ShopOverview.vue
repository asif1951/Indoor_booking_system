<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import ShopDonut from '@/Components/ShopDonut.vue';

const props = defineProps({
    shop: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const taka = (n) => '৳' + Number(n || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 });
const s = computed(() => props.shop.stats);

// Shop page e same period niye jay (This Year shop e nai, tai custom date)
const period = computed(() => (['today', 'week', 'month'].includes(props.filters.range)
    ? { range: props.filters.range }
    : { range: 'custom', from: props.filters.from, to: props.filters.to }));
const salesLink = (extra = {}) => route('admin.shop.index', { tab: 'sales', ...period.value, ...extra });

const cards = computed(() => [
    { label: 'Total sold', value: s.value.sold, hint: `${s.value.count} ${s.value.count === 1 ? 'sale' : 'sales'}, ${props.shop.products.qty} items` },
    { label: 'Money received', value: s.value.received, hint: 'Includes old dues collected' },
    { label: 'Due', value: s.value.due, hint: 'Not paid yet', tone: s.value.due > 0 ? 'text-rose-600 dark:text-rose-400' : '' },
    s.value.profit === null
        ? { label: 'Discount given', value: s.value.discount, hint: 'On these sales' }
        : {
            label: 'Profit', value: s.value.profit,
            hint: s.value.discount > 0 ? `After ${taka(s.value.discount)} discount` : 'Sold minus buying price',
            tone: s.value.profit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400',
        },
]);

const palette = [['#257de0', '#338ced'], ['#f47230', '#e76624'], ['#00b894', '#00a888'], ['#f2a600', '#d28e05'], ['#ee7fac', '#e24d8b']];
const grey = ['#78716c', '#94a3b8'];
const paint = (item, [light, dark]) => ({ ...item, light, dark });

const products = computed(() => props.shop.products.items.map((p, i) =>
    paint({ ...p, note: `${p.qty} sold` }, p.key === 'other' ? grey : palette[i])));

const payColors = { cash: palette[0], bkash: palette[4], nagad: palette[3], collected: palette[2], due: palette[1] };
const payments = computed(() => props.shop.payments.map((p) => paint(p, payColors[p.key])));
</script>

<template>
    <section class="rounded-3xl border border-stone-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700 dark:bg-slate-800" aria-labelledby="shop-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 id="shop-title" class="text-base font-bold text-stone-800 sm:text-lg dark:text-white">Shop</h3>
                <p class="text-xs text-stone-500 dark:text-slate-400">Sales in the selected period. Money received is already part of your total income.</p>
            </div>
            <Link
                :href="salesLink()"
                class="rounded-lg px-3 py-2 text-sm font-semibold text-emerald-700 ring-1 ring-stone-200 transition hover:bg-stone-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:text-emerald-300 dark:ring-slate-600 dark:hover:bg-slate-700"
            >View sales</Link>
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="c in cards" :key="c.label" class="min-w-0 rounded-2xl bg-stone-50 p-3 sm:p-4 dark:bg-slate-900/40">
                <dt class="text-xs font-medium text-stone-600 sm:text-sm dark:text-slate-300">{{ c.label }}</dt>
                <dd class="mt-1 break-words text-xl font-bold tracking-tight sm:text-2xl" :class="c.tone || 'text-stone-900 dark:text-white'">{{ taka(c.value) }}</dd>
                <dd class="mt-0.5 text-xs text-stone-500 dark:text-slate-400">{{ c.hint }}</dd>
            </div>
        </dl>

        <div v-if="s.sold > 0" class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <ShopDonut title="Sales by product" subtitle="What sold the most, after discount" center-label="Total sold" :items="products" />
            <ShopDonut title="How customers paid" subtitle="Where the sold amount stands now" center-label="Total sold" :items="payments" />
        </div>
        <p v-else class="mt-4 rounded-2xl border border-dashed border-stone-300 px-4 py-6 text-center text-sm text-stone-500 dark:border-slate-600 dark:text-slate-400">
            No shop sales in this period.
        </p>

        <div v-if="shop.lowCount" class="mt-4 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:p-4 dark:border-amber-500/25 dark:bg-amber-500/5">
            <p class="shrink-0 text-sm font-semibold text-amber-900 dark:text-amber-200">Low stock ({{ shop.lowCount }})</p>
            <ul class="flex min-w-0 flex-1 flex-wrap gap-1.5">
                <li v-for="p in shop.low" :key="p.id" class="flex max-w-full gap-1 rounded-full bg-white px-2.5 py-1 text-xs font-medium text-stone-700 ring-1 ring-amber-200 dark:bg-slate-800 dark:text-slate-200 dark:ring-amber-500/30">
                    <span class="truncate">{{ p.name }}</span><b class="shrink-0">{{ p.stock > 0 ? p.stock + ' left' : 'out of stock' }}</b>
                </li>
            </ul>
            <Link
                :href="route('admin.shop.index', { tab: 'products', status: 'low' })"
                class="shrink-0 rounded text-sm font-semibold text-amber-800 underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 dark:text-amber-300"
            >See all</Link>
        </div>
    </section>
</template>
