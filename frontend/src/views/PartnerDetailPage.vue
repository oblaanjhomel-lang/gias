<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import * as partnersApi from '@/api/partners'
import StatusPill from '@/components/StatusPill.vue'
import { errorMessage } from '@/lib/apiErrors'
import { formatDate } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { PartnerDetail } from '@/types/accounts'

/** /{role}/partners/:id, opened from a company name on the GIS map. The API decides what each role sees. */
const props = defineProps<{ partnerId: number }>()

const auth = useAuthStore()
/** In a past school year the page shows that year's interns. */
const years = useViewedYearStore()
const partner = ref<PartnerDetail | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  partner.value = null
  try {
    partner.value = await partnersApi.detail(props.partnerId)
  } catch (e) {
    error.value = errorMessage(e, 'Could not load this partner.')
  } finally {
    loading.value = false
  }
}
watch(() => props.partnerId, load, { immediate: true })

const mapLink = computed(() => ({
  path: `${auth.homeRoute}/map`,
  query: partner.value?.located ? { partner: partner.value.id } : {},
}))
const filledPercent = computed(() => {
  const p = partner.value
  return p && p.intern_slots > 0 ? Math.min(100, (p.filled / p.intern_slots) * 100) : 0
})
/** Interns placed here from programs this dean or coordinator doesn't handle. */
const otherInterns = computed(() =>
  partner.value?.interns
    ? partner.value.filled - partner.value.interns.filter((i) => i.status !== 'withdrawn').length
    : 0,
)

const card = 'rounded-[10px] border border-ink/10 bg-white p-5'
const heading = 'font-serif text-lg font-semibold text-ink'
const label = 'font-mono text-[10.5px] font-medium tracking-[0.08em] text-ink/70 uppercase'
const link =
  'rounded text-sm font-medium text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand'
</script>

