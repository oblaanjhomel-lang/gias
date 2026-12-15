<script setup lang="ts">
import type { DtrVerification } from '@/types/monitoring'

/** A DTR day's optional daily verification: "Verified" or "Flagged" (pending shows nothing). */
defineProps<{ state?: DtrVerification }>()
</script>

<template>
  <span
    v-if="state === 'verified'"
    class="inline-block rounded-full bg-brand/10 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-brand"
    title="Verified by the on-site supervisor"
    >✓ Verified</span
  >
  <span
    v-else-if="state === 'flagged'"
    class="inline-block rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-red-800"
    title="Flagged by the on-site supervisor for correction"
    >Flagged</span
  >
</template>
