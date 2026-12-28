<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import * as recommendationsApi from '@/api/recommendations'
import * as skillsApi from '@/api/skills'
import { useAuthStore } from '@/stores/auth'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import type { RecommendationSettings, WsmWeights } from '@/types/skills'

/**
 * /admin/skills and /dean/skills: "Matching settings". Only the Admin can change the weights. Skills are per program from Module 5R and are managed
 * on the Assessments page (Program skills tab).
 */
const auth = useAuthStore()
const canEdit = computed(() => auth.role === 'admin')
const settings = ref<RecommendationSettings | null>(null)
const loading = ref(true)
const notice = ref<string | null>(null)
const error = ref<string | null>(null)

function announce(message: string): void {
  error.value = null
  notice.value = message
}

function fail(e: unknown): void {
  notice.value = null
  error.value = errorMessage(e)
}

onMounted(async () => {
  try {
    const current = await skillsApi.getSettings()
    settings.value = current
    Object.assign(form, pickWeights(current))
  } catch (e) {
    fail(e)
  } finally {
    loading.value = false
  }
})

// WSM weights

const WEIGHTS: { key: keyof WsmWeights; label: string; help: string }[] = [
  {
    key: 'weight_coverage',
    label: 'Skill coverage',
    help: 'Share of the needed skills the student has.',
  },
  {
    key: 'weight_proficiency',
    label: 'Proficiency',
    help: 'How strong the student is in those skills.',
  },
  {
    key: 'weight_proximity',
    label: 'Proximity',
    help: 'How close the partner is to the student’s home.',
  },
  { key: 'weight_slots', label: 'Open slots', help: 'How many slots the partner still has.' },
]

const form = reactive<WsmWeights>({
  weight_coverage: 40,
  weight_proficiency: 25,
  weight_proximity: 20,
  weight_slots: 15,
  proximity_zero_km: 100,
  slot_saturation: 5,
})
const formErrors = ref<Record<string, string>>({})
const savingWeights = ref(false)

function pickWeights(s: WsmWeights): WsmWeights {
  return {
    weight_coverage: s.weight_coverage,
    weight_proficiency: s.weight_proficiency,
    weight_proximity: s.weight_proximity,
    weight_slots: s.weight_slots,
    proximity_zero_km: s.proximity_zero_km,
    slot_saturation: s.slot_saturation,
  }
}

const weightSum = computed(
  () => form.weight_coverage + form.weight_proficiency + form.weight_proximity + form.weight_slots,
)

function normalised(key: keyof WsmWeights): string {
  return weightSum.value > 0 ? `${Math.round((Number(form[key]) / weightSum.value) * 100)}%` : '—'
}

function resetToDefaults(): void {
  if (settings.value) Object.assign(form, pickWeights(settings.value.defaults))
  formErrors.value = {}
}

async function saveWeights(): Promise<void> {
  savingWeights.value = true
  formErrors.value = {}
  try {
    settings.value = await skillsApi.updateSettings({ ...form })
    Object.assign(form, pickWeights(settings.value))
    announce('Weights saved. New recommendations use them right away.')
  } catch (e) {
    const fields = validationErrors(e)
    if (fields) formErrors.value = fields
    else fail(e)
  } finally {
    savingWeights.value = false
  }
}

// Export

const exporting = ref<'placements' | 'feedback' | null>(null)

async function download(type: 'placements' | 'feedback'): Promise<void> {
  exporting.value = type
  try {
    await recommendationsApi.downloadExport(type)
  } catch (e) {
    fail(e)
  } finally {
    exporting.value = null
  }
}

