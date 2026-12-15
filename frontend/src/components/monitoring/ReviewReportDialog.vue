<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useId } from 'vue'
import * as partnerApi from '@/api/partnerReports'
import DtrTable from '@/components/monitoring/DtrTable.vue'
import ReportNarrative from '@/components/monitoring/ReportNarrative.vue'
import ReportStatusPill from '@/components/monitoring/ReportStatusPill.vue'
import { useDialog } from '@/composables/useDialog'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { formatHours, formatMonth, formatPeriod } from '@/lib/format'
import type { CloseImpact, DtrEntry, WeeklyReport } from '@/types/monitoring'

/**
 * Partner: review a weekly report (its DTR, tasks and learnings); countersign or return it
 * (submitted reports only). Revision R5: the week's DTR replaces the typed hours.
 */
const props = defineProps<{ report: WeeklyReport }>()

// The list row has no entries: load the report with its DTR.
const entries = ref<DtrEntry[] | null>(null)
const dtrError = ref<string | null>(null)
onMounted(async () => {
  try {
    entries.value = (await partnerApi.getReport(props.report.id)).dtr_entries ?? []
  } catch (e) {
    dtrError.value = errorMessage(e, 'Could not load the DTR for this week.')
  }
})
const lateCount = computed(() => entries.value?.filter((e) => e.late_entry).length ?? 0)

/** The month(s) this week falls in, for "Download DTR (PDF)". */
const months = computed(() => [
  ...new Set([props.report.period_start.slice(0, 7), props.report.period_end.slice(0, 7)]),
])
const downloading = ref<string | null>(null)
async function downloadDtr(month: string): Promise<void> {
  downloading.value = month
  error.value = null
  try {
    await partnerApi.downloadInternDtr(props.report.deployment_id, month)
  } catch (e) {
    error.value = errorMessage(e, 'Could not download the DTR.')
  } finally {
    downloading.value = null
  }
}
const emit = defineEmits<{ close: []; done: [message: string] }>()

const uid = useId()
const dialog = ref<HTMLElement | null>(null)
const noteField = ref<HTMLTextAreaElement | null>(null)

const canAct = computed(() => props.report.status === 'submitted')
const returning = ref(false)
const note = ref('')
const noteError = ref<string | undefined>()
const error = ref<string | null>(null)
const busy = ref(false)

const who = computed(() => props.report.intern?.name ?? 'the intern')

// Revision R2: warn first when this action would close the intern's deployment.
const impact = ref<CloseImpact | null>(null)
onMounted(async () => {
  if (!canAct.value) return
  try {
    impact.value = await partnerApi.reportCloseImpact(props.report.id)
  } catch {
    // The preview is advisory; signing still works.
  }
})
const closesOnSign = computed(() => impact.value?.would_close === true)
const closesOnReturn = computed(() => impact.value?.would_close_on_return === true)
const internName = computed(() => impact.value?.intern_name ?? who.value)

