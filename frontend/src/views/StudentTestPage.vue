<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useStudentAssessmentsStore } from '@/stores/studentAssessments'
import { LIKERT_LABELS } from '@/types/assessments'

/**
 * Taking a test: one question per screen, a navigator grid, autosave after each choice,
 * and (timed skills tests) a mm:ss timer announced at 5 and 1 minutes left.
 */
const props = defineProps<{ attemptId: number }>()
const store = useStudentAssessmentsStore()
const router = useRouter()

const index = ref(0)
const questionHeading = ref<HTMLElement | null>(null)
const confirming = ref(false)
const submitting = ref(false)
const remaining = ref<number | null>(null)
const timerAnnouncement = ref('')
let timer: ReturnType<typeof setInterval> | null = null

const current = computed(() => store.attempt)
const items = computed(() => current.value?.items ?? [])
const item = computed(() => items.value[index.value] ?? null)
const isSkills = computed(() => current.value?.assessment.kind === 'skills')
const unanswered = computed(
  () => items.value.filter((i) => store.answers[i.id] === undefined).length,
)
const closed = computed(
  () => store.timeUp || (current.value && current.value.attempt.status !== 'in_progress'),
)

const clock = computed(() => {
  if (remaining.value === null) return null
  const m = Math.floor(remaining.value / 60)
  const s = remaining.value % 60
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
})

function startTimer(): void {
  stopTimer()
  remaining.value = current.value?.attempt.remaining_seconds ?? null
  if (remaining.value === null) return
  timer = setInterval(() => {
    if (remaining.value === null) return
    remaining.value = Math.max(0, remaining.value - 1)
    if (remaining.value === 300) timerAnnouncement.value = '5 minutes left.'
    if (remaining.value === 60) timerAnnouncement.value = '1 minute left.'
    if (remaining.value === 0) {
      stopTimer()
      timeUp()
    }
  }, 1000)
}

function stopTimer(): void {
  if (timer) clearInterval(timer)
  timer = null
}

/** Ask the server: it finalizes an expired attempt with the saved answers. */
async function timeUp(): Promise<void> {
  store.timeUp = true
  await store.loadAttempt(props.attemptId)
  store.timeUp = true
}

onMounted(async () => {
  await store.loadAttempt(props.attemptId)
  if (current.value?.attempt.status !== 'in_progress') {
    await router.replace({ name: 'student-assessment-results' })
    return
  }
  const firstOpen = items.value.findIndex((i) => store.answers[i.id] === undefined)
  index.value = firstOpen === -1 ? 0 : firstOpen
  startTimer()
  await nextTick()
  questionHeading.value?.focus()
})

onBeforeUnmount(stopTimer)

watch(
  () => store.timeUp,
  (up) => {
    if (up) stopTimer()
  },
)

async function go(to: number): Promise<void> {
  if (to < 0 || to >= items.value.length) return
  index.value = to
  await nextTick()
  questionHeading.value?.focus()
}

function choose(value: number): void {
  if (item.value && !closed.value) store.answer(item.value.id, value)
}

async function submit(): Promise<void> {
  submitting.value = true
  const ok = await store.submit()
  submitting.value = false
  confirming.value = false
  if (ok) await router.push({ name: 'student-assessment-results' })
}

const navButton =
  'h-9 w-9 rounded-md border text-xs font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand'
const primary =
  'h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
const secondary =
  'h-11 rounded-md border border-ink/20 px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-40'
</script>

