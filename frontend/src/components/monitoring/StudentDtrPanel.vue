<script setup lang="ts">
import { computed, reactive, ref, useId, watch } from 'vue'
import DtrTable from '@/components/monitoring/DtrTable.vue'
import DtrVerificationChip from '@/components/monitoring/DtrVerificationChip.vue'
import ReportStatusPill from '@/components/monitoring/ReportStatusPill.vue'
import {
  addDays,
  formatDate,
  formatHours,
  formatMinutes,
  formatMonth,
  formatPeriod,
  parseDate,
} from '@/lib/format'
import { useStudentDtrStore } from '@/stores/studentDtr'
import type { DtrEntry, DtrEntryPayload } from '@/types/monitoring'

/**
 * Revision R5: the student's Daily Time Record. Week view (default): the week's seven days with
 * AM / PM arrival and departure, live hours, remarks and Save per row; days before the deployment
 * or in the future are disabled, and a submitted / signed week is read-only. Month view: a
 * read-only table and "Download DTR (PDF)". `week` follows Module 6 week periods.
 */
const props = defineProps<{ startDate: string }>()
const week = defineModel<number>('week', { required: true })
const emit = defineEmits<{ changed: [] }>()

const store = useStudentDtrStore()
const uid = useId()
const view = ref<'week' | 'month'>('week')

watch(week, (n) => store.loadWeek(n), { immediate: true })

const meta = computed(() => store.weekMeta)
const today = computed(() => meta.value?.today ?? '')

// Rows

interface Row {
  am_in: string
  am_out: string
  pm_in: string
  pm_out: string
  remarks: string
}

const days = computed(() =>
  meta.value ? Array.from({ length: 7 }, (_, i) => addDays(meta.value!.week.period_start, i)) : [],
)
const byDate = computed(
  () => new Map<string, DtrEntry>(store.weekEntries.map((entry) => [entry.date, entry])),
)
const rows = reactive<Record<string, Row>>({})
const rowErrors = reactive<Record<string, string>>({})

function rowFrom(entry: DtrEntry | undefined): Row {
  return {
    am_in: entry?.am_in ?? '',
    am_out: entry?.am_out ?? '',
    pm_in: entry?.pm_in ?? '',
    pm_out: entry?.pm_out ?? '',
    remarks: entry?.remarks ?? '',
  }
}

watch(
  () => [store.weekMeta, store.weekEntries] as const,
  () => {
    for (const key of Object.keys(rows)) delete rows[key]
    for (const key of Object.keys(rowErrors)) delete rowErrors[key]
    for (const day of days.value) rows[day] = rowFrom(byDate.value.get(day))
  },
  { immediate: true },
)

const toMinutes = (time: string) => {
  const [h, m] = time.split(':').map(Number)
  return (h ?? 0) * 60 + (m ?? 0)
}

/** Live hours, same rule as the server: each complete pair, out after in. */
function liveMinutes(row: Row): number {
  let total = 0
  if (row.am_in && row.am_out) total += Math.max(0, toMinutes(row.am_out) - toMinutes(row.am_in))
  if (row.pm_in && row.pm_out) total += Math.max(0, toMinutes(row.pm_out) - toMinutes(row.pm_in))
  return total
}

/** Why a day can't be edited, or null. */
function lockedReason(day: string): string | null {
  if (day < props.startDate) return 'Before your deployment started'
  if (today.value && day > today.value) return 'Not yet'
  if (!meta.value?.editable) return 'Locked'
  if (byDate.value.get(day)?.verified_at) return 'Verified: locked'
  return null
}

/** Can't be filled in and holds no entry: phones show only its date and the reason. */
const nothingLogged = (day: string) => lockedReason(day) !== null && !byDate.value.get(day)

function isDirty(day: string): boolean {
  const row = rows[day]
  const saved = rowFrom(byDate.value.get(day))
  return !!row && (Object.keys(saved) as (keyof Row)[]).some((k) => row[k].trim() !== saved[k])
}

async function save(day: string): Promise<void> {
  const row = rows[day]
  if (!row) return
  delete rowErrors[day]
  const value = (v: string) => (v.trim() === '' ? null : v.trim())
  const payload: DtrEntryPayload = {
    am_in: value(row.am_in),
    am_out: value(row.am_out),
    pm_in: value(row.pm_in),
    pm_out: value(row.pm_out),
    remarks: value(row.remarks),
  }
  const errors = await store.save(day, payload)
  if (errors) {
    rowErrors[day] = errors.form ?? Object.values(errors)[0] ?? 'Could not save this day.'
    return
  }
  emit('changed')
}

