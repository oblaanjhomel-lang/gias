<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { formatDate, plural } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useSchoolYearsStore } from '@/stores/schoolYears'

/**
 * /admin/school-year (and /dean/school-year, view only): the current school year, past years, and starting a new one. Starting a
 * new year archives the earlier year's students (except those still on an active placement,
 * who stay until it ends) and moves pending registrations into it.
 */
const store = useSchoolYearsStore()
const canStart = computed(() => useAuthStore().role === 'admin')
const ayStart = ref<number | null>(null)
const confirming = ref(false)
const confirmError = ref<string | null>(null)

onMounted(() => store.load())

const overview = computed(() => store.overview)
const choices = computed(() => {
  const next = overview.value?.next_ay_start
  return next ? [next, next + 1, next + 2] : []
})
watch(
  () => overview.value?.next_ay_start,
  (next) => {
    if (next) ayStart.value = next
  },
  { immediate: true },
)

const label = (start: number) => `AY ${start}–${start + 1}`

const confirmMessage = computed(() => {
  const r = overview.value?.rollover
  if (!r || ayStart.value === null) return ''
  return `${label(ayStart.value)} becomes the current school year. ${plural(r.archive, 'student')} from earlier years will be archived (they can’t sign in, and their records are kept). ${plural(r.carry, 'student')} on an active placement stay until it ends. This can’t be undone.`
})

async function confirmStart(): Promise<void> {
  if (ayStart.value === null) return
  confirmError.value = await store.start(ayStart.value)
  if (confirmError.value === null) confirming.value = false
}

