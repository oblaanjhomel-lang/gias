<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import * as dashboardApi from '@/api/dashboard'
import * as programsApi from '@/api/programs'
import * as recommendationsApi from '@/api/recommendations'
import * as skillsApi from '@/api/skills'
import SkillChipCycler, { type ChipState } from '@/components/SkillChipCycler.vue'
import { errorMessage } from '@/lib/apiErrors'
import type { Program } from '@/types/accounts'
import { TRAITS, TRAIT_DESCRIPTIONS, TRAIT_LABELS, type Trait } from '@/types/assessments'
import type { PartnerFitSummary } from '@/types/recommendations'
import type { Importance, Skill } from '@/types/skills'

/** /partner/skills: "Skills & preferences" (Module 5R). */

const allPrograms = ref<Program[]>([])
const acceptedIds = ref<number[]>([])
const savedAcceptedIds = ref<number[]>([])
const activeProgramId = ref<number | null>(null)

const available = ref<Skill[]>([])
const selection = ref<Record<number, number>>({})
const savedSelection = ref<Record<number, number>>({})

const traits = ref<Trait[]>([])
const savedTraits = ref<Trait[]>([])

const fit = ref<PartnerFitSummary[]>([])
const open = ref<number | null>(null)
const internSlots = ref<number | null>(null)

const loading = ref(true)
const loadingSkills = ref(false)
const saving = ref<'programs' | 'skills' | 'traits' | null>(null)
const notice = ref<string | null>(null)
const error = ref<string | null>(null)

const states: ChipState[] = [
  { value: 0, label: 'Not needed', class: 'border-ink/20 bg-white text-ink hover:border-brand' },
  { value: 1, label: 'Preferred', class: 'border-brand/40 bg-brand/10 text-brand' },
  { value: 2, label: 'Required', class: 'border-brand bg-brand text-white' },
]

const accepted = computed(() =>
  allPrograms.value.filter((p) => savedAcceptedIds.value.includes(p.id)),
)
const programsDirty = computed(
  () => [...acceptedIds.value].sort().join() !== [...savedAcceptedIds.value].sort().join(),
)
const skillsDirty = computed(
  () => JSON.stringify(sorted(selection.value)) !== JSON.stringify(sorted(savedSelection.value)),
)
const traitsDirty = computed(
  () => [...traits.value].sort().join() !== [...savedTraits.value].sort().join(),
)

function sorted(map: Record<number, number>): [number, number][] {
  return Object.entries(map)
    .map(([k, v]) => [Number(k), v] as [number, number])
    .sort((a, b) => a[0] - b[0])
}

function say(message: string): void {
  error.value = null
  notice.value = message
}

function fail(e: unknown): void {
  notice.value = null
  error.value = errorMessage(e)
}

/** Counts per accepted program only (Revision R2), plus this site's open slots. */
async function loadFit(): Promise<void> {
  const [summary, dashboard] = await Promise.all([
    recommendationsApi.matchingSummary(),
    dashboardApi.get(),
  ])
  fit.value = summary
  if (dashboard.role === 'partner') {
    internSlots.value = dashboard.stats.slots
    open.value = Math.max(0, dashboard.stats.slots - dashboard.stats.interns_hosted)
  }
}

async function loadSkills(): Promise<void> {
  if (activeProgramId.value === null) {
    available.value = []
    selection.value = {}
    savedSelection.value = {}
    return
  }
  loadingSkills.value = true
  try {
    const result = await skillsApi.getPartnerSkills(activeProgramId.value)
    available.value = result.available
    savedSelection.value = Object.fromEntries(
      result.selected.map((s) => [s.skill_id, s.importance]),
    )
    selection.value = { ...savedSelection.value }
  } catch (e) {
    fail(e)
  } finally {
    loadingSkills.value = false
  }
}

watch(activeProgramId, loadSkills)

onMounted(async () => {
  try {
    const [programs, mine, myTraits] = await Promise.all([
      programsApi.list(),
      skillsApi.getPartnerPrograms(),
      skillsApi.getTraitPreferences(),
    ])
    allPrograms.value = programs
    savedAcceptedIds.value = mine.map((p) => p.id)
    acceptedIds.value = [...savedAcceptedIds.value]
    savedTraits.value = myTraits
    traits.value = [...myTraits]
    activeProgramId.value = mine[0]?.id ?? null
    await loadFit()
  } catch (e) {
    error.value = errorMessage(e, 'Could not load your profile.')
  } finally {
    loading.value = false
  }
})

