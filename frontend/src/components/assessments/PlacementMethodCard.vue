<script setup lang="ts">
import { onMounted, ref, useId, watch } from 'vue'
import * as programsApi from '@/api/programs'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import type { PlacementMethod, PlacementMethodState } from '@/types/auth'

/**
 * How the program places its students: skills-based (the skills test and recommendations), a
 * random draw, or the students' own choices (student preference). Locked while the program has active placements. Emits the saved method.
 */
const props = defineProps<{ programId: number | null }>()
const emit = defineEmits<{ loaded: [method: PlacementMethod] }>()

const uid = useId()
const state = ref<PlacementMethodState | null>(null)
const choice = ref<PlacementMethod>('skills')
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

const OPTIONS: { value: PlacementMethod; label: string; description: string }[] = [
  {
    value: 'skills',
    label: 'Skills-based',
    description:
      'Students take the skills test, and GIAS recommends partners by how well their skills match.',
  },
  {
    value: 'random_draw',
    label: 'Random draw',
    description:
      'No skills test. GIAS draws the students in random order and gives each the nearest partner (to their home) with an open slot.',
  },
  {
    value: 'student_preference',
    label: 'Student preference',
    description:
      'No skills test. Each student ranks up to 3 partners that accept the program. Placing by preference gives each student their highest choice with an open slot, serving those who chose first.',
  },
]

async function load(): Promise<void> {
  error.value = null
  notice.value = null
  try {
    state.value = await programsApi.getPlacementMethod(props.programId)
    choice.value = state.value.placement_method
    emit('loaded', state.value.placement_method)
  } catch (e) {
    error.value = errorMessage(e, 'Could not load the placement method.')
  }
}

async function save(): Promise<void> {
  saving.value = true
  error.value = null
  notice.value = null
  try {
    state.value = await programsApi.updatePlacementMethod(choice.value, props.programId)
    emit('loaded', state.value.placement_method)
    notice.value =
      state.value.placement_method === 'skills'
        ? 'Saved. Students in this program take the skills test again before placement.'
        : state.value.placement_method === 'student_preference'
          ? 'Saved. Students in this program no longer need the skills test, and can now choose their partners on their “My partner choices” page.'
          : 'Saved. Students in this program no longer need the skills test.'
  } catch (e) {
    error.value = validationErrors(e)?.placement_method ?? errorMessage(e, 'Could not save.')
  } finally {
    saving.value = false
  }
}

onMounted(load)
watch(() => props.programId, load)
</script>

<template>
  <section
    class="rounded-[9px] border border-ink/10 bg-white p-5"
    :aria-labelledby="`${uid}-title`"
  >
    <h2 :id="`${uid}-title`" class="font-serif text-lg font-semibold text-ink">Placement method</h2>
    <p v-if="!state && !error" class="mt-2 text-sm text-ink/70">Loading…</p>

    <form v-if="state" class="mt-3 space-y-3" @submit.prevent="save">
      <fieldset :disabled="state.locked || saving" class="space-y-2">
        <legend class="sr-only">How {{ state.program_code }} places its students</legend>
        <label
          v-for="o in OPTIONS"
          :key="o.value"
          class="flex cursor-pointer gap-3 rounded-md border px-3 py-2.5 has-[:checked]:border-brand has-[:checked]:bg-brand/5"
          :class="
            state.locked ? 'cursor-not-allowed opacity-75' : 'border-ink/15 hover:border-brand'
          "
        >
          <input
            v-model="choice"
            type="radio"
            :name="`${uid}-method`"
            :value="o.value"
            class="mt-1 size-4 accent-brand"
          />
          <span>
            <span class="block text-sm font-medium text-ink">{{ o.label }}</span>
            <span class="block text-sm text-ink/70">{{ o.description }}</span>
          </span>
        </label>
      </fieldset>

      <p
        v-if="state.locked"
        class="rounded-md bg-ink/5 px-3 py-2 text-sm text-ink"
        data-testid="placement-method-locked"
      >
        Locked: {{ state.program_code }} has {{ state.active_placements }} active
        {{ state.active_placements === 1 ? 'placement' : 'placements' }}. You can change the method
        once none are active (for the next term).
      </p>
      <p
        v-else-if="state.active_placements > 0 && choice !== state.placement_method"
        class="rounded-md border-l-[3px] border-accent bg-accent/10 px-3 py-2 text-sm text-ink"
        data-testid="placement-method-active-note"
      >
        {{ state.program_code }} has {{ state.active_placements }} active
        {{ state.active_placements === 1 ? 'placement' : 'placements' }}. They stay as they are; the
        new method applies to students placed from now on.
      </p>
      <button
        v-if="!state.locked"
        type="submit"
        :disabled="saving || choice === state.placement_method"
        class="h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
      >
        {{ saving ? 'Saving…' : 'Save placement method' }}
      </button>
    </form>

    <p v-if="notice" role="status" class="mt-3 text-sm text-brand">{{ notice }}</p>
    <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
  </section>
</template>
