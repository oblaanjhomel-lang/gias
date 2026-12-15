<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as checkInApi from '@/api/checkIn'
import * as faceApi from '@/api/faceEnrolment'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import CheckInCamera from '@/components/face/CheckInCamera.vue'
import FaceConsentNotice from '@/components/face/FaceConsentNotice.vue'
import FaceEnrolFlow from '@/components/face/FaceEnrolFlow.vue'
import { errorMessage } from '@/lib/apiErrors'
import { formatDate } from '@/lib/format'
import { isPhone } from '@/lib/location'
import {
  FLAG_LABELS,
  SLOT_LABELS,
  type CheckInResult,
  type CheckInSlotName,
  type CheckInToday,
} from '@/types/checkIn'
import type { FaceCapture, FaceEnrolment, FaceEnrolmentSummary } from '@/types/face'

/**
 * /student/photo-check-in: check in for today's DTR slots (once the selfie is approved); set up
 * (consent + selfie), see the review status, replace the selfie, or withdraw consent (deletes
 * every selfie and face template).
 */
const summary = ref<FaceEnrolmentSummary | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

const enrolling = ref(false)
const sending = ref(false)
const sendError = ref<string | null>(null)

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    summary.value = await faceApi.getSummary()
    if (summary.value.approved) await loadToday()
  } catch (e) {
    error.value = errorMessage(e, 'Could not load your photo check-in.')
  } finally {
    loading.value = false
  }
}
onMounted(load)

const approved = computed(() => summary.value?.approved ?? null)
const pending = computed(() => summary.value?.pending ?? null)
const returned = computed(() => summary.value?.returned ?? null)
const enrolled = computed(() => approved.value !== null || pending.value !== null)

// Today's check-ins

const today = ref<CheckInToday | null>(null)
const todayError = ref<string | null>(null)
const checkingIn = ref<CheckInSlotName | null>(null)
const result = ref<CheckInResult | null>(null)
const onPhone = isPhone()

async function loadToday(): Promise<void> {
  todayError.value = null
  try {
    today.value = await checkInApi.today()
  } catch (e) {
    todayError.value = errorMessage(e, 'Could not load today’s check-ins.')
  }
}

function startCheckIn(slot: CheckInSlotName): void {
  notice.value = null
  result.value = null
  checkingIn.value = slot
}

async function checkedIn(done: CheckInResult): Promise<void> {
  checkingIn.value = null
  result.value = done
  await loadToday()
}

function clock(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' })
}

// Selfie thumbnails (fetched with the session; object URLs revoked when replaced)

const photos = ref<Record<number, string>>({})

async function loadPhoto(enrolment: FaceEnrolment | null): Promise<void> {
  if (!enrolment?.has_photo || photos.value[enrolment.id]) return
  try {
    photos.value = { ...photos.value, [enrolment.id]: await faceApi.photoUrl(enrolment.id) }
  } catch {
    // The status still shows; the thumbnail is a nicety.
  }
}

watch([approved, pending], ([a, p]) => void Promise.all([loadPhoto(a), loadPhoto(p)]))

function revokePhotos(): void {
  Object.values(photos.value).forEach((url) => URL.revokeObjectURL(url))
  photos.value = {}
}
onBeforeUnmount(revokePhotos)

// Enrol / replace

async function send(capture: FaceCapture, previewUrl: string): Promise<void> {
  sending.value = true
  sendError.value = null
  try {
    const created = await faceApi.submit(capture)
    photos.value = { ...photos.value, [created.id]: previewUrl }
    enrolling.value = false
    notice.value = 'Selfie sent. Your coordinator will review it.'
    await load()
  } catch (e) {
    URL.revokeObjectURL(previewUrl)
    sendError.value = errorMessage(e, 'Could not send your selfie. Try again.')
  } finally {
    sending.value = false
  }
}

function startEnrolling(): void {
  notice.value = null
  sendError.value = null
  enrolling.value = true
}

// Withdraw consent

const withdrawing = ref(false)
const withdrawBusy = ref(false)
const withdrawError = ref<string | null>(null)

async function withdraw(): Promise<void> {
  withdrawBusy.value = true
  withdrawError.value = null
  try {
    await faceApi.withdraw()
    withdrawing.value = false
    revokePhotos()
    notice.value = 'Your consent is withdrawn and your selfies and face template are deleted.'
    await load()
  } catch (e) {
    withdrawError.value = errorMessage(e, 'Could not delete your face data. Try again.')
  } finally {
    withdrawBusy.value = false
  }
}