const card = 'rounded-[9px] border border-ink/10 bg-white p-5'
const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">Matching settings</h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        How the recommendation algorithms weigh a match. Each program’s skills are managed on the
        <RouterLink
          :to="`${auth.homeRoute}/assessments`"
          class="font-medium text-brand underline underline-offset-2 hover:text-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          >Assessments</RouterLink
        >
        page.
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

    <div v-else class="max-w-2xl">
      <div class="space-y-5">
        <!-- WSM weights -->
        <section aria-labelledby="weights-title" :class="card">
          <h2 id="weights-title" class="font-serif text-lg font-semibold text-ink">
            Weighted Sum Model weights
          </h2>
          <p class="mt-0.5 text-xs text-ink/70">
            Weights are normalised, so they don’t need to add up to 100.
            <template v-if="!canEdit">Only the Admin can change them.</template>
          </p>

          <form class="mt-4 space-y-4" novalidate @submit.prevent="saveWeights">
            <div v-for="w in WEIGHTS" :key="w.key">
              <div class="flex items-baseline justify-between gap-3">
                <label :for="w.key" class="text-sm font-medium text-ink">{{ w.label }}</label>
                <span class="font-mono text-xs text-ink">
                  {{ form[w.key] }} →
                  <span class="font-medium text-brand">{{ normalised(w.key) }}</span>
                </span>
              </div>
              <input
                :id="w.key"
                v-model.number="form[w.key]"
                type="range"
                :disabled="!canEdit"
                min="0"
                max="100"
                step="5"
                :aria-describedby="`${w.key}-help`"
                :aria-valuetext="`${form[w.key]} (${normalised(w.key)} of the score)`"
                class="mt-1 w-full accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              />
              <p :id="`${w.key}-help`" class="text-xs text-ink/70">{{ w.help }}</p>
            </div>
            <p v-if="formErrors.weights" class="text-sm text-red-700">{{ formErrors.weights }}</p>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="proximity_zero_km" class="block text-sm font-medium text-ink"
                  >Proximity zero-point (km)</label
                >
                <input
                  id="proximity_zero_km"
                  v-model.number="form.proximity_zero_km"
                  type="number"
                  :disabled="!canEdit"
                  min="10"
                  max="300"
                  :aria-invalid="formErrors.proximity_zero_km ? 'true' : undefined"
                  class="mt-1.5 block h-11 w-full rounded-md border border-ink/25 px-3 text-ink disabled:bg-canvas/60 focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                />
                <p
                  class="mt-1 text-xs"
                  :class="formErrors.proximity_zero_km ? 'text-red-700' : 'text-ink/70'"
                >
                  {{ formErrors.proximity_zero_km ?? 'Distance that scores 0 (10–300).' }}
                </p>
              </div>
              <div>
                <label for="slot_saturation" class="block text-sm font-medium text-ink"
                  >Slot saturation</label
                >
                <input
                  id="slot_saturation"
                  v-model.number="form.slot_saturation"
                  type="number"
                  :disabled="!canEdit"
                  min="1"
                  max="50"
                  :aria-invalid="formErrors.slot_saturation ? 'true' : undefined"
                  class="mt-1.5 block h-11 w-full rounded-md border border-ink/25 px-3 text-ink disabled:bg-canvas/60 focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                />
                <p
                  class="mt-1 text-xs"
                  :class="formErrors.slot_saturation ? 'text-red-700' : 'text-ink/70'"
                >
                  {{ formErrors.slot_saturation ?? 'Open slots that score 1 (1–50).' }}
                </p>
              </div>
            </div>

            <div v-if="canEdit" class="flex flex-wrap gap-3">
              <button
                type="submit"
                :disabled="savingWeights"
                class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
              >
                {{ savingWeights ? 'Saving…' : 'Save' }}
              </button>
              <button
                type="button"
                class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                @click="resetToDefaults"
              >
                Reset to defaults
              </button>
            </div>
            <p v-if="settings?.updated_by" class="text-xs text-ink/70">
              Last changed by {{ settings.updated_by }}.
            </p>
          </form>
        </section>

        <!-- Fuzzy rules (read-only) -->
        <section aria-labelledby="fuzzy-title" :class="card">
          <h2 id="fuzzy-title" class="font-serif text-lg font-semibold text-ink">
            Fuzzy logic rules
          </h2>
          <p class="mt-0.5 text-xs text-ink/70">
            Fixed in the system configuration. Fit = average of skill coverage and proficiency
            (0–100).
          </p>
          <table class="mt-3 w-full text-left text-sm">
            <caption class="sr-only">
              Fuzzy rules
            </caption>
            <thead :class="label">
              <tr>
                <th scope="col" class="py-1.5 font-medium">If fit is</th>
                <th scope="col" class="py-1.5 font-medium">And distance is</th>
                <th scope="col" class="py-1.5 font-medium">Then score is</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-ink/10">
              <tr v-for="(rule, i) in settings?.fuzzy.rules ?? []" :key="i">
                <td class="py-1.5 text-ink">{{ rule.fit }}</td>
                <td class="py-1.5 text-ink">{{ rule.distance }}</td>
                <td class="py-1.5 font-medium text-ink">{{ rule.then }}</td>
              </tr>
            </tbody>
          </table>
        </section>

        <!-- Cosine -->
        <section aria-labelledby="cosine-title" :class="card">
          <h2 id="cosine-title" class="font-serif text-lg font-semibold text-ink">
            Cosine similarity
          </h2>
          <p class="mt-1 text-sm text-ink/75">
            Needs no setup: it compares the student’s assessed skill levels with the partner’s
            needed skills for the student’s program.
          </p>
        </section>

        <!-- Export -->
        <section aria-labelledby="export-title" :class="card">
          <h2 id="export-title" class="font-serif text-lg font-semibold text-ink">
            Export for evaluation
          </h2>
          <div class="mt-3 flex flex-wrap gap-3">
            <button
              type="button"
              :disabled="exporting !== null"
              class="h-10 rounded-md border border-brand px-4 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
              @click="download('placements')"
            >
              {{ exporting === 'placements' ? 'Preparing…' : 'Placements CSV' }}
            </button>
            <button
              type="button"
              :disabled="exporting !== null"
              class="h-10 rounded-md border border-brand px-4 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
              @click="download('feedback')"
            >
              {{ exporting === 'feedback' ? 'Preparing…' : 'Feedback CSV' }}
            </button>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>