async function savePrograms(): Promise<void> {
  saving.value = 'programs'
  try {
    const result = await skillsApi.savePartnerPrograms(acceptedIds.value)
    savedAcceptedIds.value = result.map((p) => p.id)
    acceptedIds.value = [...savedAcceptedIds.value]
    if (activeProgramId.value === null || !savedAcceptedIds.value.includes(activeProgramId.value)) {
      activeProgramId.value = result[0]?.id ?? null
    } else {
      await loadSkills()
    }
    await loadFit()
    say('Programs saved. Skills for a removed program were cleared.')
  } catch (e) {
    fail(e)
  } finally {
    saving.value = null
  }
}

async function saveSkills(): Promise<void> {
  if (activeProgramId.value === null) return
  saving.value = 'skills'
  try {
    const result = await skillsApi.savePartnerSkills(
      activeProgramId.value,
      sorted(selection.value).map(([skill_id, importance]) => ({
        skill_id,
        importance: importance as Importance,
      })),
    )
    savedSelection.value = Object.fromEntries(
      result.selected.map((s) => [s.skill_id, s.importance]),
    )
    selection.value = { ...savedSelection.value }
    const code = accepted.value.find((p) => p.id === activeProgramId.value)?.code ?? 'this program'
    say(`Saved. Recommendations for ${code} students now use these needs.`)
    await loadFit()
  } catch (e) {
    fail(e)
  } finally {
    saving.value = null
  }
}

function toggleTrait(trait: Trait): void {
  traits.value = traits.value.includes(trait)
    ? traits.value.filter((t) => t !== trait)
    : [...traits.value, trait]
}

async function saveTraits(): Promise<void> {
  saving.value = 'traits'
  try {
    savedTraits.value = await skillsApi.saveTraitPreferences(traits.value)
    traits.value = [...savedTraits.value]
    say('Preferred traits saved.')
  } catch (e) {
    fail(e)
  } finally {
    saving.value = null
  }
}