const card = 'rounded-[9px] border border-ink/10 bg-white p-5 shadow-sm'
const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
</script>

<template>
  <div class="mx-auto max-w-2xl space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">Photo check-in</h1>
      <p class="mt-1 text-sm text-ink/70">
        Check in at your partner site with a selfie, so your attendance is verified automatically.
        Optional: without it, you log your time by hand.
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

    <p v-if="loading && !summary" class="text-sm text-ink/70">Loading…</p>

    <div
      v-else-if="error"
      role="alert"
      class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      <p>{{ error }}</p>
      <button
        type="button"
        class="mt-2 rounded border border-red-700 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
        @click="load"
      >
        Retry
      </button>
    </div>

    <template v-else-if="summary">
      <!-- Checking in -->
      <section v-if="checkingIn" :class="card" aria-labelledby="checking-in-heading">
        <h2 id="checking-in-heading" class="font-serif text-lg font-semibold text-ink">Check in</h2>
        <div class="mt-3">
          <CheckInCamera :slot-name="checkingIn" @done="checkedIn" @cancel="checkingIn = null" />
        </div>
      </section>

      <!-- Today -->
      <section
        v-else-if="approved && !enrolling"
        :class="card"
        aria-labelledby="today-heading"
        data-testid="check-in-today"
      >
        <h2 id="today-heading" class="font-serif text-lg font-semibold text-ink">
          Today<template v-if="today"> · {{ formatDate(today.date) }}</template>
        </h2>

        <p v-if="todayError" role="alert" class="mt-2 text-sm text-red-700">{{ todayError }}</p>

        <template v-else-if="today">
          <p v-if="today.partner" class="mt-1 text-sm text-ink/70">
            At {{ today.partner.company_name }}, within {{ today.radius_m }} m of its pin.
          </p>

          <div
            v-if="result"
            role="status"
            data-testid="check-in-result"
            class="mt-3 rounded-md border-l-[3px] px-3 py-2 text-sm"
            :class="result.kept.verified ? 'border-brand bg-brand/5' : 'border-accent bg-accent/10'"
          >
            <p class="font-medium text-ink">
              {{ SLOT_LABELS[result.kept.slot] }} {{ result.kept.time }} ·
              {{ result.kept.verified ? 'Verified' : 'Flagged for your partner to check' }}
            </p>
            <ul v-if="result.attempt.flags.length" class="mt-1 list-disc pl-5 text-ink">
              <li v-for="flag in result.attempt.flags" :key="flag">
                {{ FLAG_LABELS[flag]
                }}<template v-if="flag === 'location' && result.attempt.distance_m !== null">
                  ({{ result.attempt.distance_m }} m away)</template
                ><template v-else-if="flag === 'location'"> (no location from your phone)</template>
              </li>
            </ul>
            <p v-if="!result.attempt.verified" class="mt-1 text-ink/70">
              You can try again until {{ clock(result.window_ends_at) }}. The first verified try is
              kept.
            </p>
          </div>

          <p
            v-if="!today.ready"
            class="mt-3 rounded-md bg-ink/5 px-3 py-2 text-sm text-ink"
            data-testid="check-in-not-ready"
          >
            {{ today.not_ready_reason }}
          </p>
          <p v-else-if="!onPhone" class="mt-3 rounded-md bg-ink/5 px-3 py-2 text-sm text-ink">
            Photo check-in works on phones only. Open GIAS on your phone to check in.
          </p>

          <ul class="mt-3 divide-y divide-ink/10">
            <li
              v-for="s in today.slots"
              :key="s.slot"
              class="flex items-center justify-between gap-3 py-2.5"
              :data-testid="`check-in-slot-${s.slot}`"
            >
              <div class="text-sm">
                <p class="font-medium text-ink">{{ SLOT_LABELS[s.slot] }}</p>
                <p class="text-ink/70">
                  <template v-if="s.time">
                    <span class="font-mono">{{ s.time }}</span>
                    ·
                    {{
                      s.source === 'manual'
                        ? 'Typed by hand'
                        : s.flags.length
                          ? 'Flagged'
                          : 'Verified'
                    }}
                  </template>
                  <template v-else>Not yet</template>
                </p>
              </div>
              <button
                v-if="s.open && today.ready && onPhone"
                type="button"
                class="h-9 shrink-0 rounded-md px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                  s.attempts
                    ? 'border border-brand text-brand hover:bg-brand/5'
                    : 'bg-brand text-white hover:bg-brand-dark'
                "
                :aria-label="`${s.attempts ? 'Try again' : 'Check in'} for ${SLOT_LABELS[s.slot]}`"
                @click="startCheckIn(s.slot)"
              >
                {{ s.attempts ? 'Try again' : 'Check in' }}
              </button>
            </li>
          </ul>
        </template>
      </section>

      <!-- Enrolling -->
      <section v-if="enrolling && !checkingIn" :class="card" aria-labelledby="enrol-heading">
        <h2 id="enrol-heading" class="font-serif text-lg font-semibold text-ink">
          {{ enrolled ? 'Take a new selfie' : 'Set up photo check-in' }}
        </h2>
        <p v-if="approved" class="mt-1 text-sm text-ink/70">
          Your current selfie stays in use until your coordinator approves the new one.
        </p>
        <div class="mt-4">
          <FaceEnrolFlow
            submit-label="Send to my coordinator"
            :busy="sending"
            @done="send"
            @cancel="enrolling = false"
          />
        </div>
        <p v-if="sendError" role="alert" class="mt-3 text-sm text-red-700">{{ sendError }}</p>
      </section>

      <template v-else-if="!checkingIn">
        <!-- Status -->
        <section :class="card" aria-labelledby="status-heading">
          <h2 id="status-heading" :class="label">Status</h2>

          <div
            v-if="returned"
            class="mt-3 rounded-md border-l-[3px] border-red-700 bg-red-50 px-3 py-2 text-sm"
          >
            <p class="font-medium text-ink">
              Your coordinator returned your selfie<template v-if="returned.reviewed_at">
                on {{ formatDate(returned.reviewed_at) }}</template
              >.
            </p>
            <p class="mt-0.5 text-ink">{{ returned.review_note }}</p>
          </div>

          <div class="mt-3 grid gap-4 sm:grid-cols-2">
            <div v-if="approved" data-testid="approved-selfie" class="flex gap-3">
              <img
                v-if="photos[approved.id]"
                :src="photos[approved.id]"
                alt="Your approved selfie"
                class="h-24 w-18 shrink-0 rounded object-cover"
              />
              <div class="text-sm">
                <p class="font-medium text-brand">Ready for check-in</p>
                <p class="text-ink/70">
                  Approved<template v-if="approved.reviewed_at">
                    {{ formatDate(approved.reviewed_at) }}</template
                  >
                </p>
              </div>
            </div>

            <div v-if="pending" data-testid="pending-selfie" class="flex gap-3">
              <img
                v-if="photos[pending.id]"
                :src="photos[pending.id]"
                alt="Your selfie waiting for review"
                class="h-24 w-18 shrink-0 rounded object-cover"
              />
              <div class="text-sm">
                <p class="font-medium text-accent-ink">Waiting for your coordinator</p>
                <p class="text-ink/70">
                  Sent<template v-if="pending.submitted_at">
                    {{ formatDate(pending.submitted_at) }}</template
                  >
                </p>
              </div>
            </div>
          </div>

          <p v-if="!enrolled" class="mt-3 text-sm text-ink">
            Not set up. You log your time by hand, and your partner verifies each day.
          </p>

          <button
            type="button"
            class="mt-4 h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="startEnrolling"
          >
            {{ enrolled ? 'Take a new selfie' : returned ? 'Try again' : 'Set up photo check-in' }}
          </button>
        </section>

        <!-- What was agreed, and withdrawing it -->
        <section v-if="enrolled" :class="card" aria-labelledby="consent-heading">
          <h2 id="consent-heading" :class="label">Your consent</h2>
          <p class="mt-1 text-sm text-ink/70">
            Given {{ formatDate((pending ?? approved)!.consented_at) }}.
          </p>
          <details class="mt-3">
            <summary
              class="cursor-pointer text-sm font-medium text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
              What you agreed to
            </summary>
            <div class="mt-3">
              <FaceConsentNotice :version="(pending ?? approved)!.consent_version" />
            </div>
          </details>
          <button
            type="button"
            class="mt-4 h-10 rounded-md border border-red-700/60 px-4 text-sm font-medium text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
            @click="withdrawing = true"
          >
            Withdraw consent and delete my face data
          </button>
        </section>
      </template>
    </template>

    <ConfirmDialog
      v-if="withdrawing"
      title="Withdraw your consent?"
      message="Your selfies and face template are deleted right away. From then on you log your time by hand. You can set up photo check-in again later."
      confirm-label="Withdraw and delete"
      :busy="withdrawBusy"
      :error="withdrawError"
      @cancel="withdrawing = false"
      @confirm="withdraw"
    />
  </div>
</template>