async function sign(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await partnerApi.signReport(props.report.id)
    emit(
      'done',
      closesOnSign.value
        ? `Countersigned week ${props.report.week_number}. ${internName.value}’s OJT is complete and closed.`
        : `Countersigned week ${props.report.week_number} for ${who.value}.`,
    )
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

async function startReturn(): Promise<void> {
  returning.value = true
  await nextTick()
  noteField.value?.focus()
}

async function sendReturn(): Promise<void> {
  noteError.value = undefined
  if (note.value.trim().length < 10) {
    noteError.value = 'Write at least 10 characters so the intern knows what to fix.'
    noteField.value?.focus()
    return
  }
  busy.value = true
  error.value = null
  try {
    await partnerApi.returnReport(props.report.id, note.value.trim())
    emit(
      'done',
      closesOnReturn.value
        ? `Returned week ${props.report.week_number}. ${internName.value}’s OJT is complete and closed.`
        : `Returned week ${props.report.week_number} to ${who.value} with your note.`,
    )
  } catch (e) {
    const fields = validationErrors(e)
    if (fields?.note) noteError.value = fields.note
    else error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}

useDialog(dialog, {
  onClose: () => {
    if (!busy.value) emit('close')
  },
})
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink/55 p-4">
      <div
        ref="dialog"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="`${uid}-title`"
        class="flex max-h-[calc(100vh-2rem)] w-full max-w-[640px] flex-col overflow-hidden rounded-xl bg-white shadow-2xl"
      >
        <header class="flex items-start justify-between gap-3 border-b border-ink/10 px-6 py-4">
          <div>
            <h2 :id="`${uid}-title`" class="font-serif text-xl font-semibold text-ink">
              {{ report.intern?.name ?? 'Intern' }} · week {{ report.week_number }}
            </h2>
            <p class="mt-0.5 font-mono text-xs text-ink/70">
              {{ formatPeriod(report.period_start, report.period_end) }}
              <template v-if="report.intern?.program"> · {{ report.intern.program }}</template>
            </p>
          </div>
          <div class="flex items-center gap-2">
            <ReportStatusPill :status="report.status" />
            <button
              type="button"
              aria-label="Close"
              class="grid size-9 place-items-center rounded-md text-2xl leading-none text-ink/70 hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-brand"
              @click="emit('close')"
            >
              <span aria-hidden="true">×</span>
            </button>
          </div>
        </header>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-5">
          <div
            v-if="error"
            role="alert"
            class="rounded-md border border-red-700/30 bg-red-50 px-3 py-2.5 text-sm text-red-800"
          >
            {{ error }}
          </div>
          <section aria-labelledby="dtr-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h3
                id="dtr-heading"
                class="font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase"
              >
                Daily Time Record · {{ formatHours(report.total_hours) }} h
              </h3>
              <div class="flex flex-wrap gap-2">
                <button
                  v-for="month in months"
                  :key="month"
                  type="button"
                  :disabled="downloading !== null"
                  class="rounded-md border border-brand/40 px-2.5 py-1 text-xs font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-60"
                  @click="downloadDtr(month)"
                >
                  {{ downloading === month ? 'Preparing…' : 'Download DTR (PDF)' }}
                  <span v-if="months.length > 1"> · {{ formatMonth(month) }}</span>
                  <span v-else class="sr-only"> for {{ formatMonth(month) }}</span>
                </button>
              </div>
            </div>
            <p v-if="dtrError" class="mt-2 text-sm text-red-700">{{ dtrError }}</p>
            <p v-else-if="entries === null" class="mt-2 text-sm text-ink/70">Loading DTR…</p>
            <template v-else>
              <p v-if="lateCount" class="mt-1 text-xs text-accent-ink">
                {{ lateCount }} {{ lateCount === 1 ? 'day was' : 'days were' }} logged more than 3
                days late.
              </p>
              <div class="mt-1">
                <DtrTable :entries="entries" :caption="`Week ${report.week_number} DTR`" />
              </div>
            </template>
          </section>
          <ReportNarrative :report="report" />
          <p
            v-if="report.return_note && report.status === 'returned'"
            class="rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink"
          >
            <span class="font-medium text-accent-ink">Your note:</span> {{ report.return_note }}
          </p>

          <div v-if="returning">
            <label :for="`${uid}-note`" class="block text-sm font-medium text-ink"
              >What should the intern fix?</label
            >
            <textarea
              :id="`${uid}-note`"
              ref="noteField"
              v-model="note"
              rows="3"
              maxlength="500"
              required
              :aria-invalid="noteError ? 'true' : undefined"
              :aria-describedby="`${uid}-note-count`"
              class="mt-1.5 block w-full rounded-md border px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-0"
              :class="
                noteError
                  ? 'border-red-700 focus-visible:outline-red-700'
                  : 'border-ink/25 focus-visible:border-brand focus-visible:outline-brand'
              "
            />
            <div class="mt-1 flex justify-between gap-3 text-xs">
              <p class="text-red-700">{{ noteError }}</p>
              <p :id="`${uid}-note-count`" class="shrink-0 font-mono text-ink/70">
                {{ note.trim().length }}/500<span class="sr-only"> characters, minimum 10</span>
              </p>
            </div>
          </div>
        </div>

        <p
          v-if="canAct && (returning ? closesOnReturn : closesOnSign)"
          class="mx-6 mb-3 rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink"
        >
          <template v-if="returning"
            >Returning this report closes {{ internName }}’s OJT: every other requirement is already
            met. Their records will no longer be available in your account.</template
          >
          <template v-else
            >Signing this report completes {{ internName }}’s OJT requirements. Their records will
            no longer be available in your account.</template
          >
        </p>
        <footer
          class="flex flex-wrap justify-end gap-3 border-t border-ink/10 bg-canvas/60 px-6 py-4"
        >
          <button
            type="button"
            :disabled="busy"
            class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="returning ? (returning = false) : emit('close')"
          >
            {{ returning ? 'Cancel' : 'Close' }}
          </button>
          <template v-if="canAct">
            <button
              v-if="returning"
              type="button"
              :disabled="busy"
              class="h-11 rounded-md border border-accent-ink px-4 text-sm font-medium text-accent-ink hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
              @click="sendReturn"
            >
              {{ busy ? 'Returning…' : closesOnReturn ? 'Return and close' : 'Return to intern' }}
            </button>
            <template v-else>
              <button
                type="button"
                :disabled="busy"
                class="h-11 rounded-md border border-ink/25 px-4 text-sm font-medium text-ink hover:border-accent-ink hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                @click="startReturn"
              >
                Return
              </button>
              <button
                type="button"
                :disabled="busy"
                class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
                @click="sign"
              >
                {{ busy ? 'Signing…' : closesOnSign ? 'Countersign and close' : 'Countersign' }}
              </button>
            </template>
          </template>
        </footer>
      </div>
    </div>
  </Teleport>
</template>
