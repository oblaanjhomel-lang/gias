<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import AssistantWidget from '@/components/assistant/AssistantWidget.vue'
import GiasBadge from '@/components/GiasBadge.vue'
import SchoolYearSelect from '@/components/SchoolYearSelect.vue'
import NotificationBell from '@/components/notifications/NotificationBell.vue'
import { navByRole } from '@/config/nav'
import { roleLabels } from '@/config/roles'
import { useAnalyticsStore } from '@/stores/analytics'
import { useApprovalsStore } from '@/stores/approvals'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsStore } from '@/stores/notifications'
import { useViewedYearStore } from '@/stores/viewedYear'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const navItems = computed(() =>
  (auth.role ? navByRole[auth.role] : []).filter(
    (item) =>
      !item.placementMethod || item.placementMethod === auth.user?.program?.placement_method,
  ),
)

// The school year being viewed (admin, dean, coordinator). Restored before the page loads its data.
const years = useViewedYearStore()
if (auth.isAdminLevel || auth.role === 'coordinator') {
  years.restore()
  void years.load()
}
onBeforeUnmount(() => years.clear())

// Pending-approval badge (admin and dean: partners + students; coordinator: their program's students).
const approvals = useApprovalsStore()
/** What needs action now: not shown while viewing a past school year. */
const badgeCount = computed(() => (years.isPast ? 0 : approvals.totalPending))

onMounted(() => {
  if (auth.isAdminLevel || auth.role === 'coordinator') void approvals.refreshCounts()
})

// Unread notifications: polled while the signed-in shell is mounted (stops on sign-out / 401).
const notifications = useNotificationsStore()
onMounted(() => notifications.startPolling())
onBeforeUnmount(() => notifications.stopPolling())

// Current academic term for the breadcrumb ("AY 2026–2027 · 1st Semester · Dashboard").
const analytics = useAnalyticsStore()
onMounted(() => void analytics.loadTerms())
onBeforeUnmount(() => analytics.clear())
const roleLabel = computed(() => (auth.role ? roleLabels[auth.role] : ''))

/** "Dean · IC" */
const roleText = computed(() =>
  [roleLabel.value, auth.user?.institute?.code].filter(Boolean).join(' · '),
)

const initials = computed(() => {
  const parts = (auth.user?.name ?? '').trim().split(/\s+/).filter(Boolean)
  const first = parts[0]?.[0] ?? ''
  const last = parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? '') : ''
  return (first + last).toUpperCase()
})

// Phones and tablets: the menu is a drawer over the page. From `lg` up it is always shown.
const menuOpen = ref(false)
const menuButton = useTemplateRef('menuButton')
const closeButton = useTemplateRef('closeButton')

async function openMenu(): Promise<void> {
  menuOpen.value = true
  await nextTick()
  closeButton.value?.focus()
}
async function closeMenu(): Promise<void> {
  if (!menuOpen.value) return
  menuOpen.value = false
  await nextTick()
  menuButton.value?.focus()
}
watch(
  () => route.fullPath,
  () => (menuOpen.value = false),
)

const desktop = window.matchMedia('(min-width: 64rem)')
const onDesktop = () => {
  if (desktop.matches) menuOpen.value = false
}
const onEscape = (event: KeyboardEvent) => {
  if (event.key === 'Escape') void closeMenu()
}
onMounted(() => {
  desktop.addEventListener('change', onDesktop)
  document.addEventListener('keydown', onEscape)
})
onBeforeUnmount(() => {
  desktop.removeEventListener('change', onDesktop)
  document.removeEventListener('keydown', onEscape)
})

const signingOut = ref(false)

async function signOut(): Promise<void> {
  signingOut.value = true
  notifications.stopPolling()
  try {
    await auth.logout()
  } finally {
    signingOut.value = false
    await router.replace({ name: 'login' })
  }
}
</script>

