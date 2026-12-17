<script setup lang="ts">
import { useRecommendationsStore } from '@/stores/recommendations'
import { PREFERENCE, RANDOM, type DraftAlgorithm } from '@/types/recommendations'
import { LEVEL_LABELS } from '@/types/skills'

/** Left card: "Students awaiting placement". */
const emit = defineEmits<{ draft: [algorithm?: DraftAlgorithm] }>()
const store = useRecommendationsStore()
</script>

<template>
  <section
    aria-labelledby="queue-title"
    class="flex max-h-[calc(100vh-12rem)] flex-col rounded-[9px] border border-ink/10 bg-white"
  >
    <header class="border-b border-ink/10 px-4 py-3">
      <h2 id="queue-title" class="font-serif text-base font-semibold text-ink">
        Students awaiting placement
      </h2>
      <p class="mt-0.5 font-mono text-xs text-ink/70">
        {{ store.placed }} of {{ store.total }} placed
      </p>
    </header>

    <p v-if="store.loadingStudents && !store.students.length" class="px-4 py-6 text-sm text-ink/70">
      Loading students…
    </p>
    <p v-else-if="!store.students.length" class="px-4 py-6 text-sm text-ink/70">
      No active students in your scope yet.
    </p>

    <ul v-else class="min-h-0 flex-1 divide-y divide-ink/10 overflow-y-auto">
      <li v-for="student in store.students" :key="student.id">
        <button
          type="button"
          :aria-pressed="store.selectedStudentId === student.id"
          :aria-disabled="!student.assessment.ready"
          :aria-describedby="student.assessment.ready ? undefined : `not-ready-${student.id}`"
          class="block w-full px-4 py-3 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
          :class="[
            store.selectedStudentId === student.id
              ? 'bg-brand/5 shadow-[inset_3px_0_0_var(--color-brand)]'
              : '',
            student.assessment.ready ? 'hover:bg-canvas' : 'cursor-not-allowed opacity-60',
          ]"
          @click="store.select(student.id)"
        >
          <span class="flex items-center justify-between gap-2">
            <span class="text-sm font-medium text-ink">{{ student.name }}</span>
            <span
              class="shrink-0 rounded-full px-1.5 py-0.5 text-[10.5px] font-medium"
              :class="
                student.assessment.ready ? 'bg-brand/10 text-brand' : 'bg-accent/20 text-accent-ink'
              "
            >
              {{
                student.assessment.status === 'not_required'
                  ? 'No test needed'
                  : student.assessment.ready
                    ? 'Assessed'
                    : 'Not assessed'
              }}
            </span>
          </span>
          <span
            v-if="!student.assessment.ready"
            :id="`not-ready-${student.id}`"
            class="block text-xs text-accent-ink"
          >
            Assessment not completed ({{ student.assessment.status.replace('_', ' ') }})
          </span>
          <span class="block truncate text-xs text-ink/70">
            {{ student.city }}
            <template v-if="student.placement_method === 'random_draw'"> · random draw</template>
            <template v-else-if="student.placement_method === 'student_preference'">
              ·
              {{
                student.preferences.length
                  ? `chose ${student.preferences.join(', ')}`
                  : student.placement
                    ? 'student preference'
                    : 'no choices yet'
              }}</template
            >
            <template v-else-if="student.top_skills.length">
              ·
              {{ student.top_skills.map((s) => `${s.name} (${LEVEL_LABELS[s.level]})`).join(', ') }}
            </template>
            <template v-else-if="student.assessment.ready"> · no skill reached Beginner</template>
          </span>
          <span
            class="mt-1 block text-xs font-medium"
            :class="student.placement ? 'text-brand' : 'text-accent-ink'"
          >
            {{ student.placement ? `Placed: ${student.placement.company_name}` : 'Not yet placed' }}
          </span>
        </button>
      </li>
    </ul>

    <footer class="space-y-2 border-t border-ink/10 px-4 py-3">
      <template v-if="store.hasSkillsBased || !(store.hasRandomDraw || store.hasPreference)">
        <button
          type="button"
          :disabled="store.loadingDraft || store.placed === store.total"
          class="h-10 w-full rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
          @click="emit('draft')"
        >
          {{ store.loadingDraft ? 'Drafting…' : 'Draft placements for all' }}
        </button>
        <p class="text-xs leading-relaxed text-ink/70">
          Proposes a partner for every unplaced student using the selected algorithm, without going
          over any partner’s slots. Nothing is saved until you confirm.
        </p>
      </template>
      <template v-if="store.hasRandomDraw">
        <button
          type="button"
          :disabled="store.loadingDraft"
          class="h-10 w-full rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
          @click="emit('draft', RANDOM)"
        >
          {{ store.loadingDraft ? 'Drawing…' : 'Random draw for all' }}
        </button>
        <p class="text-xs leading-relaxed text-ink/70">
          For programs that place by random draw: draws the unplaced students in random order and
          gives each the nearest partner with an open slot. Nothing is saved until you confirm.
        </p>
      </template>
      <template v-if="store.hasPreference">
        <button
          type="button"
          :disabled="store.loadingDraft"
          class="h-10 w-full rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
          @click="emit('draft', PREFERENCE)"
        >
          {{ store.loadingDraft ? 'Drafting…' : 'Place by preference' }}
        </button>
        <p class="text-xs leading-relaxed text-ink/70">
          For programs that place by student preference: gives each unplaced student their highest
          choice that still has an open slot, serving those who chose first. Nothing is saved until
          you confirm.
        </p>
      </template>
    </footer>
  </section>
</template>
