<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import * as monitoringApi from '@/api/monitoring'
import DtrTable from '@/components/monitoring/DtrTable.vue'
import HoursBar from '@/components/monitoring/HoursBar.vue'
import ReportNarrative from '@/components/monitoring/ReportNarrative.vue'
import ReportStatusPill from '@/components/monitoring/ReportStatusPill.vue'
import { useDialog } from '@/composables/useDialog'
import { formatDate, formatHours, formatMonth, formatPeriod } from '@/lib/format'
import { useMonitoringStore } from '@/stores/monitoring'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { CloseCheck, StatusEventTrigger, WeeklyReport } from '@/types/monitoring'

/**
 * Right-side panel for one deployment: progress, reports, history; complete / withdraw (active),
 * closing checklist + close now + unlock (completed), reopen (closed). Mount with v-if.
 */
defineProps<{ isAdmin: boolean }>()
const emit = defineEmits<{ close: [] }>()

const store = useMonitoringStore()
/** A past school year is view only: no actions. */
const years = useViewedYearStore()
const uid = useId()
const panel = ref<HTMLElement | null>(null)

const d = computed(() => store.detail)
const isActive = computed(() => d.value?.status === 'active')
const isCompleted = computed(() => d.value?.status === 'completed')
const isClosed = computed(() => d.value?.status === 'closed')
const missing = computed(() => d.value?.progress.missing_hours ?? 0)
const events = computed(() => d.value?.status_events ?? [])
/** Signed reports may be unlocked only on a completed deployment that has been reopened. */
const canUnlock = computed(
  () => !years.isPast && isCompleted.value && events.value.some((e) => e.type === 'reopened'),
)

// Revision R5: Overview | DTR tabs. The DTR tab shows one month (default: the latest reported).
type Tab = 'overview' | 'dtr'
const tab = ref<Tab>('overview')
const defaultMonth = computed(() => {
  const last = d.value?.reports.at(-1)
  return (last?.period_end ?? d.value?.start_date ?? '').slice(0, 7)
})
const monthInput = ref('')
watch(
  () => store.detail?.id,
  () => {
    tab.value = 'overview'
    monthInput.value = ''
  },
)
async function showTab(next: Tab): Promise<void> {
  tab.value = next
  if (next === 'dtr' && !monthInput.value && defaultMonth.value) {
    monthInput.value = defaultMonth.value
    await store.loadDtr(monthInput.value)
  }
}
function onMonthChange(): void {
  if (/^\d{4}-\d{2}$/.test(monthInput.value)) store.loadDtr(monthInput.value)
}
const dtrDownloadError = ref<string | null>(null)
const downloadingDtr = ref(false)
async function downloadDtr(): Promise<void> {
  downloadingDtr.value = true
  dtrDownloadError.value = await store.downloadDtr()
  downloadingDtr.value = false
}