<template>
  <!-- Full-bleed pages (the map) get a fixed-height viewport; others scroll normally. -->
  <div class="flex" :class="route.meta.fullBleed ? 'h-dvh' : 'min-h-dvh'">
    <!-- Above Leaflet's controls and the notification panel -->
    <div
      v-if="menuOpen"
      data-testid="menu-backdrop"
      aria-hidden="true"
      class="fixed inset-0 z-[1290] bg-ink/50 lg:hidden"
      @click="closeMenu"
    />
    <aside
      id="main-menu"
      class="flex w-[232px] shrink-0 flex-col overflow-y-auto bg-brand text-white max-lg:fixed max-lg:inset-y-0 max-lg:left-0 max-lg:z-[1300] max-lg:w-[min(280px,85vw)] max-lg:duration-200 motion-reduce:transition-none"
      :class="
        // Visible at once when opening, so the close button can take focus.
        menuOpen
          ? 'max-lg:shadow-2xl max-lg:transition-[translate]'
          : 'max-lg:invisible max-lg:-translate-x-full max-lg:transition-[translate,visibility]'
      "
    >
      <div class="flex items-center gap-3 border-b border-white/15 px-5 py-5">
        <GiasBadge size="sm" />
        <div>
          <p class="font-serif text-lg leading-tight font-semibold">GIAS</p>
          <p class="font-mono text-[10.5px] tracking-wider text-white/80">
            DNSC · OJT &amp; LINKAGES
          </p>
        </div>
        <button
          ref="closeButton"
          type="button"
          aria-label="Close menu"
          class="-mr-2 ml-auto grid size-11 shrink-0 place-items-center rounded-md text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white lg:hidden"
          @click="closeMenu"
        >
          <svg
            viewBox="0 0 24 24"
            class="size-5"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            aria-hidden="true"
          >
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
      </div>

      <nav aria-label="Main" class="py-4">
        <ul>
          <li v-for="item in navItems" :key="item.to">
            <RouterLink
              :to="item.to"
              class="block border-l-[3px] border-transparent px-5 py-2.5 text-sm text-white/80 max-lg:py-3 transition-colors hover:bg-white/5 hover:text-white focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white aria-[current=page]:border-accent aria-[current=page]:bg-white/10 aria-[current=page]:font-medium aria-[current=page]:text-white"
            >
              <span class="flex items-center justify-between gap-2">
                {{ item.label }}
                <span
                  v-if="item.badge && badgeCount > 0"
                  class="min-w-6 rounded-full bg-accent px-1.5 py-px text-center font-mono text-[11px] font-medium text-ink"
                >
                  <span class="sr-only">(</span>{{ badgeCount
                  }}<span class="sr-only"> pending)</span>
                </span>
              </span>
            </RouterLink>
          </li>
        </ul>
      </nav>

      <div class="mt-auto border-t border-white/15 px-5 py-4 lg:hidden">
        <p class="text-sm font-medium">{{ auth.user?.name }}</p>
        <p class="font-mono text-[11px] text-white/80">{{ roleText }}</p>
        <button
          type="button"
          :disabled="signingOut"
          class="mt-3 h-11 w-full rounded-md border border-white/40 text-sm font-medium hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:opacity-70"
          @click="signOut"
        >
          {{ signingOut ? 'Signing out…' : 'Sign out' }}
        </button>
      </div>
    </aside>

    <div class="flex min-h-0 min-w-0 flex-1 flex-col" :inert="menuOpen">
      <header
        class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-ink/10 bg-white px-4 sm:gap-4 lg:px-[30px]"
      >
        <button
          ref="menuButton"
          type="button"
          aria-label="Open menu"
          aria-controls="main-menu"
          :aria-expanded="menuOpen"
          class="relative -ml-2 grid size-11 shrink-0 place-items-center rounded-md text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand lg:hidden"
          @click="openMenu"
        >
          <svg
            viewBox="0 0 24 24"
            class="size-6"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            aria-hidden="true"
          >
            <path d="M4 7h16M4 12h16M4 17h16" />
          </svg>
        </button>
        <nav aria-label="Breadcrumb" class="min-w-0 max-lg:mr-auto">
          <ol class="flex items-center gap-2 font-mono text-xs text-ink/70">
            <li v-if="years.isPast" class="max-md:hidden">{{ years.pastLabel }}</li>
            <li v-else-if="analytics.currentTerm" class="max-md:hidden">
              {{ analytics.currentTerm.label }}
            </li>
            <li v-else class="max-md:hidden">{{ roleLabel }}</li>
            <li aria-hidden="true" class="max-md:hidden">·</li>
            <li aria-current="page" class="truncate text-ink">{{ route.meta.title }}</li>
          </ol>
        </nav>

        <div class="flex min-w-0 items-center gap-3 sm:gap-4">
          <SchoolYearSelect class="min-w-0 max-sm:w-32" />
          <NotificationBell />

          <div class="flex items-center gap-3 max-sm:hidden">
            <span
              aria-hidden="true"
              class="grid size-9 place-items-center rounded-full bg-brand font-mono text-xs font-medium text-white"
            >
              {{ initials }}
            </span>
            <div class="leading-tight max-lg:hidden">
              <p class="text-sm font-medium text-ink">{{ auth.user?.name }}</p>
              <p class="font-mono text-[11px] text-ink/70">
                {{ roleText }}
              </p>
            </div>
          </div>

          <button
            type="button"
            :disabled="signingOut"
            class="rounded-md border border-ink/20 px-3 py-1.5 text-sm font-medium text-ink transition-colors max-lg:hidden hover:border-brand hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
            @click="signOut"
          >
            {{ signingOut ? 'Signing out…' : 'Sign out' }}
          </button>
        </div>
      </header>

      <div
        v-if="years.isPast"
        role="status"
        class="flex shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-accent/50 bg-accent/15 px-4 py-2.5 lg:px-[30px] text-sm text-ink"
      >
        <p v-if="route.meta.everyYear">
          This page is the same for every school year. The student and OJT pages show
          <strong>{{ years.pastLabel }}</strong
          >.
        </p>
        <p v-else>
          Viewing <strong>{{ years.pastLabel }}</strong
          >. Past school years are view only.
        </p>
        <button
          type="button"
          class="rounded-md border border-ink/25 bg-white px-3 py-1.5 text-sm font-medium text-ink hover:border-brand hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          @click="years.select(null)"
        >
          Back to {{ years.current?.label ?? 'the current school year' }}
        </button>
      </div>

      <main
        :class="
          route.meta.fullBleed
            ? 'min-h-0 flex-1 overflow-hidden'
            : 'flex-1 bg-canvas px-4 pt-5 pb-24 lg:px-[30px] lg:py-[28px]'
        "
      >
        <!-- Another school year: the page starts over with that year's data. -->
        <RouterView :key="years.past ?? 'current'" />
      </main>
    </div>
    <AssistantWidget v-if="auth.user" :inert="menuOpen" />
  </div>
</template>
