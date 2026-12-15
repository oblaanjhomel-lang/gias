<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import FaceCamera from '@/components/face/FaceCamera.vue'
import FaceConsentNotice from '@/components/face/FaceConsentNotice.vue'
import { FACE_CONSENT_VERSION, type FaceCapture } from '@/types/face'

/**
 * Photo check-in enrolment: consent → selfie → "Use this selfie". Emits the capture; the
 * parent sends it (registration form, or the student's Photo check-in page).
 */
defineProps<{ submitLabel?: string; busy?: boolean }>()
const emit = defineEmits<{ done: [capture: FaceCapture, previewUrl: string]; cancel: [] }>()

const step = ref<'consent' | 'camera' | 'preview'>('consent')
const agreed = ref(false)
const consentError = ref<string | null>(null)
const capture = ref<FaceCapture | null>(null)
const preview = ref<string | null>(null)

function toCamera(): void {
  if (!agreed.value) {
    consentError.value = 'Tick the box to agree first.'
    return
  }
  consentError.value = null
  step.value = 'camera'
}

function onCaptured(result: FaceCapture, url: string): void {
  if (preview.value) URL.revokeObjectURL(preview.value)
  capture.value = result
  preview.value = url
  step.value = 'preview'
}

function retake(): void {
  step.value = 'camera'
}

// The parent owns the preview URL it was given; revoke only one that was never handed over.
let handedOver = false
function finish(): void {
  if (!capture.value || !preview.value) return
  handedOver = true
  emit('done', capture.value, preview.value)
}
onBeforeUnmount(() => {
  if (preview.value && !handedOver) URL.revokeObjectURL(preview.value)
})
</script>

<template>
  <div class="space-y-4">
    <template v-if="step === 'consent'">
      <FaceConsentNotice :version="FACE_CONSENT_VERSION" />
      <label class="flex cursor-pointer items-start gap-2.5 text-sm text-ink">
        <input
          v-model="agreed"
          type="checkbox"
          class="mt-0.5 size-4 shrink-0 accent-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          :aria-invalid="consentError ? 'true' : undefined"
          aria-describedby="face-consent-error"
        />
        I agree to GIAS collecting and using my selfie and face template for photo check-in, as
        described above.
      </label>
      <p id="face-consent-error" role="alert" class="text-sm text-red-700">{{ consentError }}</p>
      <div class="flex gap-2">
        <button
          type="button"
          class="h-10 flex-1 rounded-md border border-ink/25 px-3 text-sm font-medium text-ink hover:border-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          @click="emit('cancel')"
        >
          Not now
        </button>
        <button
          type="button"
          class="h-10 flex-1 rounded-md bg-brand px-3 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          @click="toCamera"
        >
          Continue to camera
        </button>
      </div>
    </template>

    <FaceCamera v-else-if="step === 'camera'" @captured="onCaptured" @cancel="emit('cancel')" />

    <template v-else-if="preview">
      <img
        :src="preview"
        alt="Your selfie"
        class="mx-auto aspect-[3/4] w-full max-w-xs rounded-lg object-cover"
      />
      <div class="flex gap-2">
        <button
          type="button"
          :disabled="busy"
          class="h-10 flex-1 rounded-md border border-ink/25 px-3 text-sm font-medium text-ink hover:border-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
          @click="retake"
        >
          Retake
        </button>
        <button
          type="button"
          :disabled="busy"
          class="h-10 flex-1 rounded-md bg-brand px-3 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
          @click="finish"
        >
          {{ busy ? 'Sending…' : (submitLabel ?? 'Use this selfie') }}
        </button>
      </div>
    </template>
  </div>
</template>