async function clear(day: string): Promise<void> {
  delete rowErrors[day]
  const error = await store.remove(day)
  if (error) rowErrors[day] = error
  else emit('changed')
}

// Week navigation

const weekOf = (day: string) =>
  Math.floor(
    Math.round((parseDate(day).getTime() - parseDate(props.startDate).getTime()) / 86_400_000) / 7,
  ) + 1
const todayWeek = computed(() =>
  today.value && today.value >= props.startDate ? weekOf(today.value) : null,
)
const nextStartsLater = computed(
  () => !meta.value || (!!today.value && addDays(meta.value.week.period_start, 7) > today.value),
)

const lockedText = computed(() => {
  const m = meta.value
  if (!m || m.editable) return null
  if (m.report?.status === 'submitted')
    return 'This week is submitted, so its DTR is locked. It opens again if your supervisor returns it.'
  if (m.report?.status === 'signed') return 'This week is countersigned. Its DTR is final.'
  if (m.deployment_status === 'closed') return 'Your deployment is closed. Your DTR is read-only.'
  if (m.deployment_status === 'completed')
    return 'Your deployment is completed. Only a week returned for correction can still change.'
  return 'Your DTR is read-only.'
})

// Month view

const monthInput = ref('')
/**
 * Defaults to the shown week's month. The week's start is computed here (start date + 7·(week−1),
 * as the server does) rather than read from the loaded week, so Month works before it loads.
 */
async function showMonth(): Promise<void> {
  view.value = 'month'
  if (!monthInput.value) {
    monthInput.value = addDays(props.startDate, 7 * (week.value - 1)).slice(0, 7)
  }
  await store.loadMonth(monthInput.value)
}
function onMonthChange(): void {
  if (/^\d{4}-\d{2}$/.test(monthInput.value)) store.loadMonth(monthInput.value)
}
const downloading = ref(false)
const downloadError = ref<string | null>(null)
async function download(): Promise<void> {
  downloading.value = true
  downloadError.value = await store.downloadPdf()
  downloading.value = false
}

const cell =
  'py-2 pr-2 max-md:p-0 max-md:before:mb-1 max-md:before:block max-md:before:font-mono max-md:before:text-[10.5px] max-md:before:tracking-[0.08em] max-md:before:text-ink/70 max-md:before:uppercase max-md:before:content-[attr(data-label)]'
const input =
  'h-10 w-[6.5rem] max-md:h-11 max-md:w-full rounded-md border border-ink/25 px-2 font-mono text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand disabled:bg-ink/[0.04] disabled:text-ink/60'
