<script setup lang="ts">
import { computed, reactive, ref, useId } from 'vue'
import { useDialog } from '@/composables/useDialog'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { useAssessmentsStore } from '@/stores/assessments'
import {
  TRAITS,
  TRAIT_LABELS,
  type AssessmentKind,
  type BuilderItem,
  type ProgramSkill,
  type Trait,
} from '@/types/assessments'

/**
 * Add / edit one question of a DRAFT test. Skills: a skill + 2–6 options with exactly one
 * correct answer (native radio group). Personality: a trait + reverse keying.
 * Mount with v-if while open.
 */
const props = defineProps<{
  kind: AssessmentKind
  item: BuilderItem | null
  skills: ProgramSkill[]
}>()
const emit = defineEmits<{ close: [] }>()

const store = useAssessmentsStore()
const uid = useId()
const dialog = ref<HTMLElement | null>(null)
const promptField = ref<HTMLTextAreaElement | null>(null)

const form = reactive({
  prompt: props.item?.prompt ?? '',
  skillId: props.item?.skill?.id ? String(props.item.skill.id) : '',
  trait: (props.item?.trait ?? '') as Trait | '',
  reverseKeyed: props.item?.reverse_keyed ?? false,
  options: props.item?.options.length
    ? props.item.options.map((o) => ({ label: o.label }))
    : [{ label: '' }, { label: '' }, { label: '' }, { label: '' }],
  correct: Math.max(0, props.item?.options.findIndex((o) => o.is_correct) ?? 0),
})

const errors = ref<Record<string, string>>({})
const saving = ref(false)
const generalError = ref<string | null>(null)

const activeSkills = computed(() =>
  props.skills.filter((s) => s.is_active || s.id === props.item?.skill?.id),
)

function addOption(): void {
  if (form.options.length < 6) form.options.push({ label: '' })
}

function removeOption(index: number): void {
  if (form.options.length <= 2) return
  form.options.splice(index, 1)
  if (form.correct === index) form.correct = 0
  else if (form.correct > index) form.correct--
}

function clientErrors(): Record<string, string> {
  const e: Record<string, string> = {}
  if (!form.prompt.trim()) e.prompt = 'Write the question.'
  if (props.kind === 'skills') {
    if (!form.skillId) e.skill_id = 'Choose the skill this question tests.'
    form.options.forEach((o, i) => {
      if (!o.label.trim()) e[`options.${i}.label`] = `Write option ${i + 1}, or remove it.`
    })
  } else if (!form.trait) {
    e.trait = 'Choose the trait this statement measures.'
  }
  return e
}

async function save(): Promise<void> {
  errors.value = clientErrors()
  generalError.value = null
  if (Object.keys(errors.value).length) {
    document.getElementById(`${uid}-${Object.keys(errors.value)[0]!.replaceAll('.', '-')}`)?.focus()
    return
  }

  saving.value = true
  try {
    await store.saveItem(
      props.kind,
      props.item?.id ?? null,
      props.kind === 'skills'
        ? {
            prompt: form.prompt.trim(),
            skill_id: Number(form.skillId),
            options: form.options.map((o, i) => ({
              label: o.label.trim(),
              is_correct: i === form.correct,
            })),
          }
        : {
            prompt: form.prompt.trim(),
            trait: form.trait as Trait,
            reverse_keyed: form.reverseKeyed,
          },
    )
    emit('close')
  } catch (e) {
    const fields = validationErrors(e)
    if (fields) errors.value = fields
    else generalError.value = errorMessage(e)
  } finally {
    saving.value = false
  }
}

useDialog(dialog, {
  onClose: () => {
    if (!saving.value) emit('close')
  },
  initialFocus: () => promptField.value,
})

const input =
  'block w-full rounded-md border px-3 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-0'
