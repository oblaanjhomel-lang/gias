<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { formatDate } from '@/lib/format'
import { useStudentAssessmentsStore } from '@/stores/studentAssessments'
import {
  TRAITS,
  TRAIT_LABELS,
  type AssessmentKind,
  type StudentAssessmentOverview,
} from '@/types/assessments'

/** /student/assessments: the two tests, with a rules screen (skills) or consent (personality). */
const store = useStudentAssessmentsStore()
const router = useRouter()

const screen = ref<AssessmentKind | null>(null)
const consent = ref(false)
const consentError = ref<string | null>(null)
const starting = ref(false)
const screenHeading = ref<HTMLElement | null>(null)

onMounted(() => store.loadOverview())

const cards = computed(() =>
  store.overview ? (['skills', 'personality'] as const).map((kind) => store.overview![kind]) : [],
)

function statusText(card: StudentAssessmentOverview): string {
  if (!card.available && !card.attempt) return 'Not available yet'
  if (!card.attempt) return 'Not started'
  if (card.attempt.status === 'in_progress') return 'In progress'
  return `Submitted on ${card.attempt.submitted_at ? formatDate(card.attempt.submitted_at) : '—'}`
}

async function open(card: StudentAssessmentOverview): Promise<void> {
  if (card.attempt?.status === 'in_progress') {
    await router.push({ name: 'student-attempt', params: { attemptId: card.attempt.id } })
  } else if (card.attempt?.status === 'submitted') {
    await router.push({ name: 'student-assessment-results' })
  } else {
    screen.value = card.kind
    consent.value = false
    consentError.value = null
    await nextTick()
    screenHeading.value?.focus()
  }
}

async function begin(): Promise<void> {
  if (!screen.value) return
  if (screen.value === 'personality' && !consent.value) {
    consentError.value = 'Tick “I understand and agree” to start.'
    document.getElementById('consent')?.focus()
    return
  }
  starting.value = true
  const id = await store.start(screen.value, consent.value)
  starting.value = false
  if (id) await router.push({ name: 'student-attempt', params: { attemptId: id } })
}

