<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import ItemEditorDialog from '@/components/assessments/ItemEditorDialog.vue'
import PublishDialog from '@/components/assessments/PublishDialog.vue'
import { formatDate } from '@/lib/format'
import { useAssessmentsStore } from '@/stores/assessments'
import type { BuilderItem } from '@/types/assessments'

/** The skills test builder: version history, settings, questions, publish. */
const store = useAssessmentsStore()

const current = computed(() => store.current)
const versions = computed(() => store.versions)
const locked = computed(() => current.value?.locked ?? false)
const items = computed(() => current.value?.items ?? [])

const STATUS_LABELS = { draft: 'Draft', published: 'Published', archived: 'Archived' } as const

// Version history
const selectedVersion = ref('')
watch(
  current,
  (c) => {
    selectedVersion.value = c ? String(c.id) : ''
    resetSettings()
  },
  { immediate: true },
)
function showVersion(): void {
  if (selectedVersion.value) store.show(Number(selectedVersion.value))
}

// Settings
const settings = reactive({
  title: '',
  instructions: '',
  timeLimit: '' as string | number,
  beginner: 40,
  intermediate: 60,
  advanced: 80,
})
function resetSettings(): void {
  const c = current.value
  if (!c) return
  settings.title = c.title
  settings.instructions = c.instructions ?? ''
  settings.timeLimit = c.time_limit_minutes ?? ''
  settings.beginner = c.beginner_min
  settings.intermediate = c.intermediate_min
  settings.advanced = c.advanced_min
}

const bandError = computed(() => {
  const values = [settings.beginner, settings.intermediate, settings.advanced]
  if (values.some((v) => !Number.isInteger(Number(v)) || Number(v) < 1 || Number(v) > 100)) {
    return 'Each band is a whole number from 1 to 100.'
  }
  return settings.beginner < settings.intermediate && settings.intermediate < settings.advanced
    ? null
    : 'The bands must increase: Beginner < Intermediate < Advanced.'
})
const timeError = computed(() => {
  if (settings.timeLimit === '' || settings.timeLimit === null) return null
  const n = Number(settings.timeLimit)
  return Number.isInteger(n) && n >= 5 && n <= 180
    ? null
    : 'Use 5 to 180 minutes, or leave it empty.'
})

function saveSettings(): void {
  if (bandError.value || timeError.value) return
  store.saveSettings({
    title: settings.title.trim(),
    instructions: settings.instructions.trim() || null,
    time_limit_minutes: settings.timeLimit === '' ? null : Number(settings.timeLimit),
    beginner_min: Number(settings.beginner),
    intermediate_min: Number(settings.intermediate),
    advanced_min: Number(settings.advanced),
  })
}

// Items
const editing = ref<{ item: BuilderItem | null } | null>(null)
const deleting = ref<BuilderItem | null>(null)
const publishing = ref(false)

async function confirmDelete(): Promise<void> {
  if (!deleting.value) return
  await store.deleteItem(deleting.value.id)
  deleting.value = null
}

const card = 'rounded-[9px] border border-ink/10 bg-white p-5'
const primary =
  'h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
const secondary =
  'h-10 rounded-md border border-brand px-4 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
const smallButton =
  'rounded px-2 py-1 text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand disabled:opacity-40'
const input =
  'block w-full rounded-md border border-ink/25 px-3 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand disabled:bg-ink/5'
</script>

