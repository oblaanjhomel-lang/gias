<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import * as api from '@/api/assessments'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import TraitBars from '@/components/assessments/TraitBars.vue'
import { errorMessage } from '@/lib/apiErrors'
import { formatDate } from '@/lib/format'
import { useAssessmentsStore } from '@/stores/assessments'
import {
  LEVEL_LABELS,
  LIKERT_LABELS,
  TRAIT_LABELS,
  type AssessmentKind,
  type AttemptReview,
  type ResultRow,
  type SkillResult,
  type TraitResult,
} from '@/types/assessments'

/** Results per student; review an attempt (answers visible to coordinators) or reset it. */
const store = useAssessmentsStore()

const kind = ref<AssessmentKind>('skills')
const notAssessedOnly = ref(false)
const review = ref<AttemptReview | null>(null)
const reviewHeading = ref<HTMLElement | null>(null)
const loadingReview = ref(false)
const resetting = ref<ResultRow | null>(null)
const resetBusy = ref(false)
const resetError = ref<string | null>(null)

watch(
  kind,
  (k) => {
    review.value = null
    store.loadResults(k)
  },
  { immediate: true },
)

const STATUS_LABELS: Record<ResultRow['status'], string> = {
  not_started: 'Not started',
  in_progress: 'In progress',
  submitted: 'Submitted',
  voided: 'Voided',
}

const rows = computed(() =>
  notAssessedOnly.value ? store.results.filter((r) => r.status !== 'submitted') : store.results,
)

function skillResults(row: ResultRow): SkillResult[] {
  return kind.value === 'skills' && row.status === 'submitted'
    ? ((row.attempt?.results ?? []) as SkillResult[])
    : []
}

function traitResults(row: ResultRow): TraitResult[] | null {
  return kind.value === 'personality' && row.status === 'submitted'
    ? ((row.attempt?.results ?? []) as TraitResult[])
    : null
}

async function view(row: ResultRow): Promise<void> {
  if (!row.attempt) return
  loadingReview.value = true
  try {
    review.value = await api.reviewAttempt(row.attempt.id)
    await nextTick()
    reviewHeading.value?.focus()
  } catch (e) {
    store.fail(e)
  } finally {
    loadingReview.value = false
  }
}

async function confirmReset(reason: string): Promise<void> {
  const attemptId = resetting.value?.attempt?.id
  if (!attemptId) return
  resetBusy.value = true
  resetError.value = null
  try {
    await api.resetAttempt(attemptId, reason)
    store.say(`Attempt reset. ${resetting.value?.student.name} can start again and was notified.`)
    resetting.value = null
    review.value = null
    await store.loadResults(kind.value)
  } catch (e) {
    resetError.value = errorMessage(e)
  } finally {
    resetBusy.value = false
  }
}

const smallButton =
  'rounded px-2 py-1 text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand'
</script>

