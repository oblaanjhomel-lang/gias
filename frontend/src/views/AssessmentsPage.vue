<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import * as programsApi from '@/api/programs'
import AssessmentBuilder from '@/components/assessments/AssessmentBuilder.vue'
import PlacementMethodCard from '@/components/assessments/PlacementMethodCard.vue'
import ProgramSkillsTab from '@/components/assessments/ProgramSkillsTab.vue'
import ResultsTab from '@/components/assessments/ResultsTab.vue'
import { useAssessmentsStore } from '@/stores/assessments'
import { useAuthStore } from '@/stores/auth'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { Program } from '@/types/accounts'
import type { PlacementMethod } from '@/types/auth'

/**
 * /coordinator/assessments and /admin/assessments (Module 5R): the program's skills test,
 * program skills and results. Admins pick the program.
 */
type Tab = 'skills' | 'program-skills' | 'results'

const TABS: { key: Tab; label: string }[] = [
  { key: 'skills', label: 'Skills test' },
  { key: 'program-skills', label: 'Program skills' },
  { key: 'results', label: 'Results' },
]

const auth = useAuthStore()
const store = useAssessmentsStore()
/** A past school year shows only its students' results. */
const years = useViewedYearStore()
/** Admin, or a dean (limited to their institute). */
const isAdmin = computed(() => auth.isAdminLevel)

const programs = ref<Program[]>([])
const programChoice = ref('')
const tab = ref<Tab>('skills')
const ready = computed(() => !isAdmin.value || store.programId !== null)
const placementMethod = ref<PlacementMethod | null>(null)

async function loadAll(): Promise<void> {
  store.reset()
  if (!ready.value || years.isPast) return // the results load themselves
  await Promise.all([store.loadSkills(), store.loadTest()])
}

watch(programChoice, (value) => {
  const id = value ? Number(value) : null
  if (years.isPast && id === store.programId) return // already showing its results
  store.programId = id
  loadAll()
})

onMounted(async () => {
  if (isAdmin.value) {
    programs.value = await programsApi.listManaged()
    // Left over from another account signed in on this page load.
    if (!programs.value.some((p) => p.id === store.programId)) store.programId = null
    if (store.programId !== null) programChoice.value = String(store.programId)
  } else {
    store.programId = null
    await loadAll()
  }
})

function onTabKey(event: KeyboardEvent, index: number): void {
  const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0
  if (!step) return
  event.preventDefault()
  const next = TABS[(index + step + TABS.length) % TABS.length]!
  tab.value = next.key
  document.getElementById(`tab-${next.key}`)?.focus()
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">Assessments</h1>
        <p v-if="years.isPast" class="mt-1 max-w-2xl text-sm text-ink/70">
          Skills test results of the students of {{ years.pastLabel }}.
        </p>
        <p v-else class="mt-1 max-w-2xl text-sm text-ink/70">
          Students’ skill levels come only from the skills test, and a student must submit it before
          they can be recommended or placed, unless the program places by random draw or student
          preference.
        </p>
      </div>
      <div v-if="isAdmin" class="w-72">
        <label for="program" class="block text-sm font-medium text-ink">Program</label>
        <select
          id="program"
          v-model="programChoice"
          class="mt-1.5 block h-11 w-full rounded-md border border-ink/25 bg-white px-3 text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
        >
          <option value="" disabled>Choose a program</option>
          <option v-for="p in programs" :key="p.id" :value="String(p.id)">
            {{ p.code }} · {{ p.name }}
          </option>
        </select>
      </div>
    </div>

    <div role="status">
      <p
        v-if="store.notice"
        class="rounded-md border border-brand/30 bg-brand/5 px-4 py-3 text-sm text-ink"
      >
        {{ store.notice }}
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

    <p v-if="!ready" class="text-sm text-ink/70">
      {{
        years.isPast
          ? 'Choose a program to see its results.'
          : 'Choose a program to manage its assessments.'
      }}
    </p>

    <ResultsTab v-else-if="years.isPast" :key="store.programId ?? 'own'" />

    <template v-else>
      <PlacementMethodCard :program-id="store.programId" @loaded="placementMethod = $event" />
      <p
        v-if="placementMethod && placementMethod !== 'skills'"
        class="rounded-md border-l-[3px] border-accent bg-accent/10 px-4 py-3 text-sm text-ink"
      >
        This program places by
        {{ placementMethod === 'random_draw' ? 'random draw' : 'student preference' }}, so its
        students don’t take the skills test. The skills and test below are kept in case you switch
        back to skills-based placement.
      </p>
      <div
        role="tablist"
        aria-label="Assessments"
        class="flex flex-wrap gap-1 border-b border-ink/10"
      >
        <button
          v-for="(t, i) in TABS"
          :id="`tab-${t.key}`"
          :key="t.key"
          type="button"
          role="tab"
          :aria-selected="tab === t.key"
          :aria-controls="`panel-${t.key}`"
          :tabindex="tab === t.key ? 0 : -1"
          class="-mb-px border-b-2 px-4 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          :class="
            tab === t.key
              ? 'border-brand text-brand'
              : 'border-transparent text-ink/70 hover:text-ink'
          "
          @click="tab = t.key"
          @keydown="onTabKey($event, i)"
        >
          {{ t.label }}
        </button>
      </div>

      <div
        :id="`panel-${tab}`"
        role="tabpanel"
        :aria-labelledby="`tab-${tab}`"
        tabindex="0"
        class="focus:outline-none"
      >
        <AssessmentBuilder v-if="tab === 'skills'" />
        <ProgramSkillsTab v-else-if="tab === 'program-skills'" />
        <ResultsTab v-else :key="store.programId ?? 'own'" />
      </div>
    </template>
  </div>
</template>