<template>
  <div class="space-y-5">
    <p v-if="store.loadingTest" class="text-sm text-ink/70">Loading…</p>

    <!-- No version yet -->
    <section v-else-if="!current" :class="card">
      <h2 class="font-serif text-lg font-semibold text-ink">No skills test yet</h2>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        Create a draft, add multiple-choice questions for every program skill, then publish it.
        Students’ skill levels come only from this test.
      </p>
      <button
        type="button"
        :class="[primary, 'mt-4']"
        :disabled="store.working"
        @click="store.createDraft()"
      >
        Create draft
      </button>
    </section>

    <template v-else>
      <!-- Version bar -->
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <span
            class="rounded-full px-3 py-1 text-sm font-medium"
            :class="
              current.status === 'published'
                ? 'bg-brand text-white'
                : current.status === 'draft'
                  ? 'bg-accent/25 text-accent-ink'
                  : 'bg-ink/10 text-ink/75'
            "
          >
            Version {{ current.version }} · {{ STATUS_LABELS[current.status] }}
          </span>
          <span v-if="current.published_at" class="text-xs text-ink/70">
            Published {{ formatDate(current.published_at) }}
          </span>
          <span class="text-xs text-ink/70">
            {{ current.attempts_count ?? 0 }} attempt{{ current.attempts_count === 1 ? '' : 's' }}
          </span>
        </div>
        <div class="flex flex-wrap items-end gap-2">
          <div>
            <label for="test-version" class="block text-xs font-medium text-ink/70"
              >Version history</label
            >
            <select
              id="test-version"
              v-model="selectedVersion"
              class="mt-1 h-10 rounded-md border border-ink/25 bg-white px-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
              @change="showVersion"
            >
              <option v-for="v in versions" :key="v.id" :value="String(v.id)">
                Version {{ v.version }} · {{ STATUS_LABELS[v.status] }}
              </option>
            </select>
          </div>
          <button
            v-if="!locked"
            type="button"
            :class="primary"
            :disabled="store.working"
            @click="publishing = true"
          >
            Check &amp; publish
          </button>
        </div>
      </div>

      <div
        v-if="locked"
        class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-accent/50 bg-accent/10 px-4 py-3"
      >
        <p class="text-sm text-ink">
          Students have taken this version, so it can’t be edited. Create a new version to make
          changes.
        </p>
        <button
          type="button"
          :class="secondary"
          :disabled="store.working || versions.some((v) => v.status === 'draft')"
          @click="store.newVersion()"
        >
          Create new version
        </button>
      </div>

      <!-- Settings -->
      <section aria-labelledby="test-settings-title" :class="card">
        <h2 id="test-settings-title" class="font-serif text-lg font-semibold text-ink">Settings</h2>
        <form class="mt-3 space-y-4" novalidate @submit.prevent="saveSettings">
          <div>
            <label for="test-title" class="block text-sm font-medium text-ink">Title</label>
            <input
              id="test-title"
              v-model="settings.title"
              type="text"
              maxlength="150"
              :disabled="locked"
              :class="[input, 'mt-1.5 h-10']"
            />
          </div>
          <div>
            <label for="test-instructions" class="block text-sm font-medium text-ink"
              >Instructions</label
            >
            <textarea
              id="test-instructions"
              v-model="settings.instructions"
              rows="3"
              maxlength="5000"
              :disabled="locked"
              :class="[input, 'mt-1.5 py-2']"
            />
          </div>
          <div class="max-w-xs">
            <label for="test-time" class="block text-sm font-medium text-ink"
              >Time limit (minutes)</label
            >
            <input
              id="test-time"
              v-model="settings.timeLimit"
              type="number"
              min="5"
              max="180"
              :disabled="locked"
              :aria-invalid="timeError ? 'true' : undefined"
              aria-describedby="test-time-help"
              :class="[input, 'mt-1.5 h-10']"
            />
            <p
              id="test-time-help"
              class="mt-1 text-xs"
              :class="timeError ? 'text-red-700' : 'text-ink/70'"
            >
              {{ timeError ?? 'Optional. Leave empty for no time limit.' }}
            </p>
          </div>
          <fieldset>
            <legend class="text-sm font-medium text-ink">Level bands (% correct per skill)</legend>
            <div class="mt-1.5 grid max-w-md grid-cols-3 gap-3">
              <div>
                <label for="test-beginner" class="block text-xs text-ink/75">Beginner from</label>
                <input
                  id="test-beginner"
                  v-model.number="settings.beginner"
                  type="number"
                  min="1"
                  max="100"
                  :disabled="locked"
                  :aria-invalid="bandError ? 'true' : undefined"
                  aria-describedby="bands-help"
                  :class="[input, 'mt-1 h-10']"
                />
              </div>
              <div>
                <label for="test-intermediate" class="block text-xs text-ink/75"
                  >Intermediate from</label
                >
                <input
                  id="test-intermediate"
                  v-model.number="settings.intermediate"
                  type="number"
                  min="1"
                  max="100"
                  :disabled="locked"
                  :aria-invalid="bandError ? 'true' : undefined"
                  aria-describedby="bands-help"
                  :class="[input, 'mt-1 h-10']"
                />
              </div>
              <div>
                <label for="test-advanced" class="block text-xs text-ink/75">Advanced from</label>
                <input
                  id="test-advanced"
                  v-model.number="settings.advanced"
                  type="number"
                  min="1"
                  max="100"
                  :disabled="locked"
                  :aria-invalid="bandError ? 'true' : undefined"
                  aria-describedby="bands-help"
                  :class="[input, 'mt-1 h-10']"
                />
              </div>
            </div>
            <p
              id="bands-help"
              class="mt-1 text-xs"
              :class="bandError ? 'text-red-700' : 'text-ink/70'"
              aria-live="polite"
            >
              {{ bandError ?? `Below ${settings.beginner}% a skill gets no level.` }}
            </p>
          </fieldset>
          <button
            v-if="!locked"
            type="submit"
            :class="primary"
            :disabled="store.working || !!bandError || !!timeError"
          >
            Save settings
          </button>
        </form>
      </section>

      <!-- Questions -->
      <section aria-labelledby="test-items-title" :class="card">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 id="test-items-title" class="font-serif text-lg font-semibold text-ink">
            Questions
            <span class="font-mono text-sm font-normal text-ink/70">({{ items.length }})</span>
          </h2>
          <button v-if="!locked" type="button" :class="secondary" @click="editing = { item: null }">
            + Add question
          </button>
        </div>
        <p v-if="!items.length" class="mt-3 text-sm text-ink/70">No questions yet.</p>
        <ol v-else class="mt-3 divide-y divide-ink/10">
          <li
            v-for="(item, i) in items"
            :key="item.id"
            class="flex flex-wrap items-start gap-3 py-3"
          >
            <span class="w-7 shrink-0 pt-0.5 font-mono text-xs text-ink/70"
              >{{ item.position }}.</span
            >
            <div class="min-w-0 flex-1">
              <p class="text-sm text-ink">{{ item.prompt }}</p>
              <p class="mt-1 flex flex-wrap gap-1.5 text-xs">
                <span class="rounded bg-brand/10 px-1.5 py-0.5 text-brand">{{
                  item.skill?.name ?? 'No skill'
                }}</span>
                <span class="text-ink/70">
                  {{ item.options.length }} options · ✓
                  {{ item.options.find((o) => o.is_correct)?.label ?? 'none marked' }}
                </span>
              </p>
            </div>
            <div v-if="!locked" class="flex shrink-0 items-center gap-0.5">
              <button
                type="button"
                :class="[smallButton, 'text-ink hover:bg-ink/5']"
                :disabled="i === 0 || store.working"
                :aria-label="`Move question ${item.position} up`"
                @click="store.move(item.id, -1)"
              >
                ↑
              </button>
              <button
                type="button"
                :class="[smallButton, 'text-ink hover:bg-ink/5']"
                :disabled="i === items.length - 1 || store.working"
                :aria-label="`Move question ${item.position} down`"
                @click="store.move(item.id, 1)"
              >
                ↓
              </button>
              <button
                type="button"
                :class="[smallButton, 'text-brand hover:bg-brand/5']"
                :aria-label="`Edit question ${item.position}`"
                @click="editing = { item }"
              >
                Edit
              </button>
              <button
                type="button"
                :class="[smallButton, 'text-red-700 hover:bg-red-50 focus-visible:outline-red-700']"
                :aria-label="`Delete question ${item.position}`"
                @click="deleting = item"
              >
                Delete
              </button>
            </div>
          </li>
        </ol>
      </section>
    </template>

    <ItemEditorDialog
      v-if="editing"
      :item="editing.item"
      :skills="store.skills"
      @close="editing = null"
    />
    <PublishDialog v-if="publishing" @close="publishing = false" />
    <ConfirmDialog
      v-if="deleting"
      :title="`Delete question ${deleting.position}?`"
      :message="deleting.prompt"
      confirm-label="Delete"
      :busy="store.working"
      @cancel="deleting = null"
      @confirm="confirmDelete"
    />
  </div>
</template>