<template>
  <div class="space-y-5">
    <RouterLink :to="mapLink" :class="[link, 'inline-block']">
      <span aria-hidden="true">←</span> Back to map
    </RouterLink>

    <p v-if="loading" role="status" class="text-sm text-ink/70">Loading…</p>

    <div
      v-else-if="error"
      role="alert"
      class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      <p>{{ error }}</p>
      <button type="button" class="mt-2 font-medium underline" @click="load">Retry</button>
    </div>

    <template v-else-if="partner">
      <header>
        <p class="font-mono text-[10.5px] font-medium tracking-[0.08em] text-accent-ink uppercase">
          Industry Partner
        </p>
        <div class="mt-1 flex flex-wrap items-center gap-3">
          <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">
            {{ partner.company_name }}
          </h1>
          <StatusPill :status="partner.status" />
        </div>
        <p class="mt-1 text-sm text-ink/70">{{ partner.city }}, {{ partner.province }}</p>
      </header>

      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <section v-if="years.isPast" :class="card" aria-labelledby="partner-hosted">
          <h2 id="partner-hosted" :class="heading">Interns hosted</h2>
          <p class="mt-2 font-mono text-3xl font-medium text-brand">{{ partner.filled }}</p>
          <p class="mt-1 text-sm text-ink/70">
            {{ auth.role === 'admin' ? 'from every program' : 'from the programs you handle' }}, in
            {{ years.pastLabel }}
          </p>
        </section>
        <section v-else :class="card" aria-labelledby="partner-slots">
          <h2 id="partner-slots" :class="heading">Intern slots</h2>
          <dl class="mt-3 grid grid-cols-3 gap-2">
            <div class="rounded-md bg-canvas px-3 py-2.5">
              <dt :class="label">Total</dt>
              <dd class="font-mono text-xl font-medium text-ink">{{ partner.intern_slots }}</dd>
            </div>
            <div class="rounded-md bg-canvas px-3 py-2.5">
              <dt :class="label">Filled</dt>
              <dd class="font-mono text-xl font-medium text-ink">{{ partner.filled }}</dd>
            </div>
            <div class="rounded-md bg-canvas px-3 py-2.5">
              <dt :class="label">Open</dt>
              <dd class="font-mono text-xl font-medium text-brand">{{ partner.open }}</dd>
            </div>
          </dl>
          <div aria-hidden="true" class="mt-3 h-1.5 overflow-hidden rounded-full bg-ink/10">
            <div class="h-full rounded-full bg-brand" :style="{ width: `${filledPercent}%` }" />
          </div>
        </section>

        <section v-if="partner.contact_person" :class="card" aria-labelledby="partner-contact">
          <h2 id="partner-contact" :class="heading">Contact</h2>
          <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt :class="label">Contact person</dt>
              <dd class="mt-0.5 text-ink">{{ partner.contact_person }}</dd>
            </div>
            <div>
              <dt :class="label">Phone</dt>
              <dd class="mt-0.5 text-ink">{{ partner.contact_number ?? '—' }}</dd>
            </div>
            <div>
              <dt :class="label">Email</dt>
              <dd class="mt-0.5 break-all text-ink">{{ partner.email }}</dd>
            </div>
            <div>
              <dt :class="label">Address</dt>
              <dd class="mt-0.5 text-ink">{{ partner.address }}</dd>
            </div>
          </dl>
        </section>
      </div>

      <section :class="card" aria-labelledby="partner-programs">
        <h2 id="partner-programs" :class="heading">Programs accepted</h2>
        <p v-if="!partner.programs.length" class="mt-2 text-sm text-ink/70">
          No programs chosen yet.
        </p>
        <ul v-else class="mt-2 divide-y divide-ink/10">
          <li v-for="program in partner.programs" :key="program.id" class="py-3">
            <p class="text-sm text-ink">
              <span class="font-mono text-xs font-medium">{{ program.code }}</span>
              · {{ program.name }}
            </p>
            <template v-if="program.skills">
              <p v-if="!program.skills.length" class="mt-1 text-xs text-ink/70">
                No needed skills listed.
              </p>
              <ul
                v-else
                :aria-label="`Skills needed from ${program.code}`"
                class="mt-2 flex flex-wrap gap-1.5"
              >
                <li
                  v-for="skill in program.skills"
                  :key="skill.name"
                  class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                  :class="
                    skill.importance === 2 ? 'bg-brand/10 text-brand' : 'bg-ink/[0.07] text-ink/75'
                  "
                >
                  {{ skill.name }} · {{ skill.importance === 2 ? 'required' : 'preferred' }}
                </li>
              </ul>
            </template>
          </li>
        </ul>
      </section>

      <section v-if="partner.interns" :class="card" aria-labelledby="partner-interns">
        <h2 id="partner-interns" :class="heading">
          {{ years.isPast ? `Interns in ${years.pastLabel}` : 'Current interns' }}
        </h2>
        <p v-if="!partner.interns.length" class="mt-2 text-sm text-ink/70">
          <template v-if="years.isPast">None of your students were placed here.</template>
          <template v-else>{{
            otherInterns ? 'None of your students are here now.' : 'No interns here now.'
          }}</template>
        </p>
        <div v-else class="relative mt-2 overflow-x-auto">
          <table class="w-full text-left text-sm" aria-labelledby="partner-interns">
            <thead class="font-mono text-[11px] tracking-[0.06em] text-ink/70 uppercase">
              <tr>
                <th scope="col" class="py-2 pr-4 font-medium">Name</th>
                <th scope="col" class="py-2 pr-4 font-medium">Program</th>
                <th scope="col" class="py-2 pr-4 font-medium">Started</th>
                <th v-if="years.isPast" scope="col" class="py-2 font-medium">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-ink/10">
              <tr v-for="intern in partner.interns" :key="intern.id">
                <td class="py-2.5 pr-4 font-medium text-ink">{{ intern.name }}</td>
                <td class="py-2.5 pr-4 font-mono text-xs text-ink">{{ intern.program ?? '—' }}</td>
                <td class="py-2.5 pr-4 text-ink/75">{{ formatDate(intern.start_date) }}</td>
                <td v-if="years.isPast" class="py-2.5 text-ink/75 capitalize">
                  {{ intern.status }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="otherInterns > 0" class="mt-2 text-xs text-ink/70">
          Plus {{ otherInterns }} from programs you don’t handle.
        </p>
      </section>
    </template>
  </div>
</template>