const expanded = ref<Set<number>>(new Set())
function toggle(id: number): void {
  const next = new Set(expanded.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  expanded.value = next
}

// Closing checklist (completed deployments)
const closeCheck = ref<CloseCheck | null>(null)
watch(
  () => store.detail,
  async (detail) => {
    closeCheck.value = null
    if (detail?.status !== 'completed') return
    try {
      const check = await monitoringApi.closeCheck(detail.id)
      if (store.detail?.id === detail.id) closeCheck.value = check
    } catch {
      // The checklist is informative; "Close now" re-checks on the server.
    }
  },
  { immediate: true },
)

// Inline confirmations (kept inside this dialog rather than stacking a second one)
type Confirm = 'complete' | 'force' | 'withdraw' | 'reopen' | 'closeNow' | 'unlock' | null
const confirming = ref<Confirm>(null)
const reason = ref('')
const unlockTarget = ref<WeeklyReport | null>(null)
const actionError = ref<string | null>(null)
const confirmButton = ref<HTMLButtonElement | null>(null)
/** Revision R2: completing would also close it (warn first). */
const closesOnComplete = ref(false)
const needsText = computed(() => ['force', 'reopen', 'unlock'].includes(confirming.value ?? ''))

const TRIGGER_TEXT: Record<StatusEventTrigger, string> = {
  report_signed: 'closed when the last weekly report was countersigned',
  report_returned: 'closed when the last pending weekly report was returned',
  evaluation_reviewed: 'closed when the final evaluation was reviewed',
  deployment_completed: 'closed when the deployment was marked completed',
  manual_close: 'closed with “Close now”',
  reopen: 'reopened for corrections',
}

async function ask(kind: Confirm, report: WeeklyReport | null = null): Promise<void> {
  confirming.value = kind
  unlockTarget.value = report
  reason.value = ''
  actionError.value = null
  closesOnComplete.value = false
  if (kind === 'complete' && d.value) {
    try {
      closesOnComplete.value = (await monitoringApi.completionCloseImpact(d.value.id)).would_close
    } catch {
      // The preview is advisory; completing still works.
    }
  }
  await nextTick()
  if (needsText.value) document.getElementById(`${uid}-reason`)?.focus()
  else confirmButton.value?.focus()
}

async function confirm(): Promise<void> {
  actionError.value = null
  const text = reason.value.trim()
  if (needsText.value && (text.length < 10 || text.length > 500)) {
    actionError.value =
      confirming.value === 'unlock'
        ? 'Write a note of 10–500 characters so the intern knows what to correct.'
        : 'Give a reason of 10–500 characters.'
    document.getElementById(`${uid}-reason`)?.focus()
    return
  }
  let error: string | null
  switch (confirming.value) {
    case 'withdraw':
      error = await store.withdraw()
      break
    case 'reopen':
      error = await store.reopen(text)
      break
    case 'closeNow':
      error = await store.closeNow()
      break
    case 'unlock':
      error = unlockTarget.value ? await store.unlockReport(unlockTarget.value.id, text) : null
      break
    default:
      error = await store.complete(confirming.value === 'force' ? { force: true, note: text } : {})
  }
  if (error) actionError.value = error
  else confirming.value = null
}

const confirmLabel = computed(() => {
  if (store.working) return 'Working…'
  switch (confirming.value) {
    case 'withdraw':
      return 'Withdraw placement'
    case 'reopen':
      return 'Reopen deployment'
    case 'closeNow':
      return 'Close now'
    case 'unlock':
      return 'Unlock for correction'
    default:
      return confirming.value === 'complete' && closesOnComplete.value
        ? 'Mark completed and close'
        : 'Mark completed'
  }
})

useDialog(panel, {
  onClose: () => {
    if (!store.working) emit('close')
  },
})

const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
const notice = 'rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink'
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 bg-ink/40" @click.self="!store.working && emit('close')">
      <aside
        ref="panel"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="`${uid}-title`"
        class="absolute inset-y-0 right-0 flex w-full max-w-[480px] flex-col bg-white shadow-2xl"
      >
        <header class="flex items-start justify-between gap-3 border-b border-ink/10 px-5 py-4">
          <div>
            <h2 :id="`${uid}-title`" class="font-serif text-xl font-semibold text-ink">
              {{ d?.student.name ?? 'Loading…' }}
            </h2>
            <p v-if="d" class="font-mono text-[11px] text-ink/70 uppercase">
              {{ d.student.program?.code ?? '—' }} · {{ d.student.student_number }}
            </p>
            <span
              v-if="isClosed"
              class="mt-1 inline-block rounded-full bg-ink/75 px-2 py-0.5 text-xs font-medium text-white"
              >Closed</span
            >
            <span
              v-else-if="d?.reopened"
              class="mt-1 inline-block rounded-full bg-accent/20 px-2 py-0.5 text-xs font-medium text-accent-ink"
              >Reopened</span
            >
          </div>
          <button
            type="button"
            aria-label="Close"
            class="grid size-9 place-items-center rounded-md text-2xl leading-none text-ink/70 hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand"
            @click="emit('close')"
          >
            <span aria-hidden="true">×</span>
          </button>
        </header>

        <div
          v-if="d && !store.loadingDetail"
          role="tablist"
          aria-label="Deployment sections"
          class="flex gap-1 border-b border-ink/10 px-5"
        >
          <button
            v-for="t in [
              { key: 'overview', label: 'Overview' },
              { key: 'dtr', label: 'DTR' },
            ] as const"
            :id="`${uid}-tab-${t.key}`"
            :key="t.key"
            type="button"
            role="tab"
            :aria-selected="tab === t.key"
            :aria-controls="`${uid}-panel-${t.key}`"
            class="-mb-px border-b-2 px-3 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-brand"
            :class="
              tab === t.key
                ? 'border-brand text-brand'
                : 'border-transparent text-ink/70 hover:text-ink'
            "
            @click="showTab(t.key)"
          >
            {{ t.label }}
          </button>
        </div>

        <p v-if="store.loadingDetail" class="px-5 py-8 text-sm text-ink/70">Loading…</p>

        <!-- Revision R5: the deployment's Daily Time Record, one month at a time -->
        <div
          v-else-if="d && tab === 'dtr'"
          :id="`${uid}-panel-dtr`"
          role="tabpanel"
          :aria-labelledby="`${uid}-tab-dtr`"
          class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4"
        >
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <label :for="`${uid}-month`" class="block text-sm font-medium text-ink">Month</label>
              <input
                :id="`${uid}-month`"
                v-model="monthInput"
                type="month"
                :min="d.start_date.slice(0, 7)"
                class="mt-1 block h-10 rounded-md border border-ink/25 px-3 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                @change="onMonthChange"
              />
            </div>
            <button
              type="button"
              :disabled="downloadingDtr || !store.dtrMonth"
              class="h-10 rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-60"
              @click="downloadDtr"
            >
              {{ downloadingDtr ? 'Preparing…' : 'Download DTR (PDF)' }}
            </button>
          </div>
          <p v-if="dtrDownloadError" role="alert" class="text-sm text-red-700">
            {{ dtrDownloadError }}
          </p>
          <p v-if="store.dtrError" role="alert" class="text-sm text-red-700">
            {{ store.dtrError }}
          </p>
          <p v-else-if="store.loadingDtr" class="text-sm text-ink/70">Loading DTR…</p>
          <template v-else-if="store.dtrMeta">
            <p class="text-sm text-ink/80">
              {{ formatMonth(store.dtrMeta.month) }}: {{ store.dtrMeta.days_logged }}
              {{ store.dtrMeta.days_logged === 1 ? 'day' : 'days' }} logged ·
              {{ formatHours(store.dtrMeta.total_hours) }} h
              <template v-if="store.dtrMeta.late_entries">
                ·
                <span class="text-accent-ink"
                  >{{ store.dtrMeta.late_entries }} late
                  {{ store.dtrMeta.late_entries === 1 ? 'entry' : 'entries' }}</span
                >
              </template>
            </p>
            <DtrTable
              :entries="store.dtrEntries"
              :caption="`DTR for ${formatMonth(store.dtrMeta.month)}`"
              empty-text="No days logged this month."
            />
            <p class="text-xs text-ink/70">
              Only hours in countersigned weeks count toward the requirement.
            </p>
          </template>
        </div>

        <div
          v-else-if="d"
          :id="`${uid}-panel-overview`"
          role="tabpanel"
          :aria-labelledby="`${uid}-tab-overview`"
          class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4"
        >
          <p v-if="d.reopened" :class="notice">
            Reopened<template v-if="d.reopened.by"> by {{ d.reopened.by }}</template> for
            corrections: {{ d.reopened.reason }}
          </p>

          <section>
            <h3 :class="label">Host training establishment</h3>
            <p class="mt-0.5 font-medium text-ink">{{ d.partner.company_name }}</p>
            <p class="text-sm text-ink/75">{{ d.partner.city }}, {{ d.partner.province }}</p>
            <p class="text-sm text-ink/75">
              Supervisor: {{ d.partner.contact_person }} · {{ d.partner.contact_number ?? '—' }}
            </p>
            <p class="mt-1 text-xs text-ink/70">Started {{ formatDate(d.start_date) }}</p>
          </section>

          <section>
            <h3 :class="label">Progress</h3>
            <div class="mt-1"><HoursBar :progress="d.progress" /></div>
            <p class="mt-1 text-xs text-ink/70">
              {{ d.progress.percent }}% · {{ formatHours(d.progress.pending_hours) }} h awaiting
              signature · {{ d.progress.weeks_elapsed }} weeks elapsed
            </p>
            <p v-if="d.progress.is_overdue" class="mt-2 text-sm text-accent-ink">
              No report in over 14 days.
            </p>
            <p v-if="isCompleted || isClosed" class="mt-2 text-sm text-brand">
              Completed {{ d.completed_at ? formatDate(d.completed_at) : ''
              }}<template v-if="d.completed_by"> by {{ d.completed_by }}</template
              >.
              <span v-if="d.completion_note" class="block text-ink/75"
                >Note: {{ d.completion_note }}</span
              >
            </p>
            <p v-if="d.status === 'withdrawn'" class="mt-2 text-sm text-ink/75">Withdrawn.</p>
          </section>

          <!-- Revision R3: closing conditions (completed deployments) -->
          <section v-if="isCompleted && closeCheck">
            <h3 :class="label">Closing conditions</h3>
            <ul class="mt-1 space-y-1">
              <li
                v-for="condition in closeCheck.conditions"
                :key="condition.key"
                class="flex items-start gap-2 text-sm"
              >
                <span
                  aria-hidden="true"
                  class="mt-0.5 w-4 shrink-0 text-center font-medium"
                  :class="condition.met ? 'text-brand' : 'text-red-700'"
                  >{{ condition.met ? '✓' : '✕' }}</span
                >
                <span class="text-ink">
                  <span class="sr-only">{{ condition.met ? 'Met:' : 'Not met:' }}</span>
                  {{ condition.detail }}
                </span>
              </li>
            </ul>
            <p v-if="!years.isPast" class="mt-1 text-xs text-ink/70">
              It closes by itself when the last condition is met; “Close now” closes it when they
              all already hold.
            </p>
          </section>

          <!-- Revision R3: close / reopen history -->
          <section v-if="events.length">
            <h3 :class="label">History</h3>
            <ol class="mt-1 space-y-2 border-l-2 border-ink/10 pl-3">
              <li v-for="event in events" :key="event.id" class="text-sm">
                <p class="text-ink">
                  <span
                    class="font-medium"
                    :class="event.type === 'reopened' ? 'text-accent-ink' : 'text-ink'"
                    >{{ event.type === 'reopened' ? 'Reopened' : 'Closed' }}</span
                  >
                  · {{ formatDate(event.at) }}
                </p>
                <p class="text-xs text-ink/75">
                  {{ TRIGGER_TEXT[event.trigger]
                  }}<template v-if="event.actor"> by {{ event.actor }}</template
                  >.
                  <span v-if="event.reason" class="block">Reason: {{ event.reason }}</span>
                </p>
              </li>
            </ol>
          </section>

          <section>
            <h3 :class="label">Weekly reports ({{ d.reports.length }})</h3>
            <p v-if="!d.reports.length" class="mt-1 text-sm text-ink/70">No reports yet.</p>
            <ul v-else class="mt-1 divide-y divide-ink/10 border-y border-ink/10">
              <li v-for="report in d.reports" :key="report.id">
                <button
                  type="button"
                  :aria-expanded="expanded.has(report.id)"
                  :aria-controls="`${uid}-r-${report.id}`"
                  class="flex w-full items-center justify-between gap-3 py-2 text-left text-sm hover:bg-canvas focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
                  @click="toggle(report.id)"
                >
                  <span>
                    <span class="font-medium text-ink">Week {{ report.week_number }}</span>
                    <span class="text-ink/70">
                      · {{ formatPeriod(report.period_start, report.period_end) }}</span
                    >
                  </span>
                  <span class="flex items-center gap-2">
                    <span class="font-mono text-xs text-ink"
                      >{{ formatHours(report.total_hours) }} h</span
                    >
                    <ReportStatusPill :status="report.status" />
                  </span>
                </button>
                <div v-if="expanded.has(report.id)" :id="`${uid}-r-${report.id}`" class="pb-3">
                  <ReportNarrative :report="report" />
                  <p v-if="report.return_note" class="mt-2 text-xs text-accent-ink">
                    Return note: {{ report.return_note }}
                  </p>
                  <button
                    v-if="canUnlock && report.status === 'signed'"
                    type="button"
                    class="mt-2 rounded-md border border-accent-ink/60 px-3 py-1.5 text-xs font-medium text-accent-ink hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-brand"
                    @click="ask('unlock', report)"
                  >
                    Unlock for correction
                  </button>
                </div>
              </li>
            </ul>
          </section>
        </div>

        <!-- Actions -->
        <footer
          v-if="!years.isPast && d && tab === 'overview' && (isActive || isCompleted || isClosed)"
          class="space-y-3 border-t border-ink/10 bg-canvas/60 px-5 py-4"
        >
          <div
            v-if="actionError"
            role="alert"
            class="rounded-md border border-red-700/30 bg-red-50 px-3 py-2 text-sm text-red-800"
          >
            {{ actionError }}
          </div>

          <div
            v-if="confirming"
            role="alertdialog"
            :aria-labelledby="`${uid}-confirm`"
            :aria-describedby="confirming === 'reopen' ? `${uid}-reopen-warning` : undefined"
            class="space-y-3"
          >
            <p :id="`${uid}-confirm`" class="text-sm text-ink">
              <template v-if="confirming === 'complete'"
                >Mark {{ d.student.name }}’s OJT as completed?</template
              >
              <template v-else-if="confirming === 'force'">
                Complete anyway with {{ formatHours(missing) }} hours still missing? Give a reason;
                it is kept with the record.
              </template>
              <template v-else-if="confirming === 'reopen'">
                Reopen {{ d.student.name }}’s deployment for corrections? Give the reason.
              </template>
              <template v-else-if="confirming === 'closeNow'">
                Close {{ d.student.name }}’s deployment now? Every closing condition holds.
              </template>
              <template v-else-if="confirming === 'unlock' && unlockTarget">
                Unlock week {{ unlockTarget.week_number }} for correction? It goes back to the
                intern, and the partner must countersign it again.
              </template>
              <template v-else>
                Withdraw {{ d.student.name }} from {{ d.partner.company_name }}? The slot opens
                again; reports are kept.
              </template>
            </p>
            <p v-if="confirming === 'complete' && closesOnComplete" :class="notice">
              Marking this completed closes the deployment. The Industry Partner will lose access to
              {{ d.student.name }}’s records.
            </p>
            <p v-if="confirming === 'reopen'" :id="`${uid}-reopen-warning`" :class="notice">
              The Industry Partner will regain access to {{ d.student.name }}’s records until the
              deployment closes again. The Admin and the program’s Dean are notified.
            </p>
            <p v-if="confirming === 'closeNow'" :class="notice">
              The Industry Partner will lose access to {{ d.student.name }}’s records.
            </p>
            <div v-if="needsText">
              <label :for="`${uid}-reason`" class="block text-sm font-medium text-ink">{{
                confirming === 'unlock' ? 'What should the intern correct?' : 'Reason'
              }}</label>
              <textarea
                :id="`${uid}-reason`"
                v-model="reason"
                rows="2"
                maxlength="500"
                required
                :aria-describedby="`${uid}-reason-count`"
                class="mt-1 block w-full rounded-md border border-ink/25 px-3 py-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
              />
              <p :id="`${uid}-reason-count`" class="mt-1 text-right font-mono text-xs text-ink/70">
                {{ reason.trim().length }}/500<span class="sr-only"> characters, minimum 10</span>
              </p>
            </div>
            <div class="flex justify-end gap-2">
              <button
                type="button"
                :disabled="store.working"
                class="h-10 rounded-md px-3 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand"
                @click="confirming = null"
              >
                Cancel
              </button>
              <button
                ref="confirmButton"
                type="button"
                :disabled="store.working"
                class="h-10 rounded-md px-4 text-sm font-medium text-white focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-70"
                :class="
                  confirming === 'withdraw'
                    ? 'bg-red-700 hover:bg-red-800 focus-visible:outline-red-700'
                    : 'bg-brand hover:bg-brand-dark focus-visible:outline-brand'
                "
                @click="confirm"
              >
                {{ confirmLabel }}
              </button>
            </div>
          </div>

          <!-- Active: complete / withdraw -->
          <div v-else-if="isActive" class="space-y-2">
            <button
              type="button"
              :disabled="missing > 0"
              class="h-11 w-full rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50"
              @click="ask('complete')"
            >
              Mark completed
            </button>
            <p v-if="missing > 0" class="text-center text-xs text-ink/75">
              {{ formatHours(missing) }} countersigned hours still missing.
              <button
                v-if="isAdmin"
                type="button"
                class="font-medium text-brand underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-brand"
                @click="ask('force')"
              >
                Complete anyway
              </button>
            </p>
            <button
              type="button"
              class="h-10 w-full rounded-md border border-red-700/60 px-4 text-sm font-medium text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
              @click="ask('withdraw')"
            >
              Withdraw placement
            </button>
          </div>

          <!-- Completed: close now (only when every condition holds) -->
          <div v-else-if="isCompleted" class="space-y-1">
            <button
              type="button"
              :disabled="!closeCheck?.can_close_now"
              :aria-describedby="`${uid}-close-help`"
              class="h-11 w-full rounded-md bg-ink/80 px-4 text-sm font-medium text-white hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50"
              @click="ask('closeNow')"
            >
              Close now
            </button>
            <p :id="`${uid}-close-help`" class="text-center text-xs text-ink/75">
              {{
                closeCheck?.can_close_now
                  ? 'Every closing condition holds.'
                  : 'Available once every closing condition above holds.'
              }}
            </p>
          </div>

          <!-- Closed: reopen -->
          <div v-else-if="isClosed">
            <button
              type="button"
              class="h-11 w-full rounded-md border border-accent-ink/70 px-4 text-sm font-medium text-accent-ink hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              @click="ask('reopen')"
            >
              Reopen deployment
            </button>
          </div>
        </footer>
      </aside>
    </div>
  </Teleport>
</template>
