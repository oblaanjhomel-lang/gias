<script setup lang="ts">
import { computed } from 'vue'
import DtrVerificationChip from '@/components/monitoring/DtrVerificationChip.vue'
import { formatDate, formatMinutes } from '@/lib/format'
import type { DtrEntry } from '@/types/monitoring'

/**
 * Read-only Daily Time Record (Revision R5): one row per logged day with AM / PM arrival and
 * departure, hours, remarks, "Late entry" and the day's verification (Verified / Flagged, with
 * the supervisor's note). Partner review, monitoring, student month.
 */
const props = withDefaults(
  defineProps<{ entries: DtrEntry[]; caption?: string; emptyText?: string }>(),
  { caption: 'Daily Time Record', emptyText: 'No days logged.' },
)

const totalMinutes = computed(() => props.entries.reduce((sum, e) => sum + e.minutes, 0))
const dash = (value: string | null) => value ?? '—'

const time =
  'py-2 pr-2 font-mono text-ink max-sm:order-2 max-sm:p-0 max-sm:before:block max-sm:before:font-sans max-sm:before:text-[10.5px] max-sm:before:text-ink/70 max-sm:before:content-[attr(data-label)]'
</script>

<template>
  <!-- Phones: each day is a stacked block instead of a wide row. -->
  <div class="relative overflow-x-auto">
    <table class="w-full text-left text-sm max-sm:block">
      <caption class="sr-only">
        {{
          caption
        }}
      </caption>
      <thead class="max-sm:hidden font-mono text-[10.5px] tracking-[0.06em] text-ink/70 uppercase">
        <tr class="border-b border-ink/10">
          <th scope="col" class="py-2 pr-3 font-medium">Date</th>
          <th scope="col" class="py-2 pr-2 font-medium">AM in</th>
          <th scope="col" class="py-2 pr-2 font-medium">AM out</th>
          <th scope="col" class="py-2 pr-2 font-medium">PM in</th>
          <th scope="col" class="py-2 pr-2 font-medium">PM out</th>
          <th scope="col" class="py-2 pr-3 text-right font-medium">Hours</th>
          <th scope="col" class="py-2 font-medium">Remarks</th>
        </tr>
      </thead>
      <tbody class="max-sm:block">
        <tr v-if="!entries.length" class="max-sm:block">
          <td colspan="7" class="max-sm:block py-5 text-center text-ink/70">{{ emptyText }}</td>
        </tr>
        <tr
          v-for="entry in entries"
          :key="entry.date"
          class="border-b border-ink/10 align-top max-sm:grid max-sm:grid-cols-4 max-sm:gap-x-2 max-sm:gap-y-1.5 max-sm:py-2.5"
        >
          <td class="py-2 pr-3 whitespace-nowrap text-ink max-sm:col-span-3 max-sm:p-0">
            <span class="font-mono text-xs text-ink/70">{{ entry.weekday }}</span>
            {{ formatDate(entry.date) }}
          </td>
          <td data-label="AM in" :class="time">{{ dash(entry.am_in) }}</td>
          <td data-label="AM out" :class="time">{{ dash(entry.am_out) }}</td>
          <td data-label="PM in" :class="time">{{ dash(entry.pm_in) }}</td>
          <td data-label="PM out" :class="time">{{ dash(entry.pm_out) }}</td>
          <td
            class="py-2 pr-3 text-right font-mono whitespace-nowrap text-ink max-sm:order-1 max-sm:p-0"
          >
            {{ formatMinutes(entry.minutes) }}
          </td>
          <td class="py-2 text-ink/80 max-sm:order-3 max-sm:col-span-4 max-sm:p-0">
            <DtrVerificationChip :state="entry.verification" class="mr-1" />
            <span
              v-if="entry.late_entry"
              class="mr-1 inline-block rounded-full bg-accent/20 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-accent-ink"
              title="Logged more than 3 days after this day"
              >Late entry</span
            >
            {{ entry.remarks }}
            <p v-if="entry.flag_note" class="mt-1 text-xs text-red-800">
              Supervisor: {{ entry.flag_note }}
            </p>
          </td>
        </tr>
      </tbody>
      <tfoot v-if="entries.length" class="max-sm:block">
        <tr class="max-sm:flex max-sm:justify-between">
          <th scope="row" colspan="5" class="pt-2 pr-3 text-right text-sm font-medium text-ink">
            Total
          </th>
          <td
            class="pt-2 pr-3 text-right font-mono font-medium whitespace-nowrap text-brand max-sm:pr-0"
          >
            {{ formatMinutes(totalMinutes) }}
          </td>
          <td class="max-sm:hidden" />
        </tr>
      </tfoot>
    </table>
  </div>
</template>
