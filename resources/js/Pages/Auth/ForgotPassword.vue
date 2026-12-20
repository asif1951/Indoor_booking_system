<script setup>
import { computed, ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

const props = defineProps({
  status: { type: String, default: '' },
  sentEmail: { type: String, default: '' },
})

// step 1 = email dao, step 2 = code + notun password
const haveCode = ref(false)
const step = computed(() => (props.sentEmail || haveCode.value ? 2 : 1))

const sendForm = useForm({ email: '' })
const resetForm = useForm({ email: '', code: '', password: '', password_confirmation: '' })
const showPassword = ref(false)

const sendCode = () => {
  sendForm.post(route('password.email'), {
    preserveScroll: true,
    onSuccess: () => { resetForm.email = sendForm.email },
  })
}

const resetPassword = () => {
  if (!resetForm.email && props.sentEmail) resetForm.email = props.sentEmail
  resetForm.post(route('password.store'), {
    onFinish: () => resetForm.reset('password', 'password_confirmation'),
  })
}

const field =
  'w-full rounded-xl border border-white/15 bg-white/5 px-4 py-3 text-sm text-white placeholder-white/40 outline-none transition focus:border-[#FF6B1A] focus:ring-2 focus:ring-[#FF6B1A]/40'
</script>

<template>
  <Head title="Forgot password" />

  <div class="flex min-h-screen items-center justify-center bg-[#070E24] px-4 py-10">
    <div class="w-full max-w-md rounded-2xl border border-white/10 bg-[#0B1634] p-6 shadow-2xl shadow-black/40 sm:p-8">
      <h1 class="text-2xl font-extrabold text-white">Forgot password</h1>
      <p class="mt-1 text-sm text-white/60">
        {{ step === 1 ? 'Enter your account email. We will send a 6-digit code.' : 'Enter the 6-digit code from your email and choose a new password.' }}
      </p>

      <p
        v-if="status"
        class="mt-4 rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-300"
      >{{ status }}</p>

      <!-- Step 1 -->
      <form v-if="step === 1" class="mt-5 space-y-4" @submit.prevent="sendCode">
        <div>
          <input v-model="sendForm.email" type="email" required autofocus autocomplete="username" placeholder="Email address" :class="field" />
          <p v-if="sendForm.errors.email" class="mt-1.5 px-1 text-xs font-semibold text-red-400">{{ sendForm.errors.email }}</p>
        </div>
        <button
          type="submit"
          :disabled="sendForm.processing"
          class="w-full rounded-xl bg-gradient-to-r from-[#FF8A46] to-[#FF6B1A] px-5 py-3 text-sm font-extrabold text-[#0B1634] transition hover:brightness-110 disabled:opacity-60"
        >{{ sendForm.processing ? 'Sending…' : 'Send code' }}</button>
        <button type="button" class="block w-full text-center text-xs font-semibold text-white/60 hover:text-white" @click="haveCode = true">
          I already have a code
        </button>
      </form>

      <!-- Step 2 -->
      <form v-else class="mt-5 space-y-4" @submit.prevent="resetPassword">
        <div v-if="!sentEmail">
          <input v-model="resetForm.email" type="email" required autocomplete="username" placeholder="Email address" :class="field" />
          <p v-if="resetForm.errors.email" class="mt-1.5 px-1 text-xs font-semibold text-red-400">{{ resetForm.errors.email }}</p>
        </div>
        <p v-else class="text-sm text-white/70">Code sent to <b class="text-white">{{ sentEmail }}</b></p>

        <div>
          <input
            v-model="resetForm.code" type="text" inputmode="numeric" maxlength="6" required autocomplete="one-time-code"
            placeholder="6-digit code" :class="field + ' text-center text-lg font-bold tracking-[0.5em]'"
          />
          <p v-if="resetForm.errors.code" class="mt-1.5 px-1 text-xs font-semibold text-red-400">{{ resetForm.errors.code }}</p>
        </div>

        <div>
          <input
            v-model="resetForm.password" :type="showPassword ? 'text' : 'password'" required autocomplete="new-password"
            placeholder="New password (min 10, upper+lower+number)" :class="field"
          />
          <p v-if="resetForm.errors.password" class="mt-1.5 px-1 text-xs font-semibold text-red-400">{{ resetForm.errors.password }}</p>
        </div>
        <div>
          <input
            v-model="resetForm.password_confirmation" :type="showPassword ? 'text' : 'password'" required autocomplete="new-password"
            placeholder="Confirm new password" :class="field"
          />
        </div>
        <label class="flex cursor-pointer items-center gap-2 text-xs text-white/70">
          <input v-model="showPassword" type="checkbox" class="rounded border-white/30" /> Show password
        </label>

        <button
          type="submit"
          :disabled="resetForm.processing"
          class="w-full rounded-xl bg-gradient-to-r from-[#FF8A46] to-[#FF6B1A] px-5 py-3 text-sm font-extrabold text-[#0B1634] transition hover:brightness-110 disabled:opacity-60"
        >{{ resetForm.processing ? 'Saving…' : 'Change password' }}</button>
      </form>

      <Link :href="route('login')" class="mt-5 block text-center text-sm font-bold text-[#FF8A46] hover:underline">← Back to login</Link>
    </div>
  </div>
</template>
