<script setup lang="ts">
import { useViewedYearStore } from '@/stores/viewedYear'

/** Top bar: the school year every student and OJT page shows. */
const years = useViewedYearStore()

function onChange(event: Event): void {
  const ayStart = Number((event.target as HTMLSelectElement).value)
  years.select(ayStart === years.current?.ay_start ? null : ayStart)
}
</script>

<template>
  <select
    v-if="years.current"
    aria-label="Viewing school year"
    :value="years.past ?? years.current.ay_start"
    class="h-9 rounded-md border bg-white px-2 text-sm font-medium text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-brand"
    :class="years.isPast ? 'border-accent bg-accent/10' : 'border-ink/20'"
    @change="onChange"
  >
    <option v-for="year in years.options" :key="year.ay_start" :value="year.ay_start">
      {{ year.label }}{{ year.is_current ? ' (current)' : '' }}
    </option>
  </select>
</template>
