<script setup lang="ts">
import { onMounted, ref } from 'vue'
import * as faceApi from '@/api/faceEnrolment'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import FaceSelfie from '@/components/face/FaceSelfie.vue'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { formatDate } from '@/lib/format'
import type { FaceEnrolment } from '@/types/face'

/**
 * Photo check-in selfies from already-approved students (new or replacement), waiting for the
 * admin or the student's coordinator. Selfies sent at registration are on the registration card.
 */
const emit = defineEmits<{ changed: [] }>()

const items = ref<FaceEnrolment[]>([])
const loaded = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const busyId = ref<number | null>(null)
/** Reviewed in this visit: the card stays, showing the outcome. */
const outcomes = ref<Record<number, 'approved' | 'returned'>>({})

async function load(): Promise<void> {
  try {
    items.value = await faceApi.queue()
    outcomes.value = {}
    error.value = null
  } catch (e) {
    error.value = errorMessage(e, 'Could not load the selfies waiting for review.')
  } finally {
    loaded.value = true
  }
}
onMounted(load)

async function approve(item: FaceEnrolment): Promise<void> {
  busyId.value = item.id
  error.value = null
  try {
    await faceApi.approve(item.id)
    outcomes.value = { ...outcomes.value, [item.id]: 'approved' }
    notice.value = `Approved ${item.student?.name}’s selfie. They can use photo check-in.`
    emit('changed')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busyId.value = null
  }
}

const returning = ref<FaceEnrolment | null>(null)
const returnBusy = ref(false)
const returnError = ref<string | null>(null)

async function confirmReturn(reason: string): Promise<void> {
  const item = returning.value
  if (!item) return
  returnBusy.value = true
  returnError.value = null
  try {
    await faceApi.returnEnrolment(item.id, reason)
    outcomes.value = { ...outcomes.value, [item.id]: 'returned' }
    notice.value = `Returned ${item.student?.name}’s selfie. They see your reason and can try again.`
    returning.value = null
    emit('changed')
  } catch (e) {
    returnError.value = validationErrors(e)?.reason ?? errorMessage(e)
  } finally {
    returnBusy.value = false
  }
}

const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
</script>

<template>
  <section
    v-if="loaded && (items.length || error)"
    aria-labelledby="face-queue-heading"
    class="space-y-3"
  >
    <div>
      <h2 id="face-queue-heading" class="font-serif text-xl font-semibold text-ink">
        Photo check-in selfies
        <span class="font-mono text-sm font-medium text-accent-ink">
          ({{ items.length - Object.keys(outcomes).length }} waiting)
        </span>
      </h2>
      <p class="mt-0.5 text-sm text-ink/70">
        From students already approved: a first selfie or a replacement. Check that each one is the
        student, clearly lit and facing the camera.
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
    <p
      v-if="error"
      role="alert"
      class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      {{ error }}
    </p>

    <ul class="grid gap-3 sm:grid-cols-2">
      <li
        v-for="item in items"
        :key="item.id"
        class="flex gap-4 rounded-[9px] border border-ink/10 bg-white p-4 shadow-sm"
        :aria-label="`Selfie of ${item.student?.name}`"
      >
        <FaceSelfie :enrolment-id="item.id" :alt="`Selfie of ${item.student?.name}`" />
        <div class="min-w-0 flex-1">
          <p class="font-medium text-ink">{{ item.student?.name }}</p>
          <p class="text-xs text-ink/70">
            {{ item.student?.program }} · {{ item.student?.student_number }}
          </p>
          <p :class="[label, 'mt-2']">
            Sent <template v-if="item.submitted_at">{{ formatDate(item.submitted_at) }}</template>
          </p>

          <p
            v-if="outcomes[item.id]"
            class="mt-3 rounded-md px-3 py-2 text-center text-sm font-medium"
            :class="
              outcomes[item.id] === 'approved' ? 'bg-brand/10 text-brand' : 'bg-red-50 text-red-800'
            "
          >
            {{ outcomes[item.id] === 'approved' ? '✓ Approved' : 'Returned' }}
          </p>
          <div v-else class="mt-3 flex gap-2">
            <button
              type="button"
              :disabled="busyId === item.id"
              :aria-label="`Approve selfie of ${item.student?.name}`"
              class="h-9 flex-1 rounded-md bg-brand px-3 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
              @click="approve(item)"
            >
              {{ busyId === item.id ? 'Working…' : 'Approve' }}
            </button>
            <button
              type="button"
              :disabled="busyId === item.id"
              :aria-label="`Return selfie of ${item.student?.name}`"
              class="h-9 flex-1 rounded-md border border-ink/25 px-3 text-sm font-medium text-ink hover:border-red-700 hover:text-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-70"
              @click="((returnError = null), (returning = item))"
            >
              Return
            </button>
          </div>
        </div>
      </li>
    </ul>

    <ConfirmDialog
      v-if="returning"
      :title="`Return ${returning.student?.name}’s selfie?`"
      message="The selfie is deleted and the student sees your reason, so they can take a better one."
      confirm-label="Return selfie"
      note-label="Reason"
      :busy="returnBusy"
      :error="returnError"
      @cancel="returning = null"
      @confirm="confirmReturn"
    />
  </section>
</template>