<template>
  <div class="space-y-5">
    <section
      aria-labelledby="results-title"
      class="rounded-[9px] border border-ink/10 bg-white p-5"
    >
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="results-title" class="font-serif text-lg font-semibold text-ink">Results</h2>
        <div class="flex flex-wrap items-center gap-4">
          <fieldset class="flex gap-1">
            <legend class="sr-only">Test</legend>
            <label
              v-for="k in ['skills', 'personality'] as const"
              :key="k"
              class="cursor-pointer rounded-md border px-3 py-1.5 text-sm has-[:checked]:border-brand has-[:checked]:bg-brand has-[:checked]:text-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand"
            >
              <input v-model="kind" type="radio" name="results-kind" :value="k" class="sr-only" />
              {{ k === 'skills' ? 'Skills test' : 'Personality' }}
            </label>
          </fieldset>
          <label class="flex items-center gap-2 text-sm text-ink">
            <input
              v-model="notAssessedOnly"
              type="checkbox"
              class="h-4 w-4 accent-brand focus-visible:outline-2 focus-visible:outline-brand"
            />
            Not yet assessed
          </label>
        </div>
      </div>

      <p v-if="store.loadingResults" class="mt-4 text-sm text-ink/70">Loading…</p>
      <div v-else class="mt-4 overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            {{
              kind === 'skills' ? 'Skills test' : 'Personality questionnaire'
            }}
            results by student
          </caption>
          <thead class="font-mono text-[10.5px] tracking-[0.06em] text-ink/70 uppercase">
            <tr class="border-b border-ink/10">
              <th scope="col" class="py-2 pr-3 font-medium">Student</th>
              <th scope="col" class="py-2 pr-3 font-medium">Status</th>
              <th scope="col" class="py-2 pr-3 font-medium">Submitted</th>
              <th v-if="kind === 'skills'" scope="col" class="py-2 pr-3 font-medium">Score</th>
              <th scope="col" class="py-2 pr-3 font-medium">
                {{ kind === 'skills' ? 'Levels' : 'Traits' }}
              </th>
              <th scope="col" class="py-2 text-right font-medium">
                <span class="sr-only">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-ink/10 align-top">
            <tr v-if="!rows.length">
              <td colspan="6" class="py-4 text-sm text-ink/70">No students to show.</td>
            </tr>
            <tr v-for="row in rows" :key="row.student.id">
              <th scope="row" class="py-2.5 pr-3 font-normal">
                <span class="block font-medium text-ink">{{ row.student.name }}</span>
                <span v-if="row.attempt?.version" class="font-mono text-xs text-ink/60"
                  >version {{ row.attempt.version }}</span
                >
              </th>
              <td class="py-2.5 pr-3">
                <span
                  class="rounded-full px-2 py-0.5 text-xs font-medium"
                  :class="{
                    'bg-brand/10 text-brand': row.status === 'submitted',
                    'bg-accent/20 text-accent-ink': row.status === 'in_progress',
                    'bg-ink/10 text-ink/75': row.status === 'not_started',
                    'bg-red-50 text-red-800': row.status === 'voided',
                  }"
                  >{{ STATUS_LABELS[row.status] }}</span
                >
                <span v-if="row.attempt?.auto_submitted" class="mt-1 block text-xs text-ink/60"
                  >auto-submitted</span
                >
              </td>
              <td class="py-2.5 pr-3 text-xs text-ink/75">
                {{ row.attempt?.submitted_at ? formatDate(row.attempt.submitted_at) : '—' }}
              </td>
              <td v-if="kind === 'skills'" class="py-2.5 pr-3 font-mono text-xs">
                {{
                  row.status === 'submitted' && row.attempt?.score_percent != null
                    ? `${Math.round(row.attempt.score_percent)}%`
                    : '—'
                }}
              </td>
              <td class="py-2.5 pr-3">
                <ul v-if="kind === 'skills'" class="flex max-w-md flex-wrap gap-1">
                  <li
                    v-for="s in skillResults(row)"
                    :key="s.skill_id"
                    class="rounded bg-ink/5 px-1.5 py-0.5 text-xs text-ink"
                  >
                    {{ s.name }} · {{ LEVEL_LABELS[s.level] }}
                  </li>
                </ul>
                <div v-else-if="traitResults(row)" class="w-56">
                  <TraitBars :results="traitResults(row)" compact />
                </div>
              </td>
              <td class="py-2.5 text-right whitespace-nowrap">
                <button
                  v-if="row.attempt"
                  type="button"
                  :class="[smallButton, 'text-brand hover:bg-brand/5']"
                  :aria-label="`View ${row.student.name}’s attempt`"
                  @click="view(row)"
                >
                  View
                </button>
                <button
                  v-if="row.attempt && row.status !== 'voided'"
                  type="button"
                  :class="[
                    smallButton,
                    'text-red-700 hover:bg-red-50 focus-visible:outline-red-700',
                  ]"
                  :aria-label="`Reset ${row.student.name}’s attempt`"
                  @click="resetting = row"
                >
                  Reset attempt
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Review panel -->
    <p v-if="loadingReview" class="text-sm text-ink/70" role="status">Loading the attempt…</p>
    <section
      v-if="review"
      aria-labelledby="review-title"
      class="rounded-[9px] border border-ink/10 bg-white p-5"
    >
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2
            id="review-title"
            ref="reviewHeading"
            tabindex="-1"
            class="font-serif text-lg font-semibold text-ink focus:outline-none"
          >
            {{ review.student.name }} ·
            {{ review.kind === 'skills' ? 'Skills test' : 'Personality' }}, version
            {{ review.version }}
          </h2>
          <p class="text-xs text-ink/70">
            {{ STATUS_LABELS[review.status] }}
            <template v-if="review.submitted_at">
              · submitted {{ formatDate(review.submitted_at) }}</template
            >
            <template v-if="review.auto_submitted"> (automatically, time ran out)</template>
            <template v-if="review.score_percent != null">
              · score {{ Math.round(review.score_percent) }}%</template
            >
          </p>
          <p v-if="review.voided" class="mt-1 text-sm text-red-800">
            Reset by {{ review.voided.by }}: “{{ review.voided.reason }}”
          </p>
        </div>
        <button
          type="button"
          :class="[smallButton, 'text-ink hover:bg-ink/5']"
          @click="review = null"
        >
          Close
        </button>
      </div>

      <div v-if="review.kind === 'skills' && review.results" class="mt-4">
        <h3 class="text-sm font-semibold text-ink">Per skill</h3>
        <table class="mt-2 w-full max-w-lg text-left text-sm">
          <caption class="sr-only">
            Per-skill results
          </caption>
          <thead class="text-xs text-ink/70">
            <tr>
              <th scope="col" class="py-1 font-medium">Skill</th>
              <th scope="col" class="py-1 font-medium">Correct</th>
              <th scope="col" class="py-1 font-medium">%</th>
              <th scope="col" class="py-1 font-medium">Level</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-ink/10">
            <tr v-for="s in review.results as SkillResult[]" :key="s.skill_id">
              <th scope="row" class="py-1 font-normal text-ink">{{ s.name }}</th>
              <td class="py-1 font-mono text-xs">{{ s.correct }}/{{ s.total }}</td>
              <td class="py-1 font-mono text-xs">{{ Math.round(s.percent) }}</td>
              <td class="py-1 text-xs">{{ LEVEL_LABELS[s.level] }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="review.kind === 'personality' && review.results" class="mt-4 max-w-md">
        <TraitBars :results="review.results as TraitResult[]" />
      </div>

      <h3 class="mt-5 text-sm font-semibold text-ink">
        Answers (in the order the student saw them)
      </h3>
      <ol class="mt-2 divide-y divide-ink/10">
        <li v-for="item in review.items" :key="item.id" class="py-2.5 text-sm">
          <p class="text-ink">
            <span class="font-mono text-xs text-ink/60">{{ item.number }}.</span> {{ item.prompt }}
            <span class="ml-1 text-xs text-ink/60"
              >({{ item.skill ?? (item.trait ? TRAIT_LABELS[item.trait] : '')
              }}{{ item.reverse_keyed ? ', reverse' : '' }})</span
            >
          </p>
          <p v-if="review.kind === 'skills'" class="mt-1 text-xs">
            <span :class="item.is_correct ? 'font-medium text-brand' : 'font-medium text-red-700'">
              {{
                item.chosen_option_id === null
                  ? '✗ Not answered'
                  : item.is_correct
                    ? '✓ Correct'
                    : '✗ Wrong'
              }}
            </span>
            <template v-if="item.chosen_option_id !== null">
              · Answer: {{ item.options.find((o) => o.id === item.chosen_option_id)?.label }}
            </template>
            <template v-if="!item.is_correct">
              · Correct: {{ item.options.find((o) => o.is_correct)?.label }}
            </template>
          </p>
          <p v-else class="mt-1 text-xs text-ink/75">
            {{ item.likert ? LIKERT_LABELS[item.likert - 1] : 'Not answered' }}
          </p>
        </li>
      </ol>
    </section>

    <ConfirmDialog
      v-if="resetting"
      :title="`Reset ${resetting.student.name}’s attempt?`"
      message="The attempt is voided and its skill levels are removed. The student can then take the CURRENT published version again and is notified with your reason."
      confirm-label="Reset attempt"
      note-label="Reason (the student will see it)"
      :note-min="10"
      :note-max="500"
      :busy="resetBusy"
      :error="resetError"
      @cancel="resetting = null"
      @confirm="confirmReset"
    />
  </div>
</template>
