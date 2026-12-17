<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { formatDate } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useStudentAssessmentsStore } from '@/stores/studentAssessments'

/** /student/assessments: the program's skills assessment, with a rules screen before starting. */
const store = useStudentAssessmentsStore()
const router = useRouter()

const showRules = ref(false)
const starting = ref(false)
const rulesHeading = ref<HTMLElement | null>(null)

onMounted(() => store.loadOverview())

const overview = computed(() => store.overview)
const auth = useAuthStore()
const byPreference = computed(() => auth.user?.program?.placement_method === 'student_preference')

const statusText = computed(() => {
  const o = overview.value
  if (!o) return ''
  if (!o.required && !o.attempt) return 'Not needed'
  if (!o.available && !o.attempt) return 'Not available yet'
  if (!o.attempt) return 'Not started'
  if (o.attempt.status === 'in_progress') return 'In progress'
  return `Submitted on ${o.attempt.submitted_at ? formatDate(o.attempt.submitted_at) : '—'}`
})

async function open(): Promise<void> {
  const attempt = overview.value?.attempt
  if (attempt?.status === 'in_progress') {
    await router.push({ name: 'student-attempt', params: { attemptId: attempt.id } })
  } else if (attempt?.status === 'submitted') {
    await router.push({ name: 'student-assessment-results' })
  } else {
    showRules.value = true
    await nextTick()
    rulesHeading.value?.focus()
  }
}

async function begin(): Promise<void> {
  starting.value = true
  const id = await store.start()
  starting.value = false
  if (id) await router.push({ name: 'student-attempt', params: { attemptId: id } })
}

const primary =
  'h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">Assessments</h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        Your skill levels come from your program’s skills assessment.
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
      v-if="overview && !store.ready && !showRules"
      class="rounded-md border border-accent/50 bg-accent/10 px-4 py-3 text-sm text-ink"
    >
      <strong class="font-semibold"
        >Complete the skills assessment to be considered for placement.</strong
      >
      Your OJT Coordinator can only place you after you submit it.
    </p>

    <p
      v-if="overview && !overview.required"
      class="max-w-xl rounded-md border border-brand/30 bg-brand/5 px-4 py-3 text-sm text-ink"
      data-testid="assessment-not-required"
    >
      <strong class="font-semibold">No skills test for you.</strong>
      <template v-if="byPreference">
        Your program places students by their own choices: rank up to 3 Industry Partners on
        <RouterLink to="/student/choices" class="font-medium text-brand underline"
          >My partner choices</RouterLink
        >, and your OJT Coordinator places you with your highest choice that has an open slot.
      </template>
      <template v-else>
        Your program places students by random draw: GIAS assigns you to the nearest Industry
        Partner with an open slot, and your OJT Coordinator confirms it.
      </template>
    </p>

    <p v-if="store.loading && !overview" class="text-sm text-ink/70">Loading…</p>

    <!-- Rules screen -->
    <section
      v-if="showRules && overview?.assessment"
      aria-labelledby="rules-title"
      class="max-w-2xl rounded-[9px] border border-ink/10 bg-white p-6"
    >
      <h2
        id="rules-title"
        ref="rulesHeading"
        tabindex="-1"
        class="font-serif text-xl font-semibold text-ink focus:outline-none"
      >
        {{ overview.assessment.title }}
      </h2>
      <p v-if="overview.assessment.instructions" class="mt-2 text-sm text-ink/80">
        {{ overview.assessment.instructions }}
      </p>

      <h3 class="mt-4 text-sm font-semibold text-ink">Before you start</h3>
      <ul class="mt-2 list-disc space-y-1.5 pl-5 text-sm text-ink/85">
        <li><strong>One attempt only.</strong> You can’t retake the test once you submit it.</li>
        <li>{{ overview.assessment.item_count }} multiple-choice questions.</li>
        <li v-if="overview.assessment.time_limit_minutes">
          <strong>Time limit: {{ overview.assessment.time_limit_minutes }} minutes.</strong> The
          timer keeps running even if you close the page. When time is up, your saved answers are
          submitted automatically.
        </li>
        <li v-else>There is no time limit.</li>
        <li>Each answer is saved as soon as you choose it, so you can come back and continue.</li>
        <li>Unanswered questions count as wrong.</li>
        <li>You won’t see the correct answers, only your level in each skill.</li>
      </ul>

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
          @click="showRules = false"
        >
          Back
        </button>
      </div>
    </section>

    <!-- The card -->
    <section
      v-else-if="overview"
      aria-labelledby="skills-title"
      class="flex max-w-xl flex-col rounded-[9px] border border-ink/10 bg-white p-5"
    >
      <h2 id="skills-title" class="font-serif text-lg font-semibold text-ink">Skills assessment</h2>
      <p class="mt-1 text-sm text-ink/70">
        Multiple-choice questions on your program’s skills. Your level in each skill comes from your
        score.
      </p>
      <p class="mt-3 text-sm">
        <span class="font-medium text-ink">Status:</span>{{ ' ' }}
        <span
          :class="
            overview.attempt?.status === 'submitted'
              ? 'text-brand'
              : overview.attempt
                ? 'text-accent-ink'
                : 'text-ink/75'
          "
        >
          {{ statusText }}
        </span>
      </p>
      <p v-if="overview.attempt?.status === 'in_progress'" class="text-xs text-ink/70">
        {{ overview.attempt.answered }} of {{ overview.attempt.total }} answered
      </p>
      <div class="mt-auto pt-4">
        <button
          v-if="overview.available || overview.attempt"
          type="button"
          :class="primary"
          @click="open"
        >
          {{
            !overview.attempt
              ? 'Start'
              : overview.attempt.status === 'in_progress'
                ? 'Resume'
                : 'View results'
          }}
        </button>
        <p v-else-if="overview.required" class="text-sm text-ink/70">
          Your OJT Coordinator hasn’t published it yet.
        </p>
        <p v-else class="text-sm text-ink/70">Not needed for your program.</p>
      </div>
    </section>
  </div>
</template>
