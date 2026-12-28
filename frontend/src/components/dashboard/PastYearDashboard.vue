<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import StatCard from '@/components/charts/StatCard.vue'
import TableCard from '@/components/dashboard/TableCard.vue'
import { roleHome } from '@/config/roles'
import { plural } from '@/lib/format'
import type { PastYearDashboard } from '@/types/dashboard'

/** Admin, dean and coordinator: how a past school year ended. */
const props = defineProps<{ data: PastYearDashboard }>()
const base = computed(() => roleHome[props.data.role])

const finishedNote = computed(() => {
  const { withdrawn, ongoing } = props.data.stats
  const parts = [`${withdrawn} withdrawn`]
  if (ongoing > 0) parts.unshift(`${ongoing} still on OJT`)
  return parts.join(' · ')
})
const rating = (value: number | null): string => value?.toFixed(2) ?? '—'

const headRow = 'border-b border-ink/15 font-mono text-[11px] tracking-wider text-ink/65 uppercase'
const number = 'py-2.5 text-right font-mono text-[13px]'
</script>

<template>
  <div class="mx-auto flex max-w-[1200px] flex-col gap-6">
    <header>
      <h1 class="font-serif text-[28px] leading-tight font-semibold text-ink">
        {{ data.past_year }}
      </h1>
      <p class="mt-1.5 max-w-3xl text-[15px] text-ink/75">
        {{ data.stats.placed }} of {{ plural(data.stats.students, 'student') }} had an OJT placement
        this school year.
      </p>
    </header>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <StatCard
        label="Students"
        :value="data.stats.students"
        :note="`${data.stats.placed} placed`"
      />
      <StatCard label="Finished OJT" :value="data.stats.finished" :note="finishedNote" />
      <StatCard
        label="Host partners"
        :value="data.stats.partners"
        note="Hosted at least one intern"
      />
      <StatCard
        label="Average final rating"
        :value="rating(data.stats.avg_final_rating)"
        :note="data.stats.avg_final_descriptor ?? 'No reviewed final evaluations'"
      />
    </div>

    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
      <TableCard
        title="Interns by partner"
        subtitle="Partners that hosted the most interns"
        :link-to="`${base}/map`"
      >
        <p v-if="!data.by_partner.length" class="py-4 text-sm text-ink/65">
          No placements this school year.
        </p>
        <table v-else class="w-full text-left text-sm">
          <thead>
            <tr :class="headRow">
              <th scope="col" class="py-2 font-medium">Partner</th>
              <th scope="col" class="py-2 text-right font-medium">Interns</th>
              <th scope="col" class="py-2 text-right font-medium">Avg final</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data.by_partner" :key="row.id" class="border-b border-ink/5">
              <th scope="row" class="py-2.5 font-normal">
                <RouterLink
                  :to="`${base}/partners/${row.id}`"
                  class="text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                  {{ row.company }}
                </RouterLink>
                <span class="block text-[12.5px] text-ink/60">{{ row.city }}</span>
              </th>
              <td :class="number">{{ row.interns }}</td>
              <td :class="number">{{ rating(row.avg_final_rating) }}</td>
            </tr>
          </tbody>
        </table>
      </TableCard>

      <TableCard title="By program" subtitle="Students, and how their OJT went">
        <p v-if="!data.by_program.length" class="py-4 text-sm text-ink/65">
          No students this school year.
        </p>
        <table v-else class="w-full text-left text-sm">
          <thead>
            <tr :class="headRow">
              <th scope="col" class="py-2 font-medium">Program</th>
              <th scope="col" class="py-2 text-right font-medium">Students</th>
              <th scope="col" class="py-2 text-right font-medium">Placed</th>
              <th scope="col" class="py-2 text-right font-medium">Finished</th>
              <th scope="col" class="py-2 text-right font-medium">Avg final</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data.by_program" :key="row.code" class="border-b border-ink/5">
              <th
                scope="row"
                class="py-2.5 font-mono text-[13px] font-medium text-ink"
                :title="row.name"
              >
                {{ row.code }}
              </th>
              <td :class="number">{{ row.students }}</td>
              <td :class="number">{{ row.placed }}</td>
              <td :class="number">{{ row.finished }}</td>
              <td :class="number">{{ rating(row.avg_final_rating) }}</td>
            </tr>
          </tbody>
        </table>
      </TableCard>
    </div>
  </div>
</template>
