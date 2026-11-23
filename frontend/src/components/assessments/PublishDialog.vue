<script setup lang="ts">
import { onMounted, ref, useId } from 'vue'
import { useDialog } from '@/composables/useDialog'
import { errorMessage } from '@/lib/apiErrors'
import { useAssessmentsStore } from '@/stores/assessments'
import type { AssessmentKind, PublishCheck } from '@/types/assessments'

/** "Check & publish": the publish rules as a ✓/✗ checklist; Publish only when all pass. */
const props = defineProps<{ kind: AssessmentKind }>()
const emit = defineEmits<{ close: [] }>()

const store = useAssessmentsStore()
const uid = useId()
const dialog = ref<HTMLElement | null>(null)
const closeButton = ref<HTMLButtonElement | null>(null)
const check = ref<PublishCheck | null>(null)
const error = ref<string | null>(null)
const publishing = ref(false)

onMounted(async () => {
  try {
    check.value = await store.publishCheck(props.kind)
  } catch (e) {
    error.value = errorMessage(e)
  }
})

async function publish(): Promise<void> {
  publishing.value = true
  const ok = await store.publish(props.kind)
  publishing.value = false
  if (ok) emit('close')
  else error.value = store.error
}

useDialog(dialog, {
  onClose: () => {
    if (!publishing.value) emit('close')
  },
  initialFocus: () => closeButton.value,
})
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink/55 p-4">
      <div
        ref="dialog"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="`${uid}-title`"
        class="w-full max-w-[520px] rounded-xl bg-white p-6 shadow-2xl"
      >
        <h2 :id="`${uid}-title`" class="font-serif text-xl font-semibold text-ink">
          Check &amp; publish
        </h2>

        <p v-if="!check && !error" class="mt-3 text-sm text-ink/70" role="status">Checking…</p>
        <ul v-if="check" class="mt-4 space-y-2" aria-label="Publish checklist">
          <li v-for="c in check.checks" :key="c.key" class="flex items-start gap-2 text-sm">
            <span
              aria-hidden="true"
              class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white"
              :class="c.passed ? 'bg-brand' : 'bg-red-700'"
              >{{ c.passed ? '✓' : '✗' }}</span
            >
            <span>
              <span class="sr-only">{{ c.passed ? 'Passed:' : 'Not yet:' }}</span>
              <span class="text-ink">{{ c.label }}</span>
              <span v-if="c.detail" class="block text-xs text-red-700">{{ c.detail }}</span>
            </span>
          </li>
        </ul>

        <p v-if="check?.ok" class="mt-4 rounded-md bg-accent/15 px-3 py-2 text-sm text-ink">
          Publishing locks this version and replaces the current published one. Students of the
          program who haven’t taken it will be notified.
        </p>
        <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>

        <div class="mt-6 flex justify-end gap-3">
          <button
            ref="closeButton"
            type="button"
            :disabled="publishing"
            class="h-11 rounded-md px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="emit('close')"
          >
            {{ check?.ok ? 'Cancel' : 'Close' }}
          </button>
          <button
            type="button"
            :disabled="!check?.ok || publishing"
            :aria-busy="publishing"
            class="h-11 rounded-md bg-brand px-5 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
            @click="publish"
          >
            {{ publishing ? 'Publishing…' : 'Publish and notify students' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
