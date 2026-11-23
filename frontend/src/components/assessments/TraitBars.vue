<script setup lang="ts">
import { computed } from 'vue'
import { TRAITS, TRAIT_LABELS, type Trait, type TraitResult } from '@/types/assessments'

/**
 * Five horizontal 0–100 bars, one per Big Five trait, with the plain-language band.
 * `highlight` marks traits a partner prefers. Informational only.
 */
const props = withDefaults(
  defineProps<{
    results: TraitResult[] | null
    highlight?: Trait[]
    compact?: boolean
  }>(),
  { highlight: () => [], compact: false },
)

const BAND_LABELS = { low: 'Low', average: 'Average', high: 'High' } as const

const rows = computed(() =>
  TRAITS.map((trait) => {
    const r = props.results?.find((x) => x.trait === trait) ?? null
    return {
      trait,
      label: TRAIT_LABELS[trait],
      percent: r?.percent ?? null,
      band: r?.band ? BAND_LABELS[r.band] : 'Not answered',
      highlighted: props.highlight.includes(trait),
    }
  }),
)
</script>

<template>
  <ul :class="compact ? 'space-y-1' : 'space-y-2.5'">
    <li v-for="row in rows" :key="row.trait">
      <div
        class="flex items-baseline justify-between gap-2"
        :class="compact ? 'text-xs' : 'text-sm'"
      >
        <span :class="row.highlighted ? 'font-semibold text-brand' : 'text-ink'">
          {{ row.label }}
          <span
            v-if="row.highlighted"
            class="ml-1 rounded bg-accent/20 px-1 text-[10.5px] font-medium text-accent-ink"
            >preferred</span
          >
        </span>
        <span class="font-mono text-xs text-ink/70">
          {{ row.band
          }}<template v-if="row.percent !== null"> · {{ Math.round(row.percent) }}</template>
        </span>
      </div>
      <div
        role="meter"
        :aria-label="`${row.label}: ${row.band}`"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="row.percent ?? undefined"
        :aria-valuetext="
          row.percent === null ? 'Not answered' : `${Math.round(row.percent)} of 100, ${row.band}`
        "
        class="mt-1 overflow-hidden rounded-full bg-ink/10"
        :class="compact ? 'h-1.5' : 'h-2'"
      >
        <div
          class="h-full rounded-full"
          :class="row.highlighted ? 'bg-brand' : 'bg-brand/55'"
          :style="{ width: `${row.percent ?? 0}%` }"
        />
      </div>
    </li>
  </ul>
</template>
