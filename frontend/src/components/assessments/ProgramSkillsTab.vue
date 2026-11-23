<script setup lang="ts">
import { nextTick, ref } from 'vue'
import * as api from '@/api/assessments'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { useAssessmentsStore } from '@/stores/assessments'
import type { ProgramSkill } from '@/types/assessments'

/** Program skills: add, rename, switch on/off, delete when unused. */
const store = useAssessmentsStore()

const newSkill = ref('')
const newSkillError = ref<string | undefined>()
const adding = ref(false)

async function addSkill(): Promise<void> {
  newSkillError.value = undefined
  adding.value = true
  try {
    const created = await api.createProgramSkill(newSkill.value.trim(), store.programId)
    store.skills = [...store.skills, created].sort((a, b) => a.name.localeCompare(b.name))
    store.say(`Added “${created.name}”. Add at least 2 skills-test questions for it.`)
    newSkill.value = ''
  } catch (e) {
    newSkillError.value = validationErrors(e)?.name ?? errorMessage(e)
  } finally {
    adding.value = false
  }
}

async function toggleActive(skill: ProgramSkill): Promise<void> {
  try {
    const updated = await api.updateProgramSkill(skill.id, { is_active: !skill.is_active })
    store.replaceSkill(updated)
    store.say(`“${updated.name}” is now ${updated.is_active ? 'active' : 'inactive'}.`)
  } catch (e) {
    store.fail(e)
  }
}

const renaming = ref<{ id: number; name: string; error?: string } | null>(null)

async function startRename(skill: ProgramSkill): Promise<void> {
  renaming.value = { id: skill.id, name: skill.name }
  await nextTick()
  document.getElementById(`rename-${skill.id}`)?.focus()
}

async function saveRename(): Promise<void> {
  const current = renaming.value
  if (!current) return
  try {
    const updated = await api.updateProgramSkill(current.id, { name: current.name.trim() })
    store.replaceSkill(updated)
    renaming.value = null
    store.say(`Renamed to “${updated.name}”.`)
  } catch (e) {
    current.error = validationErrors(e)?.name ?? errorMessage(e)
  }
}

async function removeSkill(skill: ProgramSkill): Promise<void> {
  try {
    await api.deleteProgramSkill(skill.id)
    store.skills = store.skills.filter((s) => s.id !== skill.id)
    store.say(`Deleted “${skill.name}”.`)
  } catch (e) {
    store.fail(e)
  }
}

function unused(skill: ProgramSkill): boolean {
  return !skill.items_count && !skill.partners_count && !skill.students_count
}

const smallButton =
  'rounded px-2 py-1 text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand'
</script>