const th = 'px-4 py-2.5 font-medium'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">School year</h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        {{ canStart ? 'You decide' : 'The Admin decides' }} when a new school year starts. Students
        register into the current school year, and starting a new one archives the previous year’s
        students so they don’t carry over. The semester inside the year follows the calendar (1st
        Semester Aug–Dec, 2nd Semester Jan–May, Midyear Jun–Jul).
      </p>
    </div>

    <div role="alert">
      <p
        v-if="store.error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ store.error }}
      </p>
    </div>
    <p
      v-if="store.notice"
      role="status"
      class="rounded-md border border-brand/30 bg-brand/5 px-4 py-3 text-sm text-ink"
      data-testid="school-year-notice"
    >
      {{ store.notice }}
    </p>

    <p v-if="store.loading && !overview" class="text-sm text-ink/70">Loading…</p>

    <template v-else-if="overview">
      <div class="grid gap-5 lg:grid-cols-2">
        <!-- Current -->
        <section
          class="rounded-[9px] border border-ink/10 bg-white p-5"
          aria-labelledby="current-title"
        >
          <h2 id="current-title" class="font-serif text-lg font-semibold text-ink">
            Current school year
          </h2>
          <template v-if="overview.current">
            <p
              class="mt-2 font-serif text-[28px] leading-tight font-semibold text-brand"
              data-testid="current-school-year"
            >
              {{ overview.current.label }}
            </p>
            <p class="mt-1 text-sm text-ink/75">Now: {{ overview.current.term.label }}</p>
            <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
              <div class="rounded-md bg-canvas/60 px-3 py-2">
                <dt class="text-xs text-ink/70">Active students</dt>
                <dd class="font-mono text-lg font-medium text-ink">
                  {{ overview.current.students.active }}
                </dd>
              </div>
              <div class="rounded-md bg-canvas/60 px-3 py-2">
                <dt class="text-xs text-ink/70">Pending</dt>
                <dd class="font-mono text-lg font-medium text-ink">
                  {{ overview.current.students.pending }}
                </dd>
              </div>
              <div class="rounded-md bg-canvas/60 px-3 py-2">
                <dt class="text-xs text-ink/70">Started</dt>
                <dd class="text-sm font-medium text-ink">
                  {{ overview.current.started_at ? formatDate(overview.current.started_at) : '—' }}
                </dd>
              </div>
            </dl>
            <p v-if="overview.current.started_by" class="mt-2 text-xs text-ink/70">
              Started by {{ overview.current.started_by }}
            </p>
          </template>
          <p v-else class="mt-2 text-sm text-ink/70">
            No school year is set yet. GIAS follows the calendar until you start one.
          </p>
        </section>

        <!-- Start a new one -->
        <section
          v-if="canStart"
          class="rounded-[9px] border border-ink/10 bg-white p-5"
          aria-labelledby="start-title"
        >
          <h2 id="start-title" class="font-serif text-lg font-semibold text-ink">
            Start a new school year
          </h2>
          <label class="mt-3 block text-sm font-medium text-ink" for="new-ay">School year</label>
          <select
            id="new-ay"
            v-model.number="ayStart"
            class="mt-1.5 block h-11 w-56 rounded-md border border-ink/25 bg-white px-3 text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-brand"
          >
            <option v-for="y in choices" :key="y" :value="y">{{ label(y) }}</option>
          </select>

          <p class="mt-4 text-sm font-medium text-ink">When you start it:</p>
          <ul class="mt-1.5 space-y-1 text-sm text-ink/80" data-testid="rollover-preview">
            <li>
              <strong class="font-mono text-ink">{{ overview.rollover.archive }}</strong>
              {{ overview.rollover.archive === 1 ? 'student' : 'students' }} from earlier years will
              be archived: they can’t sign in, and their placements, reports and evaluations stay on
              record.
            </li>
            <li>
              <strong class="font-mono text-ink">{{ overview.rollover.carry }}</strong>
              {{ overview.rollover.carry === 1 ? 'student is' : 'students are' }} on an active
              placement and stay until it ends.
            </li>
            <li>
              <strong class="font-mono text-ink">{{ overview.rollover.move_pending }}</strong>
              pending
              {{
                overview.rollover.move_pending === 1 ? 'registration moves' : 'registrations move'
              }}
              into the new year.
            </li>
          </ul>
          <button
            type="button"
            class="mt-4 h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
            :disabled="ayStart === null || store.starting"
            @click="((confirmError = null), (confirming = true))"
          >
            Start {{ ayStart !== null ? label(ayStart) : 'school year' }}
          </button>
        </section>
      </div>

      <!-- History -->
      <section
        class="overflow-x-auto rounded-[9px] border border-ink/10 bg-white"
        aria-labelledby="years-title"
      >
        <h2 id="years-title" class="px-4 pt-4 font-serif text-lg font-semibold text-ink">
          School years
        </h2>
        <p v-if="!overview.years.length" class="px-4 py-4 text-sm text-ink/70">None yet.</p>
        <table v-else class="mt-2 w-full text-left text-sm">
          <thead
            class="bg-canvas/60 font-mono text-[10.5px] tracking-[0.06em] text-ink/70 uppercase"
          >
            <tr>
              <th scope="col" :class="th">School year</th>
              <th scope="col" :class="th">Started</th>
              <th scope="col" :class="th">Students</th>
              <th scope="col" :class="th">Active</th>
              <th scope="col" :class="th">Archived</th>
              <th scope="col" :class="th">Pending</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-ink/10">
            <tr v-for="y in overview.years" :key="y.id">
              <td class="px-4 py-3 font-medium text-ink">
                {{ y.label }}
                <span
                  v-if="y.is_current"
                  class="ml-2 rounded-full bg-brand/10 px-2 py-0.5 text-[10.5px] font-medium text-brand"
                  >Current</span
                >
              </td>
              <td class="px-4 py-3 text-ink">
                {{ y.started_at ? formatDate(y.started_at) : '—' }}
              </td>
              <td class="px-4 py-3 font-mono text-ink">{{ y.students.total }}</td>
              <td class="px-4 py-3 font-mono text-ink">{{ y.students.active }}</td>
              <td class="px-4 py-3 font-mono text-ink">{{ y.students.archived }}</td>
              <td class="px-4 py-3 font-mono text-ink">{{ y.students.pending }}</td>
            </tr>
          </tbody>
        </table>
      </section>
    </template>

    <ConfirmDialog
      v-if="confirming && ayStart !== null"
      :title="`Start ${label(ayStart)}?`"
      :message="confirmMessage"
      :confirm-label="`Start ${label(ayStart)}`"
      :busy="store.starting"
      :error="confirmError"
      @cancel="confirming = false"
      @confirm="confirmStart"
    />
  </div>
</template>