const card = 'rounded-[9px] border border-ink/10 bg-white p-5'
const sectionLabel = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
const primary =
  'h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">
        Skills &amp; preferences
      </h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        Choose the programs you take interns from, then the skills you need from each. Students
        whose assessed skills fit your needs are matched to you first.
      </p>
    </div>

    <div role="status">
      <p
        v-if="notice"
        class="rounded-md border border-brand/30 bg-brand/5 px-4 py-3 text-sm text-ink"
      >
        {{ notice }}
      </p>
    </div>
    <div role="alert">
      <p
        v-if="error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ error }}
      </p>
    </div>

    <p v-if="loading" class="text-sm text-ink/70">Loading…</p>

    <div v-else class="grid items-start gap-5 lg:grid-cols-[1fr_300px]">
      <div class="space-y-5">
        <!-- Accepted programs -->
        <section aria-labelledby="programs-title" :class="card">
          <h2 id="programs-title" class="font-serif text-lg font-semibold text-ink">
            Programs we accept interns from
          </h2>
          <fieldset class="mt-3">
            <legend class="sr-only">Programs we accept interns from</legend>
            <div class="grid gap-x-4 gap-y-2 sm:grid-cols-2">
              <label
                v-for="p in allPrograms"
                :key="p.id"
                class="flex items-start gap-2 text-sm text-ink"
              >
                <input
                  v-model="acceptedIds"
                  type="checkbox"
                  :value="p.id"
                  class="mt-0.5 h-4 w-4 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                />
                <span>
                  <span class="font-mono text-xs font-medium">{{ p.code }}</span>
                  <span class="block text-xs text-ink/70">{{ p.name }}</span>
                </span>
              </label>
            </div>
          </fieldset>
          <div class="mt-4 flex flex-wrap items-center gap-3">
            <button
              type="button"
              :class="primary"
              :disabled="saving !== null || !programsDirty"
              @click="savePrograms"
            >
              {{ saving === 'programs' ? 'Saving…' : 'Save programs' }}
            </button>
            <p v-if="programsDirty" class="text-sm text-accent-ink">
              Unsaved changes. Removing a program also clears the skills you need from it.
            </p>
          </div>
        </section>

        <!-- Needed skills per program -->
        <section aria-labelledby="needs-title" :class="card">
          <h2 id="needs-title" class="font-serif text-lg font-semibold text-ink">Skills we need</h2>
          <p v-if="!accepted.length" class="mt-2 text-sm text-ink/70">
            Save at least one program above to set the skills you need from it.
          </p>
          <template v-else>
            <p class="mt-1 text-sm text-ink/70">
              Tap a skill to cycle it: not needed → preferred → required.
            </p>
            <div role="tablist" aria-label="Programs" class="mt-3 flex flex-wrap gap-1.5">
              <button
                v-for="p in accepted"
                :id="`tab-${p.id}`"
                :key="p.id"
                type="button"
                role="tab"
                :aria-selected="activeProgramId === p.id"
                :aria-controls="`panel-${p.id}`"
                :tabindex="activeProgramId === p.id ? 0 : -1"
                class="rounded-md border px-3 py-1.5 font-mono text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                  activeProgramId === p.id
                    ? 'border-brand bg-brand text-white'
                    : 'border-ink/20 bg-white text-ink hover:border-brand'
                "
                @click="activeProgramId = p.id"
              >
                {{ p.code }}
              </button>
            </div>
            <div
              v-if="activeProgramId !== null"
              :id="`panel-${activeProgramId}`"
              role="tabpanel"
              :aria-labelledby="`tab-${activeProgramId}`"
              class="mt-4"
            >
              <p v-if="loadingSkills" class="text-sm text-ink/70">Loading skills…</p>
              <p v-else-if="!available.length" class="text-sm text-ink/70">
                This program has no skills yet. Its OJT Coordinator adds them.
              </p>
              <SkillChipCycler
                v-else
                v-model="selection"
                :skills="available"
                :states="states"
                label="Skills we need from this program"
              />
              <div class="mt-5 flex flex-wrap items-center gap-3">
                <button
                  type="button"
                  :class="primary"
                  :disabled="saving !== null || !skillsDirty"
                  @click="saveSkills"
                >
                  {{ saving === 'skills' ? 'Saving…' : 'Save skills' }}
                </button>
                <p v-if="skillsDirty" class="text-sm text-accent-ink">You have unsaved changes.</p>
              </div>
            </div>
          </template>
        </section>

        <!-- Preferred traits -->
        <section aria-labelledby="traits-title" :class="card">
          <h2 id="traits-title" class="font-serif text-lg font-semibold text-ink">
            Preferred traits
            <span class="text-sm font-normal text-ink/70">(for information only)</span>
          </h2>
          <p class="mt-1 max-w-2xl text-sm text-ink/70">
            Shared with OJT Coordinators to help them decide. It doesn’t change recommendation
            scores, and you won’t see students’ results.
          </p>
          <ul class="mt-3 grid gap-2 sm:grid-cols-2">
            <li v-for="t in TRAITS" :key="t">
              <button
                type="button"
                :aria-pressed="traits.includes(t)"
                class="w-full rounded-md border px-3 py-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                  traits.includes(t)
                    ? 'border-brand bg-brand/10'
                    : 'border-ink/20 bg-white hover:border-brand'
                "
                @click="toggleTrait(t)"
              >
                <span class="block text-sm font-medium text-ink">
                  <span aria-hidden="true">{{ traits.includes(t) ? '✓ ' : '' }}</span
                  >{{ TRAIT_LABELS[t] }}
                </span>
                <span class="block text-xs text-ink/70">{{ TRAIT_DESCRIPTIONS[t] }}</span>
              </button>
            </li>
          </ul>
          <div class="mt-4 flex flex-wrap items-center gap-3">
            <button
              type="button"
              :class="primary"
              :disabled="saving !== null || !traitsDirty"
              @click="saveTraits"
            >
              {{ saving === 'traits' ? 'Saving…' : 'Save traits' }}
            </button>
          </div>
        </section>
      </div>

      <aside class="space-y-4">
        <section aria-labelledby="slots-title" :class="card">
          <h2 id="slots-title" :class="sectionLabel">Open intern slots</h2>
          <p class="mt-1 font-mono text-4xl font-medium text-brand">{{ open ?? '–' }}</p>
          <p class="text-sm text-ink/70">of {{ internSlots ?? '–' }}, shared by all programs</p>
        </section>

        <section aria-labelledby="fit-title" :class="card">
          <h2 id="fit-title" class="font-serif text-base font-semibold text-ink">
            Fit from assessed students
          </h2>
          <p class="text-xs text-ink/70">Unplaced students who completed both assessments</p>
          <p v-if="!fit.length" class="mt-2 text-sm text-ink/70">
            Accept at least one program to see how many students fit your needs.
          </p>
          <ul v-else class="mt-2 divide-y divide-ink/10">
            <li v-for="row in fit" :key="row.program.code" class="py-2">
              <span class="block font-mono text-[11px] font-medium text-ink/70 uppercase">{{
                row.program.code
              }}</span>
              <span class="block text-sm text-ink">
                <span class="font-mono font-medium text-brand">{{ row.good_fit }}</span> of
                {{ row.assessed_unplaced }} assessed students fit your needs
              </span>
            </li>
          </ul>
          <p class="mt-2 text-xs text-ink/70">
            Names are shared only after an OJT Coordinator places a student with you.
          </p>
        </section>
      </aside>
    </div>
  </div>
</template>
