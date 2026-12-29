<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as checkInApi from '@/api/checkIn'
import { errorMessage } from '@/lib/apiErrors'
import {
  captureSelfie,
  LIVENESS_INSTRUCTIONS,
  LIVENESS_SECONDS,
  livenessTracker,
  loadFaceEngine,
  openFrontCamera,
  type FaceEngine,
} from '@/lib/face'
import { currentPosition, type Position } from '@/lib/location'
import {
  SLOT_LABELS,
  type CheckInChallenge,
  type CheckInResult,
  type CheckInSlotName,
} from '@/types/checkIn'

/**
 * One photo check-in attempt: camera, face check and GPS start together; then the server's
 * random prompt (blink / turn) must be done within LIVENESS_SECONDS; then the selfie is taken by
 * itself once the face is straight and usable, and sent with the position.
 * A prompt not done in time doesn't stop the check-in: it is sent and flagged.
 */
const props = defineProps<{ slotName: CheckInSlotName }>()
const emit = defineEmits<{ done: [result: CheckInResult]; cancel: [] }>()

type Phase = 'starting' | 'prompt' | 'capture' | 'sending' | 'error'

const video = ref<HTMLVideoElement | null>(null)
const phase = ref<Phase>('starting')

// Small screens: bring the preview and its instructions into view together.
const root = ref<HTMLElement | null>(null)
watch(phase, async (now) => {
  if (now !== 'prompt') return
  await nextTick()
  root.value?.scrollIntoView({ block: 'nearest' })
})

const error = ref<string | null>(null)
const hint = ref<string | null>(null)
const ready = ref(false)
const secondsLeft = ref(LIVENESS_SECONDS)
const livenessPassed = ref(false)
const challenge = ref<CheckInChallenge | null>(null)

let stream: MediaStream | null = null
let engine: FaceEngine | null = null
let position: Promise<Position | null> = Promise.resolve(null)
let frameTimer: ReturnType<typeof setTimeout> | undefined
let countdown: ReturnType<typeof setInterval> | undefined
let stopped = false

const instruction = computed(() =>
  challenge.value ? LIVENESS_INSTRUCTIONS[challenge.value.prompt] : '',
)

async function start(): Promise<void> {
  phase.value = 'starting'
  error.value = null
  stopped = false
  livenessPassed.value = false
  try {
    // GPS runs alongside; it's read when the selfie is sent.
    position = currentPosition()
    const [camera, face] = await Promise.all([openFrontCamera(), loadFaceEngine()])
    if (stopped) {
      camera.getTracks().forEach((t) => t.stop())
      return
    }
    stream = camera
    engine = face
    video.value!.srcObject = camera
    await video.value!.play()

    // The prompt's clock starts only now, after the camera and the face check are ready.
    challenge.value = await checkInApi.challenge(props.slotName)
    if (stopped) return
    runPrompt()
  } catch (e) {
    fail(e, 'The check-in could not be started.')
  }
}

function runPrompt(): void {
  const seen = livenessTracker(challenge.value!.prompt)
  phase.value = 'prompt'
  secondsLeft.value = LIVENESS_SECONDS
  hint.value = null
  countdown = setInterval(() => {
    secondsLeft.value -= 1
    if (secondsLeft.value <= 0) toCapture()
  }, 1000)

  // As fast as frames come: a blink is brief.
  const watch = async (): Promise<void> => {
    if (stopped || phase.value !== 'prompt' || !engine || !video.value) return
    try {
      if (video.value.readyState >= 2) {
        const reading = await engine.read(video.value)
        hint.value = reading.pose ? null : (reading.hint ?? 'Keep your face in the oval.')
        if (seen(reading.pose)) {
          livenessPassed.value = true
          toCapture()
          return
        }
      }
    } catch {
      // A dropped frame; read the next one.
    }
    frameTimer = setTimeout(() => void watch(), 0)
  }
  void watch()
}

/** Wait for a straight, usable face, then take the selfie by itself. */
function toCapture(): void {
  if (phase.value !== 'prompt') return
  clearInterval(countdown)
  clearTimeout(frameTimer)
  phase.value = 'capture'
  hint.value = 'Now look straight at the camera.'
  ready.value = false

  const look = async (): Promise<void> => {
    if (stopped || phase.value !== 'capture' || !engine || !video.value) return
    try {
      if (video.value.readyState >= 2) {
        const reading = await engine.read(video.value)
        ready.value = reading.ok
        if (reading.ok) {
          const shot = await captureSelfie(video.value, engine)
          if (!('hint' in shot)) {
            URL.revokeObjectURL(shot.previewUrl)
            return void send(shot.capture)
          }
          hint.value = shot.hint
        } else {
          hint.value = reading.hint
        }
      }
    } catch {
      // A dropped frame; read the next one.
    }
    frameTimer = setTimeout(() => void look(), 250)
  }
  void look()
}