<template>
  <div class="space-y-5">
    <p v-if="store.loading && !current" class="text-sm text-ink/70">Loading…</p>

    <div role="alert">
      <p
        v-if="store.error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ store.error }}
      </p>
    </div>

    <!-- Time up -->
    <section
      v-if="store.timeUp"
      role="alert"
      class="max-w-2xl rounded-[9px] border border-accent/50 bg-accent/10 p-5"
    >
      <h1 class="font-serif text-xl font-semibold text-ink">Time is up</h1>
      <p class="mt-1 text-sm text-ink">
        Your test was submitted automatically with the answers you saved.
      </p>
      <button
        type="button"
        :class="[primary, 'mt-4']"
        @click="router.push({ name: 'student-assessment-results' })"
      >
        See my results
      </button>
    </section>

    <template v-else-if="current && item">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="font-serif text-[22px] leading-tight font-semibold text-ink">
            {{ current.assessment.title }}
          </h1>
          <p class="text-sm text-ink/70">
            {{ store.answeredCount }} of {{ items.length }} answered
          </p>
        </div>
        <div class="flex items-center gap-4">
          <p class="min-w-16 text-sm text-ink/70" aria-live="polite">
            <template v-if="store.savingItem !== null">Saving…</template>
            <template v-else-if="store.savedAt"><span class="text-brand">✓ Saved</span></template>
          </p>
          <p
            v-if="clock"
            class="rounded-md bg-ink px-3 py-1.5 font-mono text-lg text-white"
            :class="remaining! <= 60 ? 'bg-red-700' : ''"
          >
            <span class="sr-only">Time left: </span>{{ clock }}
          </p>
        </div>
      </div>
      <p class="sr-only" aria-live="assertive">{{ timerAnnouncement }}</p>

      <div class="grid items-start gap-5 lg:grid-cols-[1fr_240px]">
        <section
          aria-labelledby="question-title"
          class="rounded-[9px] border border-ink/10 bg-white p-6"
        >
          <p class="font-mono text-xs text-ink/60">
            Question {{ item.number }} of {{ items.length }}
          </p>
          <fieldset class="mt-2">
            <legend
              id="question-title"
              ref="questionHeading"
              tabindex="-1"
              class="text-lg font-medium text-ink focus:outline-none"
            >
              {{ item.prompt }}
            </legend>

            <div v-if="isSkills" class="mt-4 space-y-2">
              <label
                v-for="option in item.options"
                :key="option.id"
                class="flex cursor-pointer items-start gap-3 rounded-md border px-4 py-3 text-sm has-[:checked]:border-brand has-[:checked]:bg-brand/5 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand"
                :class="'border-ink/20 hover:border-brand'"
              >
                <input
                  type="radio"
                  :name="`item-${item.id}`"
                  :value="option.id"
                  :checked="store.answers[item.id] === option.id"
                  :disabled="!!closed"
                  class="mt-0.5 h-4 w-4 accent-brand"
                  @change="choose(option.id)"
                />
                <span class="text-ink">{{ option.label }}</span>
              </label>
            </div>

            <div v-else class="mt-4 grid gap-2 sm:grid-cols-5">
              <label
                v-for="(label, i) in LIKERT_LABELS"
                :key="i"
                class="flex cursor-pointer flex-col items-center gap-2 rounded-md border border-ink/20 px-2 py-3 text-center text-xs text-ink hover:border-brand has-[:checked]:border-brand has-[:checked]:bg-brand/5 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-brand"
              >
                <input
                  type="radio"
                  :name="`item-${item.id}`"
                  :value="i + 1"
                  :checked="store.answers[item.id] === i + 1"
                  :disabled="!!closed"
                  class="h-4 w-4 accent-brand"
                  @change="choose(i + 1)"
                />
                {{ label }}
              </label>
            </div>
          </fieldset>

          <div class="mt-6 flex flex-wrap justify-between gap-3">
            <button type="button" :class="secondary" :disabled="index === 0" @click="go(index - 1)">
              ← Previous
            </button>
            <div class="flex gap-3">
              <button
                v-if="index < items.length - 1"
                type="button"
                :class="secondary"
                @click="go(index + 1)"
              >
                Next →
              </button>
              <button type="button" :class="primary" @click="confirming = true">Submit</button>
            </div>
          </div>
        </section>

        <nav aria-label="Questions" class="rounded-[9px] border border-ink/10 bg-white p-4">
          <h2 class="font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase">
            Questions
          </h2>
          <ul class="mt-3 flex flex-wrap gap-1.5">
            <li v-for="(q, i) in items" :key="q.id">
              <button
                type="button"
                :class="[
                  navButton,
                  i === index
                    ? 'border-ink bg-ink text-white'
                    : store.answers[q.id] !== undefined
                      ? 'border-brand bg-brand/10 text-brand'
                      : 'border-ink/20 bg-white text-ink hover:border-brand',
                ]"
                :aria-current="i === index ? 'step' : undefined"
                :aria-label="`Question ${q.number}, ${store.answers[q.id] !== undefined ? 'answered' : 'not answered'}`"
                @click="go(i)"
              >
                {{ q.number }}
              </button>
            </li>
          </ul>
          <p class="mt-3 text-xs text-ink/70">
            <span
              class="inline-block h-2.5 w-2.5 rounded-sm border border-brand bg-brand/10 align-middle"
            />
            answered ·
            <span class="inline-block h-2.5 w-2.5 rounded-sm border border-ink/20 align-middle" />
            not answered
          </p>
        </nav>
      </div>
    </template>

    <ConfirmDialog
      v-if="confirming"
      title="Submit your answers?"
      :message="
        unanswered > 0
          ? `You have ${unanswered} unanswered question${unanswered === 1 ? '' : 's'}${isSkills ? ', which count as wrong' : ''}. You can’t change your answers after submitting.`
          : 'You answered every question. You can’t change your answers after submitting.'
      "
      confirm-label="Submit"
      :busy="submitting"
      :error="store.error"
      @cancel="confirming = false"
      @confirm="submit"
    />
  </div>
</template>
