<script setup>
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'

defineProps({
  title: {
    type: String,
    default: 'Admin Dashboard',
  },
})

const page = usePage()
const user = computed(() => page.props.auth?.user)

const navItems = [
  { name: 'Manage Slots', route: 'admin.slots.index', icon: '📅' },
  { name: 'Manage Bookings', route: 'admin.bookings.index', icon: '📋' },
  { name: 'Closed Dates', route: 'admin.closed-dates.index', icon: '🚫' },
  { name: 'Settings', route: 'admin.settings.index', icon: '⚙️' },
]

function isActive(routeName) {
  try {
    return route().current(routeName)
  } catch (e) {
    return false
  }
}
</script>

<template>
  <Head :title="title" />

  <div class="flex min-h-screen bg-slate-100">
    <!-- Sidebar -->
    <aside class="w-64 bg-slate-900 text-white flex flex-col">
      <!-- Logo / Brand -->
      <div class="flex items-center justify-center h-16 border-b border-slate-800">
        <Link :href="route('admin.dashboard')" class="text-lg font-bold">
          🏢 Indoor Admin
        </Link>
      </div>

      <!-- Nav -->
      <nav class="flex-1 p-3 space-y-1">
        <Link
          v-for="item in navItems"
          :key="item.route"
          :href="route(item.route)"
          class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
          :class="
            isActive(item.route)
              ? 'bg-brand-600 text-white'
              : 'text-slate-300 hover:bg-slate-800 hover:text-white'
          "
        >
          <span>{{ item.icon }}</span>
          <span>{{ item.name }}</span>
        </Link>
      </nav>

      <!-- Footer in sidebar -->
      <div class="p-3 border-t border-slate-800">
        <Link
          :href="route('home')"
          class="block rounded-lg px-3 py-2 text-sm text-slate-300 hover:bg-slate-800 hover:text-white"
        >
          ← Back to Website
        </Link>
      </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">
      <!-- Top Bar -->
      <header class="h-16 bg-white border-b flex items-center justify-between px-6">
        <h1 class="text-lg font-semibold text-slate-800">{{ title }}</h1>

        <div class="flex items-center gap-4">
          <span class="text-sm text-slate-600">
            {{ user?.name || 'Admin' }}
          </span>
          <Link
            :href="route('logout')"
            method="post"
            as="button"
            class="rounded bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-700"
          >
            Logout
          </Link>
        </div>
      </header>

      <!-- Page Content -->
      <main class="flex-1 p-6 overflow-auto">
        <slot />
      </main>
    </div>
  </div>
</template>