<template>
  <section aria-labelledby="skills-title" class="rounded-[9px] border border-ink/10 bg-white p-5">
    <h2 id="skills-title" class="font-serif text-lg font-semibold text-ink">Program skills</h2>
    <p class="mt-0.5 max-w-2xl text-sm text-ink/70">
      The skills your skills test measures and partners choose from. Students’ levels come only from
      the test.
    </p>

    <form class="mt-4 flex flex-wrap items-start gap-2" novalidate @submit.prevent="addSkill">
      <div class="min-w-56 flex-1">
        <label for="new-skill" class="sr-only">New skill</label>
        <input
          id="new-skill"
          v-model="newSkill"
          type="text"
          placeholder="New skill"
          maxlength="100"
          :aria-invalid="newSkillError ? 'true' : undefined"
          :aria-describedby="newSkillError ? 'new-skill-error' : undefined"
          class="block h-10 w-full rounded-md border px-3 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-0"
          :class="
            newSkillError
              ? 'border-red-700 focus-visible:outline-red-700'
              : 'border-ink/25 focus-visible:border-brand focus-visible:outline-brand'
          "
        />
        <p v-if="newSkillError" id="new-skill-error" class="mt-1 text-sm text-red-700">
          {{ newSkillError }}
        </p>
      </div>
      <button
        type="submit"
        :disabled="adding || !newSkill.trim()"
        class="h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
      >
        Add skill
      </button>
    </form>

    <p v-if="store.loadingSkills" class="mt-4 text-sm text-ink/70">Loading…</p>
    <div v-else class="mt-4 overflow-x-auto">
      <table class="w-full text-left text-sm">
        <caption class="sr-only">
          Program skills
        </caption>
        <thead class="font-mono text-[10.5px] tracking-[0.06em] text-ink/70 uppercase">
          <tr class="border-b border-ink/10">
            <th scope="col" class="py-2 pr-3 font-medium">Name</th>
            <th scope="col" class="py-2 pr-3 font-medium">Items</th>
            <th scope="col" class="py-2 pr-3 font-medium">Partners need</th>
            <th scope="col" class="py-2 pr-3 font-medium">Students have</th>
            <th scope="col" class="py-2 pr-3 font-medium">Active</th>
            <th scope="col" class="py-2 text-right font-medium">
              <span class="sr-only">Actions</span>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-ink/10">
          <tr v-if="!store.skills.length">
            <td colspan="6" class="py-4 text-sm text-ink/70">
              No skills yet. Add the first above.
            </td>
          </tr>
          <tr
            v-for="skill in store.skills"
            :key="skill.id"
            :class="skill.is_active ? '' : 'text-ink/60'"
          >
            <td class="py-2 pr-3">
              <form
                v-if="renaming?.id === skill.id"
                class="flex items-center gap-2"
                @submit.prevent="saveRename"
              >
                <label :for="`rename-${skill.id}`" class="sr-only"
                  >New name for {{ skill.name }}</label
                >
                <input
                  :id="`rename-${skill.id}`"
                  v-model="renaming.name"
                  type="text"
                  maxlength="100"
                  class="h-8 w-full rounded-md border border-ink/25 px-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                  @keydown.esc="renaming = null"
                />
                <button type="submit" :class="[smallButton, 'text-brand hover:bg-brand/5']">
                  Save
                </button>
                <button
                  type="button"
                  :class="[smallButton, 'text-ink hover:bg-ink/5']"
                  @click="renaming = null"
                >
                  Cancel
                </button>
              </form>
              <span v-else class="font-medium text-ink">{{ skill.name }}</span>
              <p
                v-if="renaming?.id === skill.id && renaming.error"
                class="mt-1 text-xs text-red-700"
              >
                {{ renaming.error }}
              </p>
            </td>
            <td class="py-2 pr-3 font-mono text-xs">{{ skill.items_count }}</td>
            <td class="py-2 pr-3 font-mono text-xs">{{ skill.partners_count }}</td>
            <td class="py-2 pr-3 font-mono text-xs">{{ skill.students_count }}</td>
            <td class="py-2 pr-3">
              <button
                type="button"
                :aria-pressed="skill.is_active"
                :aria-label="`${skill.name} active`"
                class="rounded-full border px-2.5 py-0.5 text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                  skill.is_active
                    ? 'border-brand bg-brand text-white'
                    : 'border-ink/25 bg-white text-ink/75'
                "
                @click="toggleActive(skill)"
              >
                {{ skill.is_active ? 'On' : 'Off' }}
              </button>
            </td>
            <td class="py-2 text-right whitespace-nowrap">
              <button
                v-if="renaming?.id !== skill.id"
                type="button"
                :aria-label="`Rename ${skill.name}`"
                :class="[smallButton, 'text-brand hover:bg-brand/5']"
                @click="startRename(skill)"
              >
                Rename
              </button>
              <button
                v-if="unused(skill)"
                type="button"
                :aria-label="`Delete ${skill.name}`"
                :class="[smallButton, 'text-red-700 hover:bg-red-50 focus-visible:outline-red-700']"
                @click="removeSkill(skill)"
              >
                Delete
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      <p class="mt-3 text-xs text-ink/70">
        Skills used by questions, partners or students can’t be deleted; switch them off instead.
        Inactive skills are ignored by the algorithms and hidden from partners. A published test
        must have at least 2 questions for every active skill.
      </p>
    </div>
  </section>
</template>
