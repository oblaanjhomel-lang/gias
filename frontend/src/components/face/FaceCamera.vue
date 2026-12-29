<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { captureSelfie, loadFaceEngine, openFrontCamera, type FaceEngine } from '@/lib/face'
import type { FaceCapture } from '@/types/face'

/**
 * Front camera with live guidance; "Take selfie" is enabled while the face is usable. The face
 * is read again from the frozen frame, so the template matches the photo.
 */
const emit = defineEmits<{ captured: [capture: FaceCapture, previewUrl: string]; cancel: [] }>()

const video = ref<HTMLVideoElement | null>(null)
const phase = ref<'starting' | 'live' | 'error'>('starting')

// Small screens: bring the preview and its instructions into view together.
const root = ref<HTMLElement | null>(null)
watch(phase, async (now) => {
  if (now !== 'live') return
  await nextTick()
  root.value?.scrollIntoView({ block: 'nearest' })
})

const error = ref<string | null>(null)
const hint = ref<string | null>('Looking for your face…')
const ready = ref(false)
const capturing = ref(false)

let stream: MediaStream | null = null
let engine: FaceEngine | null = null
let timer: ReturnType<typeof setTimeout> | undefined
let stopped = false

/** Read about four frames a second: enough for guidance, light on the phone. */
const READ_EVERY_MS = 250

async function start(): Promise<void> {
  phase.value = 'starting'
  error.value = null
  try {
    // In parallel: the camera prompt and the (first-time, ~12 MB) model download.
    const [camera, face] = await Promise.all([openFrontCamera(), loadFaceEngine()])
    if (stopped) {
      camera.getTracks().forEach((t) => t.stop())
      return
    }
    stream = camera
    engine = face
    video.value!.srcObject = camera
    await video.value!.play()
    phase.value = 'live'
    loop()
  } catch (e) {
    phase.value = 'error'
    error.value =
      e instanceof Error && e.message ? e.message : 'The face check could not be started.'
  }
}

async function loop(): Promise<void> {
  if (stopped || !engine || !video.value || capturing.value) return
  try {
    if (video.value.readyState >= 2) {
      const reading = await engine.read(video.value)
      ready.value = reading.ok
      hint.value = reading.ok ? 'Looks good. Hold still and take your selfie.' : reading.hint
    }
  } catch {
    // A dropped frame; try the next one.
  }
  timer = setTimeout(() => void loop(), READ_EVERY_MS)
}

async function take(): Promise<void> {
  if (!engine || !video.value) return
  capturing.value = true
  clearTimeout(timer)
  try {
    const result = await captureSelfie(video.value, engine)
    if ('hint' in result) {
      ready.value = false
      hint.value = result.hint
      return
    }
    stop()
    emit('captured', result.capture, result.previewUrl)
  } finally {
    capturing.value = false
    if (!stopped) loop()
  }
}

function stop(): void {
  stopped = true
  clearTimeout(timer)
  stream?.getTracks().forEach((t) => t.stop())
  stream = null
}

onMounted(start)
onBeforeUnmount(stop)

function retry(): void {
  stopped = false
  void start()
}
</script>

<template>
  <div ref="root" class="scroll-mt-4 scroll-mb-24 space-y-3">
    <div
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
      <!-- Face guide -->
      <div
        v-if="phase === 'live'"
        aria-hidden="true"
        class="pointer-events-none absolute inset-x-[18%] top-[14%] bottom-[22%] rounded-[50%] border-[3px] transition-colors"
        :class="ready ? 'border-brand' : 'border-white/70'"
      />
      <p
        v-if="phase === 'starting'"
        class="absolute inset-0 grid place-items-center px-6 text-center text-sm text-white/90"
      >
        Starting the camera… The first time, the face check takes a moment to download.
      </p>
    </div>

    <p
      v-if="phase === 'live'"
      role="status"
      aria-live="polite"
      class="min-h-5 text-center text-sm font-medium"
      :class="ready ? 'text-brand' : 'text-ink'"
    >
      {{ hint }}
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
        @click="retry"
      >
        Try again
      </button>
    </div>

    <div class="flex gap-2">
      <button
        type="button"
        class="h-10 flex-1 rounded-md border border-ink/25 px-3 text-sm font-medium text-ink hover:border-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        @click="emit('cancel')"
      >
        Cancel
      </button>
      <button
        type="button"
        :disabled="phase !== 'live' || !ready || capturing"
        class="h-10 flex-1 rounded-md bg-brand px-3 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
        @click="take"
      >
        {{ capturing ? 'Checking…' : 'Take selfie' }}
      </button>
    </div>
  </div>
</template>