function inputClass(key: string): string {
  return errors.value[key]
    ? 'border-red-700 focus-visible:outline-red-700'
    : 'border-ink/25 focus-visible:border-brand focus-visible:outline-brand'
}
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-ink/55 p-4">
      <div
        ref="dialog"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="`${uid}-title`"
        class="my-8 w-full max-w-[600px] rounded-xl bg-white p-6 shadow-2xl"
      >
        <h2 :id="`${uid}-title`" class="font-serif text-xl font-semibold text-ink">
          {{ item ? 'Edit question' : kind === 'skills' ? 'Add a question' : 'Add a statement' }}
        </h2>

        <form class="mt-4 space-y-4" novalidate @submit.prevent="save">
          <div>
            <label :for="`${uid}-prompt`" class="block text-sm font-medium text-ink">
              {{ kind === 'skills' ? 'Question' : 'Statement' }}
            </label>
            <textarea
              :id="`${uid}-prompt`"
              ref="promptField"
              v-model="form.prompt"
              rows="3"
              maxlength="2000"
              :aria-invalid="errors.prompt ? 'true' : undefined"
              :aria-describedby="errors.prompt ? `${uid}-prompt-error` : undefined"
              :class="[input, 'mt-1.5 py-2', inputClass('prompt')]"
            />
            <p v-if="errors.prompt" :id="`${uid}-prompt-error`" class="mt-1 text-sm text-red-700">
              {{ errors.prompt }}
            </p>
          </div>

          <template v-if="kind === 'skills'">
            <div>
              <label :for="`${uid}-skill_id`" class="block text-sm font-medium text-ink"
                >Skill</label
              >
              <select
                :id="`${uid}-skill_id`"
                v-model="form.skillId"
                :aria-invalid="errors.skill_id ? 'true' : undefined"
                :aria-describedby="errors.skill_id ? `${uid}-skill-error` : undefined"
                :class="[input, 'mt-1.5 h-11 bg-white', inputClass('skill_id')]"
              >
                <option value="" disabled>Choose a skill</option>
                <option v-for="s in activeSkills" :key="s.id" :value="String(s.id)">
                  {{ s.name }}{{ s.is_active ? '' : ' (inactive)' }}
                </option>
              </select>
              <p
                v-if="errors.skill_id"
                :id="`${uid}-skill-error`"
                class="mt-1 text-sm text-red-700"
              >
                {{ errors.skill_id }}
              </p>
            </div>

            <fieldset>
              <legend class="text-sm font-medium text-ink">Options</legend>
              <p class="text-xs text-ink/70">
                2–6 options. Select the correct answer. Students see the options in a shuffled
                order.
              </p>
              <ol class="mt-2 space-y-2">
                <li v-for="(option, i) in form.options" :key="i" class="flex items-start gap-2">
                  <div class="flex h-10 items-center">
                    <input
                      :id="`${uid}-correct-${i}`"
                      v-model="form.correct"
                      type="radio"
                      :name="`${uid}-correct`"
                      :value="i"
                      class="h-4 w-4 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    />
                    <label :for="`${uid}-correct-${i}`" class="sr-only"
                      >Option {{ i + 1 }} is the correct answer</label
                    >
                  </div>
                  <div class="flex-1">
                    <label :for="`${uid}-options-${i}-label`" class="sr-only"
                      >Option {{ i + 1 }} text</label
                    >
                    <input
                      :id="`${uid}-options-${i}-label`"
                      v-model="option.label"
                      type="text"
                      maxlength="500"
                      :placeholder="`Option ${i + 1}`"
                      :aria-invalid="errors[`options.${i}.label`] ? 'true' : undefined"
                      :class="[input, 'h-10', inputClass(`options.${i}.label`)]"
                    />
                    <p v-if="errors[`options.${i}.label`]" class="mt-1 text-xs text-red-700">
                      {{ errors[`options.${i}.label`] }}
                    </p>
                  </div>
                  <span
                    v-if="form.correct === i"
                    class="mt-2.5 shrink-0 text-xs font-medium text-brand"
                    aria-hidden="true"
                    >✓ Correct answer</span
                  >
                  <button
                    type="button"
                    :disabled="form.options.length <= 2"
                    :aria-label="`Remove option ${i + 1}`"
                    class="h-10 shrink-0 rounded px-2 text-xs font-medium text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-700 disabled:opacity-40"
                    @click="removeOption(i)"
                  >
                    Remove
                  </button>
                </li>
              </ol>
              <p v-if="errors.options" class="mt-1 text-sm text-red-700">{{ errors.options }}</p>
              <button
                type="button"
                :disabled="form.options.length >= 6"
                class="mt-2 rounded px-2 py-1 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-40"
                @click="addOption"
              >
                + Add option
              </button>
            </fieldset>
          </template>

          <template v-else>
            <div>
              <label :for="`${uid}-trait`" class="block text-sm font-medium text-ink">Trait</label>
              <select
                :id="`${uid}-trait`"
                v-model="form.trait"
                :aria-invalid="errors.trait ? 'true' : undefined"
                :class="[input, 'mt-1.5 h-11 bg-white', inputClass('trait')]"
              >
                <option value="" disabled>Choose a trait</option>
                <option v-for="t in TRAITS" :key="t" :value="t">{{ TRAIT_LABELS[t] }}</option>
              </select>
              <p v-if="errors.trait" class="mt-1 text-sm text-red-700">{{ errors.trait }}</p>
            </div>
            <div class="flex items-start gap-2">
              <input
                :id="`${uid}-reverse`"
                v-model="form.reverseKeyed"
                type="checkbox"
                :aria-describedby="`${uid}-reverse-help`"
                class="mt-0.5 h-4 w-4 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              />
              <div>
                <label :for="`${uid}-reverse`" class="text-sm font-medium text-ink"
                  >Reverse-keyed</label
                >
                <p :id="`${uid}-reverse-help`" class="text-xs text-ink/70">
                  Tick when agreeing means LESS of the trait (e.g. “Don’t talk a lot” for
                  extraversion). The answer is scored 6 − x.
                </p>
              </div>
            </div>
          </template>

          <p v-if="generalError" role="alert" class="text-sm text-red-700">{{ generalError }}</p>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              :disabled="saving"
              class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              @click="emit('close')"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="saving"
              :aria-busy="saving"
              class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
            >
              {{ saving ? 'Saving…' : 'Save' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>
</template>