const current = computed(() => (screen.value ? store.overview?.[screen.value] : null))
const primary =
  'h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">Assessments</h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        Your skill levels come from your program’s skills assessment. The personality questionnaire
        is for information only.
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
      v-if="store.overview && !store.ready && !screen"
      class="rounded-md border border-accent/50 bg-accent/10 px-4 py-3 text-sm text-ink"
    >
      <strong class="font-semibold">Complete both to be considered for placement.</strong> Your OJT
      Coordinator can only place you after you submit the skills assessment and the personality
      questionnaire.
    </p>

    <p v-if="store.loading && !store.overview" class="text-sm text-ink/70">Loading…</p>

    <!-- Rules (skills) / consent (personality) -->
    <section
      v-if="screen && current?.assessment"
      aria-labelledby="screen-title"
      class="max-w-2xl rounded-[9px] border border-ink/10 bg-white p-6"
    >
      <h2
        id="screen-title"
        ref="screenHeading"
        tabindex="-1"
        class="font-serif text-xl font-semibold text-ink focus:outline-none"
      >
        {{ current.assessment.title }}
      </h2>
      <p v-if="current.assessment.instructions" class="mt-2 text-sm text-ink/80">
        {{ current.assessment.instructions }}
      </p>

      <template v-if="screen === 'skills'">
        <h3 class="mt-4 text-sm font-semibold text-ink">Before you start</h3>
        <ul class="mt-2 list-disc space-y-1.5 pl-5 text-sm text-ink/85">
          <li><strong>One attempt only.</strong> You can’t retake the test once you submit it.</li>
          <li>{{ current.assessment.item_count }} multiple-choice questions.</li>
          <li v-if="current.assessment.time_limit_minutes">
            <strong>Time limit: {{ current.assessment.time_limit_minutes }} minutes.</strong> The
            timer keeps running even if you close the page. When time is up, your saved answers are
            submitted automatically.
          </li>
          <li v-else>There is no time limit.</li>
          <li>Each answer is saved as soon as you choose it, so you can come back and continue.</li>
          <li>You won’t see the correct answers, only your level in each skill.</li>
        </ul>
      </template>

      <template v-else>
        <h3 class="mt-4 text-sm font-semibold text-ink">What you should know</h3>
        <ul class="mt-2 list-disc space-y-1.5 pl-5 text-sm text-ink/85">
          <li>
            It describes five traits:
            {{ TRAITS.map((t) => TRAIT_LABELS[t].toLowerCase()).join(', ') }}. There are no right or
            wrong answers.
          </li>
          <li>
            <strong>It is for information only.</strong> It doesn’t affect your placement score.
          </li>
          <li>
            <strong>Who can see your results:</strong> you, your OJT Coordinator and the GIAS Admin.
            Industry Partners never see them.
          </li>
          <li>
            Your answers are personal information, processed under the Data Privacy Act of 2012
            (Republic Act No. 10173) for your OJT placement only.
          </li>
          <li>One attempt, no time limit. Your answers are saved as you go.</li>
        </ul>
        <div class="mt-4 flex items-start gap-2">
          <input
            id="consent"
            v-model="consent"
            type="checkbox"
            required
            :aria-invalid="consentError ? 'true' : undefined"
            :aria-describedby="consentError ? 'consent-error' : undefined"
            class="mt-0.5 h-4 w-4 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @change="consentError = null"
          />
          <label for="consent" class="text-sm font-medium text-ink">I understand and agree</label>
        </div>
        <p v-if="consentError" id="consent-error" class="mt-1 text-sm text-red-700">
          {{ consentError }}
        </p>
      </template>

      <div class="mt-6 flex flex-wrap gap-3">
        <button
          type="button"
          :class="primary"
          :disabled="starting"
          :aria-busy="starting"
          @click="begin"
        >
          {{ starting ? 'Starting…' : 'Start' }}
        </button>
        <button
          type="button"
          class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          @click="screen = null"
        >
          Back
        </button>
      </div>
    </section>

    <!-- The two cards -->
    <div v-else-if="store.overview" class="grid gap-5 md:grid-cols-2">
      <section
        v-for="card in cards"
        :key="card.kind"
        :aria-labelledby="`${card.kind}-title`"
        class="flex flex-col rounded-[9px] border border-ink/10 bg-white p-5"
      >
        <h2 :id="`${card.kind}-title`" class="font-serif text-lg font-semibold text-ink">
          {{ card.kind === 'skills' ? 'Skills assessment' : 'Personality questionnaire' }}
        </h2>
        <p class="mt-1 text-sm text-ink/70">
          {{
            card.kind === 'skills'
              ? 'Multiple-choice questions on your program’s skills. Your level in each skill comes from your score.'
              : 'Statements about how you usually act. For information only.'
          }}
        </p>
        <p class="mt-3 text-sm">
          <span class="font-medium text-ink">Status:</span>
          <span
            :class="
              card.attempt?.status === 'submitted'
                ? 'text-brand'
                : card.attempt
                  ? 'text-accent-ink'
                  : 'text-ink/75'
            "
          >
            {{ statusText(card) }}
          </span>
        </p>
        <p v-if="card.attempt?.status === 'in_progress'" class="text-xs text-ink/70">
          {{ card.attempt.answered }} of {{ card.attempt.total }} answered
        </p>
        <div class="mt-auto pt-4">
          <button
            v-if="card.available || card.attempt"
            type="button"
            :class="primary"
            @click="open(card)"
          >
            {{
              !card.attempt
                ? 'Start'
                : card.attempt.status === 'in_progress'
                  ? 'Resume'
                  : 'View results'
            }}
          </button>
          <p v-else class="text-sm text-ink/70">Your OJT Coordinator hasn’t published it yet.</p>
        </div>
      </section>
    </div>

    <p
      v-if="
        store.overview &&
        (store.overview.skills.attempt?.status === 'submitted' ||
          store.overview.personality.attempt?.status === 'submitted') &&
        !screen
      "
    >
      <RouterLink
        :to="{ name: 'student-assessment-results' }"
        class="text-sm font-medium text-brand underline underline-offset-2 hover:text-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >See all my results</RouterLink
      >
    </p>
  </div>
</template>
