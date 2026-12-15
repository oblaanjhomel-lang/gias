<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import * as studentApi from '@/api/studentDeployment'
import DtrTable from '@/components/monitoring/DtrTable.vue'
import ReportNarrative from '@/components/monitoring/ReportNarrative.vue'
import ReportStatusPill from '@/components/monitoring/ReportStatusPill.vue'
import { useDialog } from '@/composables/useDialog'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { formatHours, formatPeriod } from '@/lib/format'
import type { DtrEntry, ReportWeek, WeeklyReport } from '@/types/monitoring'

/**
 * New / edit / view a weekly report (640px dialog). Revision R5: the hours come from the week's
 * Daily Time Record, shown read-only here with its total and an "Edit DTR" link; the student
 * writes the tasks and learnings. The server computes the period dates and the total; the week
 * select only offers weeks that have started.
 */
const props = defineProps<{
  weeks: ReportWeek[]
  report: WeeklyReport | null
  defaultWeek: number | null
  /** The deployment is no longer active: view only. */
  locked?: boolean
}>()
const emit = defineEmits<{ close: []; saved: [message: string]; editDtr: [week: number] }>()

const uid = useId()
const dialog = ref<HTMLElement | null>(null)

const editable = computed(
  () =>
    !props.locked && (props.report === null || ['draft', 'returned'].includes(props.report.status)),
)

const week = ref<number>(
  props.report?.week_number ?? props.defaultWeek ?? props.weeks[0]?.week_number ?? 1,
)
const tasks = ref(props.report?.tasks ?? '')
const learnings = ref(props.report?.learnings ?? '')

const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)
const saving = ref(false)
const confirming = ref(false)
const confirmButton = ref<HTMLButtonElement | null>(null)

/** Weeks offered in the select: started weeks with no report yet, or this report's week. */
const selectableWeeks = computed(() =>
  props.weeks.filter((w) => w.report_id === null || w.week_number === props.report?.week_number),
)

const period = computed(() => {
  if (props.report) return { start: props.report.period_start, end: props.report.period_end }
  const w = props.weeks.find((x) => x.week_number === week.value)
  return w ? { start: w.period_start, end: w.period_end } : null
})

// The week's DTR (read-only here)
const entries = ref<DtrEntry[] | null>(null)
const dtrTotal = ref(0)
const dtrError = ref<string | null>(null)
watch(
  week,
  async (n) => {
    entries.value = null
    dtrError.value = null
    try {
      const result = await studentApi.getDtrWeek(n)
      if (week.value !== n) return
      entries.value = result.entries
      dtrTotal.value = result.meta.report?.total_hours ?? 0
    } catch (e) {
      dtrError.value = errorMessage(e, 'Could not load this week’s DTR.')
    }
  },
  { immediate: true },
)
const hasEntries = computed(() => (entries.value?.length ?? 0) > 0)

function payload() {
  return {
    tasks: tasks.value.trim(),
    learnings: learnings.value.trim() || null,
  }
}

async function save(): Promise<WeeklyReport | null> {
  errors.value = {}
  formError.value = null
  try {
    return props.report
      ? await studentApi.updateReport(props.report.id, payload())
      : await studentApi.saveDraft(week.value, payload())
  } catch (e) {
    const fields = validationErrors(e)
    if (fields) {
      errors.value = fields
      formError.value = fields.status ?? fields.deployment ?? fields.dtr ?? null
      confirming.value = false
    } else {
      formError.value = errorMessage(e)
    }
    return null
  }
}

async function saveDraft(): Promise<void> {
  saving.value = true
  const saved = await save()
  saving.value = false
  if (saved)
    emit(
      'saved',
      `Saved week ${saved.week_number} as a ${saved.status === 'returned' ? 'returned report' : 'draft'}.`,
    )
}

async function askSubmit(): Promise<void> {
  confirming.value = true
  await nextTick()
  confirmButton.value?.focus()
}

async function submit(): Promise<void> {
  saving.value = true
  const saved = await save()
  if (saved) {
    try {
      await studentApi.submitReport(saved.id)
      emit('saved', `Week ${saved.week_number} was submitted for your supervisor’s signature.`)
    } catch (e) {
      const fields = validationErrors(e)
      formError.value = fields?.dtr ?? fields?.tasks ?? errorMessage(e)
      confirming.value = false
    }
  }
  saving.value = false
}

useDialog(dialog, {
  onClose: () => {
    if (!saving.value) emit('close')
  },
})