async function send(capture: Parameters<typeof checkInApi.attempt>[0]['capture']): Promise<void> {
  phase.value = 'sending'
  stopCamera()
  try {
    const result = await checkInApi.attempt({
      token: challenge.value!.token,
      slot: props.slotName,
      capture,
      livenessPassed: livenessPassed.value,
      position: await position,
    })
    emit('done', result)
  } catch (e) {
    fail(e, 'Your check-in could not be sent.')
  }
}

function fail(e: unknown, fallback: string): void {
  stopCamera()
  phase.value = 'error'
  // Camera / model errors carry a message for the user; request errors go through errorMessage.
  error.value =
    e instanceof Error && !axios.isAxiosError(e) && e.message
      ? e.message
      : errorMessage(e, fallback)
}

function stopCamera(): void {
  stopped = true
  clearInterval(countdown)
  clearTimeout(frameTimer)
  stream?.getTracks().forEach((t) => t.stop())
  stream = null
}

onMounted(start)
onBeforeUnmount(stopCamera)
</script>

<template>
  <div ref="root" class="scroll-mt-4 scroll-mb-24 space-y-3">
    <p class="text-sm text-ink/70">
      Checking in for <strong class="text-ink">{{ SLOT_LABELS[slotName] }}</strong
      >. Your time is taken from the server when the selfie is sent.
    </p>

    <div
      v-show="phase !== 'error' && phase !== 'sending'"
      class="relative mx-auto aspect-[3/4] w-full max-w-xs overflow-hidden max-lg:max-w-[clamp(12rem,44dvh,20rem)] rounded-lg bg-ink"
    >
      <!-- Mirrored like a mirror; the stored photo is not. -->
      <video
        ref="video"
        class="size-full -scale-x-100 object-cover"
        playsinline
        muted
        aria-label="Camera preview"
      />
      <div
        v-if="phase === 'prompt' || phase === 'capture'"
        aria-hidden="true"
        class="pointer-events-none absolute inset-x-[18%] top-[14%] bottom-[22%] rounded-[50%] border-[3px] transition-colors"
        :class="phase === 'capture' && ready ? 'border-brand' : 'border-white/70'"
      />
      <p
        v-if="phase === 'starting'"
        class="absolute inset-0 grid place-items-center px-6 text-center text-sm text-white/90"
      >
        Starting the camera and finding your location…
      </p>
    </div>

    <div v-if="phase === 'prompt'" role="status" aria-live="assertive" class="text-center">
      <p data-testid="liveness-prompt" class="font-serif text-lg font-semibold text-ink">
        {{ instruction }}
      </p>
      <p class="mt-1 font-mono text-sm text-ink/70">
        {{ secondsLeft }} s left<template v-if="hint"> · {{ hint }}</template>
      </p>
    </div>

    <p
      v-else-if="phase === 'capture'"
      role="status"
      aria-live="polite"
      class="min-h-5 text-center text-sm font-medium"
      :class="ready ? 'text-brand' : 'text-ink'"
    >
      <template v-if="!livenessPassed"
        >Time’s up for the prompt; this check-in will be flagged.
      </template>
      {{ hint }}
    </p>

    <p v-else-if="phase === 'sending'" role="status" class="py-6 text-center text-sm text-ink/70">
      Sending your check-in…
    </p>

    <div
      v-if="phase === 'error'"
      role="alert"
      class="rounded-md border border-red-700/30 bg-red-50 px-3 py-2.5 text-sm text-red-800"
    >
      <p>{{ error }}</p>
      <button
        type="button"
        class="mt-2 rounded border border-red-700 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
        @click="start"
      >
        Try again
      </button>
    </div>

    <button
      type="button"
      :disabled="phase === 'sending'"
      class="h-10 w-full rounded-md border border-ink/25 px-3 text-sm font-medium text-ink hover:border-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
      @click="emit('cancel')"
    >
      Cancel
    </button>
  </div>
</template>
