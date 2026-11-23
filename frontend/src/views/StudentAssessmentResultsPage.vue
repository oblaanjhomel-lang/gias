<script setup lang="ts">
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import TraitBars from '@/components/assessments/TraitBars.vue'
import { formatDate } from '@/lib/format'
import { useStudentAssessmentsStore } from '@/stores/studentAssessments'
import { LEVEL_LABELS, TRAIT_DESCRIPTIONS, type TraitResult } from '@/types/assessments'

/** /student/assessments/results: levels per skill and the trait profile. No answers. */
const store = useStudentAssessmentsStore()
onMounted(() => store.loadResults())

const LEVEL_CLASSES: Record<number, string> = {
  0: 'bg-ink/10 text-ink/75',
  1: 'bg-accent/20 text-accent-ink',
  2: 'bg-brand/15 text-brand',
  3: 'bg-brand text-white',
}

const BAND_TEXT = {
  low: 'lower than most',
  average: 'about average',
  high: 'higher than most',
} as const

function bandLine(r: TraitResult): string {
  return r.band
    ? `You described yourself as ${BAND_TEXT[r.band]} in this trait. ${TRAIT_DESCRIPTIONS[r.trait]}`
    : 'Not enough answers to describe this trait.'
}
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">My results</h1>
      <RouterLink
        :to="{ name: 'student-assessments' }"
        class="text-sm font-medium text-brand underline underline-offset-2 hover:text-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >Back to assessments</RouterLink
      >
    </div>

    <div role="alert">
      <p
        v-if="store.error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ store.error }}
      </p>
    </div>
    <p v-if="store.loading && !store.results" class="text-sm text-ink/70">Loading…</p>

    <div v-if="store.results" class="grid items-start gap-5 lg:grid-cols-2">
      <section
        aria-labelledby="skills-title"
        class="rounded-[9px] border border-ink/10 bg-white p-5"
      >
        <h2 id="skills-title" class="font-serif text-lg font-semibold text-ink">
          Skills assessment
        </h2>
        <template v-if="store.results.skills">
          <p class="mt-1 text-sm text-ink/70">
            Submitted
            {{
              store.results.skills.submitted_at
                ? formatDate(store.results.skills.submitted_at)
                : ''
            }}<template v-if="store.results.skills.auto_submitted">
              (automatically, when time ran out)</template
            >
          </p>
          <p class="mt-3 text-sm text-ink">
            Overall score:
            <span class="font-mono text-2xl font-medium text-brand"
              >{{ Math.round(store.results.skills.score_percent ?? 0) }}%</span
            >
          </p>
          <ul class="mt-4 divide-y divide-ink/10">
            <li
              v-for="s in store.results.skills.results"
              :key="s.skill_id"
              class="flex items-center justify-between gap-3 py-2"
            >
              <span class="text-sm text-ink">{{ s.name }}</span>
              <span
                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                :class="LEVEL_CLASSES[s.level]"
              >
                {{ LEVEL_LABELS[s.level] }}
              </span>
            </li>
          </ul>
          <p class="mt-3 text-xs text-ink/70">
            These levels are what the placement recommendations use. You don’t see the correct
            answers.
          </p>
        </template>
        <p v-else class="mt-2 text-sm text-ink/70">Not submitted yet.</p>
      </section>

      <section
        aria-labelledby="personality-title"
        class="rounded-[9px] border border-ink/10 bg-white p-5"
      >
        <h2 id="personality-title" class="font-serif text-lg font-semibold text-ink">
          Personality questionnaire
        </h2>
        <template v-if="store.results.personality">
          <p class="mt-1 text-sm text-ink/70">
            Submitted
            {{
              store.results.personality.submitted_at
                ? formatDate(store.results.personality.submitted_at)
                : ''
            }}
          </p>
          <div class="mt-4">
            <TraitBars :results="store.results.personality.results" />
          </div>
          <ul class="mt-4 space-y-1.5 text-xs text-ink/75">
            <li v-for="r in store.results.personality.results" :key="r.trait">{{ bandLine(r) }}</li>
          </ul>
          <p class="mt-4 rounded-md bg-accent/15 px-3 py-2 text-sm text-ink">
            For information only. It doesn’t affect your placement score.
          </p>
        </template>
        <p v-else class="mt-2 text-sm text-ink/70">Not submitted yet.</p>
      </section>
    </div>
  </div>
</template>