const fieldError = (key: string) => errors.value[key]
const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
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
              {{ report ? `Week ${report.week_number} report` : 'New weekly report' }}
            </h2>
            <p v-if="period" class="mt-0.5 font-mono text-xs text-ink/70">
              Week {{ week }} · {{ formatPeriod(period.start, period.end) }}
            </p>
          </div>
          <div class="flex items-center gap-2">
            <ReportStatusPill v-if="report" :status="report.status" />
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

        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">
          <div
            v-if="formError"
            role="alert"
            class="rounded-md border border-red-700/30 bg-red-50 px-3 py-2.5 text-sm text-red-800"
          >
            {{ formError }}
          </div>
          <div
            v-if="report?.return_note"
            class="rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink"
          >
            <p :class="label">Returned by your supervisor</p>
            <p class="mt-0.5">{{ report.return_note }}</p>
          </div>

          <div v-if="!report && editable">
            <label :for="`${uid}-week`" class="block text-sm font-medium text-ink">Week</label>
            <select
              :id="`${uid}-week`"
              v-model.number="week"
              :aria-invalid="fieldError('week_number') ? 'true' : undefined"
              class="mt-1.5 block h-11 w-full rounded-md border border-ink/25 bg-white px-3 text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
            >
              <option v-for="w in selectableWeeks" :key="w.week_number" :value="w.week_number">
                Week {{ w.week_number }} · {{ formatPeriod(w.period_start, w.period_end) }}
              </option>
            </select>
            <p v-if="fieldError('week_number')" class="mt-1.5 text-sm text-red-700">
              {{ fieldError('week_number') }}
            </p>
          </div>

          <!-- Revision R5: the week's DTR, read-only; its total is the report's hours -->
          <section :aria-labelledby="`${uid}-dtr`">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h3 :id="`${uid}-dtr`" :class="label">
                Daily Time Record · {{ formatHours(dtrTotal) }} h
              </h3>
              <button
                v-if="editable"
                type="button"
                class="rounded px-2 py-1 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand"
                @click="emit('editDtr', week)"
              >
                Edit DTR
              </button>
            </div>
            <p v-if="dtrError" class="mt-1 text-sm text-red-700">{{ dtrError }}</p>
            <p v-else-if="entries === null" class="mt-1 text-sm text-ink/70">Loading DTR…</p>
            <div v-else class="mt-1">
              <DtrTable
                :entries="entries"
                :caption="`Week ${week} DTR`"
                empty-text="No days logged for this week yet."
              />
            </div>
          </section>

          <!-- Read-only (submitted / signed) -->
          <ReportNarrative v-if="report && !editable" :report="report" />

          <template v-else>
            <div>
              <label :for="`${uid}-tasks`" class="block text-sm font-medium text-ink">Tasks</label>
              <textarea
                :id="`${uid}-tasks`"
                v-model="tasks"
                rows="5"
                maxlength="2000"
                required
                :aria-invalid="fieldError('tasks') ? 'true' : undefined"
                :aria-describedby="`${uid}-tasks-count`"
                class="mt-1.5 block w-full rounded-md border px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-0"
                :class="
                  fieldError('tasks')
                    ? 'border-red-700 focus-visible:outline-red-700'
                    : 'border-ink/25 focus-visible:border-brand focus-visible:outline-brand'
                "
              />
              <div class="mt-1 flex justify-between gap-3 text-xs">
                <p class="text-red-700">{{ fieldError('tasks') }}</p>
                <p :id="`${uid}-tasks-count`" class="shrink-0 font-mono text-ink/70">
                  {{ tasks.trim().length }}/2000<span class="sr-only"> characters, minimum 20</span>
                </p>
              </div>
            </div>

            <div>
              <label :for="`${uid}-learnings`" class="block text-sm font-medium text-ink"
                >Learnings (optional)</label
              >
              <textarea
                :id="`${uid}-learnings`"
                v-model="learnings"
                rows="3"
                maxlength="2000"
                class="mt-1.5 block w-full rounded-md border border-ink/25 px-3 py-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
              />
              <p v-if="fieldError('learnings')" class="mt-1 text-xs text-red-700">
                {{ fieldError('learnings') }}
              </p>
            </div>
          </template>
        </div>

        <footer class="border-t border-ink/10 bg-canvas/60 px-6 py-4">
          <div
            v-if="confirming"
            role="alertdialog"
            :aria-labelledby="`${uid}-confirm`"
            class="flex flex-wrap items-center justify-end gap-3"
          >
            <p :id="`${uid}-confirm`" class="mr-auto text-sm text-ink">
              Your supervisor will review it. You can’t edit it unless it’s returned.
            </p>
            <button
              type="button"
              :disabled="saving"
              class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              @click="confirming = false"
            >
              Cancel
            </button>
            <button
              ref="confirmButton"
              type="button"
              :disabled="saving"
              class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
              @click="submit"
            >
              {{ saving ? 'Submitting…' : 'Yes, submit' }}
            </button>
          </div>
          <div v-else class="flex flex-wrap justify-end gap-3">
            <button
              type="button"
              class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              @click="emit('close')"
            >
              {{ editable ? 'Cancel' : 'Close' }}
            </button>
            <template v-if="editable">
              <button
                type="button"
                :disabled="saving"
                class="h-11 rounded-md border border-brand px-4 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
                @click="saveDraft"
              >
                {{ saving ? 'Saving…' : 'Save draft' }}
              </button>
              <button
                type="button"
                :disabled="saving || !hasEntries"
                :aria-describedby="!hasEntries ? `${uid}-needs-dtr` : undefined"
                class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
                @click="askSubmit"
              >
                Submit for signature
              </button>
              <p
                v-if="entries !== null && !hasEntries"
                :id="`${uid}-needs-dtr`"
                class="basis-full text-right text-xs text-ink/75"
              >
                Add at least one DTR entry for this week to submit it.
              </p>
            </template>
          </div>
        </footer>
      </div>
    </div>
  </Teleport>
</template>
