<script setup>
import { computed } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { notify } from '@/toast'

const props = defineProps({
  gateway: { type: String, required: true },
  config: { type: Object, required: true },
  url: { type: String, default: '' }, // super admin er merchant hole alada URL
  hint: { type: String, default: '' },
})

const title = props.gateway === 'bkash' ? 'bKash' : 'Nagad'
const fields = props.gateway === 'bkash'
  ? [['app_key', 'App key'], ['app_secret', 'App secret'], ['username', 'Username'], ['password', 'Password'], ['base_url', 'API base URL (live)']]
  : [['merchant_id', 'Merchant ID'], ['merchant_number', 'Merchant number'], ['private_key', 'Merchant private key'], ['public_key', 'Nagad public key']]

const form = useForm({
  enabled: props.config.enabled,
  sandbox: props.config.sandbox,
  ...Object.fromEntries(fields.map(([k]) => [k, k === 'base_url' ? props.config.base_url : ''])),
})

const saved = computed(() => props.config.saved || [])
const isArea = (k) => k.endsWith('_key') && props.gateway === 'nagad'
const isSecret = (k) => ['app_secret', 'password'].includes(k)
const placeholder = (k) => (saved.value.includes(k) && k !== 'base_url' ? 'Saved. Leave blank to keep it.' : k === 'base_url' ? 'Leave blank for sandbox' : '')

// Enter chaple jeno boro settings form submit na hoy
function save() {
  form.put(props.url || route('admin.payment-gateways.update', props.gateway), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      fields.forEach(([k]) => { if (k !== 'base_url') form[k] = '' })
      notify(`${title} gateway saved.`, 'success')
    },
  })
}

const input = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-base text-slate-900 focus:border-brand-600 focus:ring-brand-600 sm:text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white'
</script>

<template>
  <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60" @keydown.enter.prevent>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="text-sm font-semibold text-slate-900 dark:text-white">Automatic payment ({{ title }} gateway)</p>
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ hint || `Needs a ${title} merchant account. Customers pay online and the booking confirms itself.` }}</p>
      </div>
      <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
        :class="config.enabled ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300' : 'bg-slate-200 text-slate-600 dark:bg-slate-700 dark:text-slate-300'">
        {{ config.enabled ? (config.sandbox ? 'On · test mode' : 'On · live') : 'Off' }}
      </span>
    </div>

    <details class="mt-3" :open="!!Object.keys(form.errors).length">
      <summary class="cursor-pointer text-sm font-semibold text-brand-700 dark:text-brand-400">Set up API keys</summary>

      <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <label v-for="[k, label] in fields" :key="k" class="min-w-0" :class="isArea(k) || k === 'base_url' ? 'sm:col-span-2' : ''">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">{{ label }}</span>
          <textarea v-if="isArea(k)" v-model="form[k]" rows="3" autocomplete="off" spellcheck="false" :placeholder="placeholder(k)" :class="[input, 'font-mono !text-xs']"></textarea>
          <input v-else v-model="form[k]" :type="isSecret(k) ? 'password' : 'text'" autocomplete="new-password" spellcheck="false" :placeholder="placeholder(k)" :class="input" />
          <span v-if="form.errors[k]" class="mt-1 block text-xs text-red-600 dark:text-red-400">{{ form.errors[k] }}</span>
        </label>
      </div>

      <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-4 text-sm text-slate-700 dark:text-slate-200">
          <label class="flex items-center gap-2"><input v-model="form.enabled" type="checkbox" class="rounded border-slate-300 text-emerald-600 dark:border-slate-600 dark:bg-slate-900" /> Turn on</label>
          <label class="flex items-center gap-2"><input v-model="form.sandbox" type="checkbox" class="rounded border-slate-300 text-emerald-600 dark:border-slate-600 dark:bg-slate-900" /> Test (sandbox) mode</label>
        </div>
        <button type="button" @click="save" :disabled="form.processing" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60">
          {{ form.processing ? 'Saving…' : 'Save gateway' }}
        </button>
      </div>
      <p v-if="form.errors.enabled" class="mt-2 text-xs text-red-600 dark:text-red-400">{{ form.errors.enabled }}</p>
    </details>
  </div>
</template>
