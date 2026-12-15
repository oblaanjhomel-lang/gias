<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { photoUrl } from '@/api/faceEnrolment'

/** A face enrolment's selfie, fetched with the session (never a public URL). */
const props = defineProps<{ enrolmentId: number; alt: string }>()

const url = ref<string | null>(null)
const failed = ref(false)

onMounted(async () => {
  try {
    url.value = await photoUrl(props.enrolmentId)
  } catch {
    failed.value = true
  }
})
onBeforeUnmount(() => {
  if (url.value) URL.revokeObjectURL(url.value)
})
</script>

<template>
  <img v-if="url" :src="url" :alt="alt" class="h-28 w-21 shrink-0 rounded object-cover" />
  <div
    v-else
    class="grid h-28 w-21 shrink-0 place-items-center rounded bg-ink/5 px-1 text-center text-xs text-ink/60"
  >
    {{ failed ? 'Photo unavailable' : 'Loading…' }}
  </div>
</template>
