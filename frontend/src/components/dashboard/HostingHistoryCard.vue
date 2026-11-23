<script setup lang="ts">
import { onMounted, ref } from 'vue'
import * as dashboardApi from '@/api/dashboard'
import TableCard from '@/components/dashboard/TableCard.vue'
import { errorMessage } from '@/lib/apiErrors'
import type { HostingHistory } from '@/types/dashboard'

/** Partner dashboard (Revision R3): interns hosted per term and program, counts only. */
const history = ref<HostingHistory | null>(null)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    history.value = await dashboardApi.hostingHistory()
  } catch (e) {
    error.value = errorMessage(e, 'Could not load your hosting history.')
  }
})

const th = 'py-2 font-medium'
const num = 'py-2.5 text-right font-mono text-[13px]'
</script>

<template>
  <TableCard title="Hosting history" subtitle="Last 8 academic terms, newest first">
    <p v-if="error" role="alert" class="py-4 text-sm text-red-800">{{ error }}</p>
    <p v-else-if="!history" class="py-4 text-sm text-ink/65">Loading…</p>
    <p v-else-if="!history.rows.length" class="py-4 text-sm text-ink/65">
      You haven’t hosted interns in the last 8 terms.
    </p>
    <table v-else class="w-full text-left text-sm">
      <caption class="sr-only">
        Interns hosted per academic term and program
      </caption>
      <thead>
        <tr
          class="border-b border-ink/15 font-mono text-[11px] tracking-wider text-ink/65 uppercase"
        >
          <th scope="col" :class="th">Term</th>
          <th scope="col" :class="th">Program</th>
          <th scope="col" :class="[th, 'text-right']">Hosted</th>
          <th scope="col" :class="[th, 'text-right']">Completed</th>
          <th scope="col" :class="[th, 'text-right']">Withdrawn</th>
          <th scope="col" :class="[th, 'text-right']">Active</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="row in history.rows"
          :key="`${row.term_key}-${row.program.code}`"
          class="border-b border-ink/5"
        >
          <th scope="row" class="py-2.5 pr-3 font-normal text-ink">{{ row.term_label }}</th>
          <td class="py-2.5 pr-3 font-mono text-[12px] text-ink/80">
            <abbr :title="row.program.name" class="no-underline">{{ row.program.code }}</abbr>
          </td>
          <td :class="num">{{ row.hosted }}</td>
          <td :class="num">{{ row.completed }}</td>
          <td :class="num">{{ row.withdrawn }}</td>
          <td :class="num">{{ row.active }}</td>
        </tr>
      </tbody>
      <tfoot>
        <tr class="border-t border-ink/20 font-medium">
          <th scope="row" colspan="2" class="py-2.5 text-ink">Total</th>
          <td :class="num">{{ history.totals.hosted }}</td>
          <td :class="num">{{ history.totals.completed }}</td>
          <td :class="num">{{ history.totals.withdrawn }}</td>
          <td :class="num">{{ history.totals.active }}</td>
        </tr>
      </tfoot>
    </table>
    <p class="mt-2 text-xs text-ink/65">
      Counts only. Interns’ records leave your account when their OJT closes.
    </p>
  </TableCard>
</template>