const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div
        role="group"
        aria-label="DTR view"
        class="inline-flex rounded-md border border-ink/15 p-0.5"
      >
        <button
          type="button"
          :aria-pressed="view === 'week'"
          class="rounded px-3 py-1.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-brand"
          :class="view === 'week' ? 'bg-brand text-white' : 'text-ink/75 hover:text-ink'"
          @click="view = 'week'"
        >
          Week
        </button>
        <button
          type="button"
          :aria-pressed="view === 'month'"
          class="rounded px-3 py-1.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-brand"
          :class="view === 'month' ? 'bg-brand text-white' : 'text-ink/75 hover:text-ink'"
          @click="showMonth"
        >
          Month
        </button>
      </div>

      <div v-if="view === 'week'" class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="week <= 1"
          class="h-9 rounded-md border border-ink/20 px-3 text-sm text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50"
          @click="week = week - 1"
        >
          ‹ Previous
        </button>
        <button
          type="button"
          :disabled="todayWeek === null || todayWeek === week"
          class="h-9 rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50"
          @click="todayWeek !== null && (week = todayWeek)"
        >
          Today
        </button>
        <button
          type="button"
          :disabled="nextStartsLater"
          class="h-9 rounded-md border border-ink/20 px-3 text-sm text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50"
          @click="week = week + 1"
        >
          Next ›
        </button>
      </div>
    </div>

    <p
      v-if="store.error"
      role="alert"
      class="rounded-md border border-red-700/30 bg-red-50 px-3 py-2 text-sm text-red-800"
    >
      {{ store.error }}
    </p>

    <!-- Week -->
    <template v-if="view === 'week'">
      <p v-if="!meta && store.loadingWeek" class="text-sm text-ink/70">Loading…</p>
      <template v-else-if="meta">
        <div class="flex flex-wrap items-center gap-3">
          <h3 class="font-serif text-lg font-semibold text-ink">
            Week {{ meta.week.week_number }} ·
            {{ formatPeriod(meta.week.period_start, meta.week.period_end) }}
          </h3>
          <ReportStatusPill v-if="meta.report" :status="meta.report.status" />
          <span class="ml-auto font-mono text-sm text-ink" aria-live="polite">
            Total {{ formatHours(meta.report?.total_hours ?? 0) }} h
          </span>
        </div>
        <p
          v-if="meta.report?.status === 'returned' && meta.report.return_note"
          class="rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink"
        >
          <span class="font-medium text-accent-ink">Returned:</span>
          {{ meta.report.return_note }}
        </p>
        <p v-if="lockedText" class="rounded-md bg-ink/[0.05] px-3 py-2 text-sm text-ink/80">
          {{ lockedText }}
        </p>

        <!-- Phones: each day is a stacked block instead of a wide row. -->
        <div class="relative overflow-x-auto">
          <table class="w-full text-left text-sm max-md:block">
            <caption class="sr-only">
              Daily Time Record, week
              {{
                meta.week.week_number
              }}
            </caption>
            <thead :class="[label, 'max-md:hidden']">
              <tr class="border-b border-ink/10">
                <th scope="col" class="py-2 pr-3 font-medium">Date</th>
                <th scope="col" class="py-2 pr-2 font-medium">AM in</th>
                <th scope="col" class="py-2 pr-2 font-medium">AM out</th>
                <th scope="col" class="py-2 pr-2 font-medium">PM in</th>
                <th scope="col" class="py-2 pr-2 font-medium">PM out</th>
                <th scope="col" class="py-2 pr-3 text-right font-medium">Hours</th>
                <th scope="col" class="py-2 pr-2 font-medium">Remarks</th>
                <th scope="col" class="py-2 font-medium"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody class="max-md:block">
              <template v-for="day in days" :key="day">
                <tr
                  v-if="rows[day]"
                  class="border-b border-ink/10 align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2.5 max-md:px-1 max-md:py-3"
                  :class="day === today ? 'bg-brand/[0.04]' : ''"
                >
                  <th
                    scope="row"
                    class="py-2 pr-3 text-left font-normal whitespace-nowrap text-ink max-md:p-0"
                    :class="nothingLogged(day) ? '' : 'max-md:col-span-2'"
                  >
                    <span class="font-mono text-xs text-ink/70">{{
                      parseDate(day).toLocaleDateString('en-PH', { weekday: 'short' })
                    }}</span>
                    {{ formatDate(day) }}
                    <span v-if="day === today" class="ml-1 text-xs font-medium text-brand"
                      >Today</span
                    >
                    <span
                      v-if="byDate.get(day)?.late_entry"
                      class="ml-1 rounded-full bg-accent/20 px-2 py-0.5 text-[11px] font-medium text-accent-ink"
                      >Late entry</span
                    >
                    <DtrVerificationChip :state="byDate.get(day)?.verification" class="ml-1" />
                  </th>
                  <td
                    v-for="field in ['am_in', 'am_out', 'pm_in', 'pm_out'] as const"
                    :key="field"
                    :data-label="field.replace('_', ' ')"
                    :class="[cell, nothingLogged(day) ? 'max-md:hidden' : '']"
                  >
                    <input
                      v-model="rows[day][field]"
                      type="time"
                      :disabled="lockedReason(day) !== null"
                      :aria-label="`${field.replace('_', ' ').toUpperCase()} on ${formatDate(day)}`"
                      :aria-invalid="rowErrors[day] ? 'true' : undefined"
                      :class="input"
                    />
                  </td>
                  <td
                    class="py-2 pr-3 text-right font-mono whitespace-nowrap text-ink max-md:order-1 max-md:self-center max-md:p-0"
                    :class="nothingLogged(day) ? 'max-md:hidden' : ''"
                  >
                    <span class="font-sans text-ink/70 md:hidden">Hours </span
                    >{{ formatMinutes(liveMinutes(rows[day])) }}
                  </td>
                  <td
                    data-label="Remarks"
                    :class="[cell, 'max-md:col-span-2', nothingLogged(day) ? 'max-md:hidden' : '']"
                  >
                    <input
                      v-model="rows[day].remarks"
                      type="text"
                      maxlength="255"
                      :disabled="lockedReason(day) !== null"
                      :aria-label="`Remarks on ${formatDate(day)}`"
                      placeholder="e.g. Holiday"
                      class="h-10 w-full min-w-[9rem] rounded-md border border-ink/25 px-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand disabled:bg-ink/[0.04] disabled:text-ink/60"
                    />
                  </td>
                  <td
                    class="py-2 whitespace-nowrap max-md:p-0"
                    :class="nothingLogged(day) ? 'max-md:text-right' : ''"
                  >
                    <template v-if="lockedReason(day) === null">
                      <button
                        type="button"
                        :disabled="store.savingDate !== null || !isDirty(day)"
                        class="h-9 rounded-md bg-brand px-3 text-sm max-md:h-11 max-md:px-5 font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
                        :aria-label="`Save ${formatDate(day)}`"
                        @click="save(day)"
                      >
                        {{ store.savingDate === day ? 'Saving…' : 'Save' }}
                      </button>
                      <button
                        v-if="byDate.get(day)"
                        type="button"
                        :disabled="store.savingDate !== null"
                        class="ml-1 h-9 rounded-md px-2 text-sm max-md:h-11 text-ink/75 hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50"
                        :aria-label="`Clear ${formatDate(day)}`"
                        @click="clear(day)"
                      >
                        Clear
                      </button>
                    </template>
                    <span v-else class="text-xs text-ink/60">{{ lockedReason(day) }}</span>
                  </td>
                </tr>
                <tr v-if="byDate.get(day)?.flag_note" class="max-md:block">
                  <td colspan="8" class="pb-2 max-md:block">
                    <p
                      class="rounded-md border-l-[3px] border-red-700 bg-red-50 px-3 py-2 text-sm text-ink"
                    >
                      <span class="font-medium text-red-800"
                        >Your supervisor flagged {{ formatDate(day) }}:</span
                      >
                      {{ byDate.get(day)?.flag_note }}
                      <span class="text-ink/70">Fix the times or remarks and save the day.</span>
                    </p>
                  </td>
                </tr>
                <tr v-if="rowErrors[day]" class="max-md:block">
                  <td colspan="8" class="pb-2 max-md:block">
                    <p role="alert" class="text-sm text-red-700">
                      {{ formatDate(day) }}: {{ rowErrors[day] }}
                    </p>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <p class="text-xs text-ink/70">
          Fill a whole pair (arrival and departure) or leave it empty; a half-day is fine. GIAS
          computes the hours (at most 12 a day). Days logged more than 3 days late are marked “Late
          entry” for your supervisor. Your supervisor may verify days as you go; a verified day is
          locked unless they undo it.
        </p>
      </template>
    </template>

    <!-- Month -->
    <template v-else>
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <label :for="`${uid}-month`" class="block text-sm font-medium text-ink">Month</label>
          <input
            :id="`${uid}-month`"
            v-model="monthInput"
            type="month"
            :min="startDate.slice(0, 7)"
            class="mt-1 block h-10 rounded-md border border-ink/25 px-3 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
            @change="onMonthChange"
          />
        </div>
        <button
          type="button"
          :disabled="downloading || !store.month"
          class="h-10 rounded-md border border-brand px-4 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-60"
          @click="download"
        >
          {{ downloading ? 'Preparing…' : 'Download DTR (PDF)' }}
        </button>
      </div>
      <p v-if="downloadError" role="alert" class="text-sm text-red-700">{{ downloadError }}</p>
      <p v-if="store.loadingMonth" class="text-sm text-ink/70">Loading…</p>
      <template v-else-if="store.monthMeta">
        <p class="text-sm text-ink/80">
          {{ formatMonth(store.monthMeta.month) }}: {{ store.monthMeta.days_logged }}
          {{ store.monthMeta.days_logged === 1 ? 'day' : 'days' }} logged ·
          {{ formatHours(store.monthMeta.total_hours) }} h
          <template v-if="store.monthMeta.late_entries">
            · {{ store.monthMeta.late_entries }} late
            {{ store.monthMeta.late_entries === 1 ? 'entry' : 'entries' }}
          </template>
        </p>
        <DtrTable
          :entries="store.monthEntries"
          :caption="`DTR for ${formatMonth(store.monthMeta.month)}`"
          empty-text="No days logged this month."
        />
      </template>
    </template>
  </div>
</template>
