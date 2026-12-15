<script setup lang="ts">
import type { WeeklyReport } from '@/types/monitoring'

/** Read-only tasks and learnings of a weekly report (its hours come from the DTR). */
defineProps<{ report: WeeklyReport }>()
</script>

<template>
  <div class="space-y-3">
    <div>
      <p class="font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase">
        Tasks
      </p>
      <p class="mt-0.5 text-sm whitespace-pre-line text-ink">
        {{ report.tasks ?? 'Not written yet.' }}
      </p>
    </div>
    <div v-if="report.learnings">
      <p class="font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase">
        Learnings
      </p>
      <p class="mt-0.5 text-sm whitespace-pre-line text-ink">{{ report.learnings }}</p>
    </div>
  </div>
</template>
