<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import * as placementsApi from '@/api/placements'
import * as programsApi from '@/api/programs'
import { errorMessage } from '@/lib/apiErrors'
import { formatDate } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { PaginationMeta, Program } from '@/types/accounts'
import {
  ALGORITHM_LABELS,
  type PlacementHistoryRow,
  type PlacementMethodUsed,
} from '@/types/recommendations'

/** The Recommendations page of a past school year: who was placed where, and how. */
const auth = useAuthStore()
const years = useViewedYearStore()

const rows = ref<PlacementHistoryRow[]>([])
const meta = ref<PaginationMeta | null>(null)
const programs = ref<Program[]>([])
const programId = ref('')
const search = ref('')
const loading = ref(true)
const error = ref<string | null>(null)

/** Drops responses from superseded requests (fast typing). */
let latest = 0
async function load(page = 1): Promise<void> {
  const request = ++latest
  loading.value = true
  error.value = null
  try {
    const result = await placementsApi.history({
      search: search.value.trim(),
      program_id: programId.value,
      page,
    })
    if (request !== latest) return
    rows.value = result.data
    meta.value = result.meta
  } catch (e) {
    if (request === latest) error.value = errorMessage(e, 'Could not load the placements.')
  } finally {
    if (request === latest) loading.value = false
  }
}

onMounted(async () => {
  void load()
  if (auth.isAdminLevel) programs.value = await programsApi.listManaged().catch(() => [])
})
watch(programId, () => void load())

let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), 300)
})
onBeforeUnmount(() => clearTimeout(timer))

const METHODS: Record<PlacementMethodUsed, string> = {
  ...ALGORITHM_LABELS,
  random: 'Random draw',
  preference: 'Student preference',
  manual: 'Manual',
}
const methodText = (p: NonNullable<PlacementHistoryRow['placement']>): string =>
  p.method === null
    ? 'Not recorded'
    : METHODS[p.method] + (p.rank === null ? '' : ` · ranked #${p.rank}`)

const allProgramsLabel = computed(() =>
  auth.user?.institute ? `All ${auth.user.institute.code} programs` : 'All programs',
)
const field =
  'h-10 rounded-md border border-ink/25 bg-white px-3 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-brand'
const pageButton =
  'h-9 rounded-md border border-ink/20 px-3 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-40'
const th = 'px-4 py-2.5 font-medium'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">
        Placements in {{ years.pastLabel }}
      </h1>
      <p class="mt-1 text-sm text-ink/70">
        Every student of that school year, where they were placed and by which method.
      </p>
    </div>

    <div role="alert">
      <p
        v-if="error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ error }}
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <input
        v-model="search"
        type="search"
        aria-label="Search placements"
        placeholder="Search name, student no., company"
        class="w-72 placeholder:text-ink/50"
        :class="field"
      />
      <select v-if="auth.isAdminLevel" v-model="programId" aria-label="Program" :class="field">
        <option value="">{{ allProgramsLabel }}</option>
        <option v-for="p in programs" :key="p.id" :value="String(p.id)">{{ p.code }}</option>
      </select>
    </div>

    <section class="rounded-[9px] border border-ink/10 bg-white" :aria-busy="loading">
      <div class="overflow-x-auto" :class="loading && rows.length ? 'opacity-60' : ''">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            Placements in
            {{
              years.pastLabel
            }}
          </caption>
          <thead
            class="bg-canvas/60 font-mono text-[10.5px] tracking-[0.06em] text-ink/70 uppercase"
          >
            <tr>
              <th scope="col" :class="th">Student</th>
              <th scope="col" :class="th">Industry Partner</th>
              <th scope="col" :class="th">Placed by</th>
              <th scope="col" :class="th">Started</th>
              <th scope="col" :class="th">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-ink/10">
            <tr v-if="!rows.length">
              <td colspan="5" class="px-4 py-8 text-center text-ink/70">
                {{
                  loading
                    ? 'Loading placements…'
                    : search || programId
                      ? 'No students match these filters.'
                      : 'No students this school year.'
                }}
              </td>
            </tr>
            <tr v-for="row in rows" :key="row.id">
              <th scope="row" class="px-4 py-3 font-medium text-ink">
                {{ row.name }}
                <span class="block text-xs font-normal text-ink/70">
                  {{ row.program ?? '—' }} · {{ row.student_number }}
                </span>
              </th>
              <template v-if="row.placement">
                <td class="px-4 py-3 text-ink">
                  {{ row.placement.company_name }}
                  <span class="block text-xs text-ink/70">{{ row.placement.city }}</span>
                </td>
                <td class="px-4 py-3 text-ink/80">{{ methodText(row.placement) }}</td>
                <td class="px-4 py-3 text-ink/80">{{ formatDate(row.placement.start_date) }}</td>
                <td class="px-4 py-3 text-ink/80 capitalize">{{ row.placement.status }}</td>
              </template>
              <td v-else colspan="4" class="px-4 py-3 text-ink/70">Not placed</td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav
        v-if="meta && meta.last_page > 1"
        aria-label="Pagination"
        class="flex items-center justify-between gap-3 border-t border-ink/10 px-4 py-3 text-sm"
      >
        <p class="text-ink/70">Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }}</p>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="meta.current_page <= 1 || loading"
            :class="pageButton"
            @click="load(meta.current_page - 1)"
          >
            Previous
          </button>
          <span class="font-mono text-xs text-ink/70">
            Page {{ meta.current_page }} of {{ meta.last_page }}
          </span>
          <button
            type="button"
            :disabled="meta.current_page >= meta.last_page || loading"
            :class="pageButton"
            @click="load(meta.current_page + 1)"
          >
            Next
          </button>
        </div>
      </nav>
    </section>
  </div>
</template>
