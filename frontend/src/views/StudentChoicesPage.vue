<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { formatDate } from '@/lib/format'
import { usePlacementPreferencesStore } from '@/stores/placementPreferences'
import type { PreferenceOption } from '@/types/placementPreferences'

/**
 * /student/choices: "My partner choices" (student-preference programs). The student ranks up to
 * 3 partners; their OJT Coordinator places students by these choices and confirms.
 */
const store = usePlacementPreferencesStore()
const search = ref('')

onMounted(() => store.load())

const data = computed(() => store.data)
const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  const options = data.value?.options ?? []
  if (!q) return options
  return options.filter((o) =>
    `${o.company_name} ${o.city} ${o.province}`.toLowerCase().includes(q),
  )
})

const ORDINALS = ['1st', '2nd', '3rd', '4th', '5th']

function unavailable(id: number): boolean {
  return data.value?.choices.some((c) => c.partner.id === id && !c.available) ?? false
}

function addLabel(o: PreferenceOption): string {
  if (store.draft.includes(o.id)) return 'Chosen'
  if (o.open < 1) return 'Full'
  return 'Add'
}

function distance(o: PreferenceOption): string {
  return o.distance_km === null ? 'distance unknown' : `${o.distance_km.toFixed(1)} km from home`
}

const primary =
  'h-10 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
const secondary =
  'h-10 rounded-md border border-ink/20 px-4 text-sm font-medium text-ink hover:bg-ink/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
const iconBtn =
  'grid size-8 place-items-center rounded-md border border-ink/15 text-ink hover:border-brand hover:text-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-40'
</script>

<template>
  <div class="space-y-5">
    <div>
      <h1 class="font-serif text-[26px] leading-tight font-semibold text-ink">
        My partner choices
      </h1>
      <p class="mt-1 max-w-2xl text-sm text-ink/70">
        Rank up to {{ data?.max_choices ?? 3 }} Industry Partners where you’d like to do your OJT.
        Your OJT Coordinator places students by these choices: each student gets their highest
        choice that still has an open slot, and students who chose earlier are served first.
      </p>
    </div>

    <div role="alert">
      <p
        v-if="store.error"
        class="rounded-md border border-red-700/30 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ store.error }}
      </p>
    </div>

    <p v-if="store.loading && !data" class="text-sm text-ink/70">Loading…</p>

    <template v-else-if="data">
      <p
        v-if="!data.enabled"
        class="max-w-xl rounded-md border border-ink/15 bg-white px-4 py-3 text-sm text-ink"
      >
        Your program doesn’t place students by their own choices, so there’s nothing to choose here.
        Your OJT Coordinator assigns your Industry Partner.
      </p>

      <p
        v-else-if="data.placement"
        class="max-w-xl rounded-md border border-brand/30 bg-brand/5 px-4 py-3 text-sm text-ink"
        data-testid="choices-placed"
      >
        <strong class="font-semibold">You’re placed at {{ data.placement.company_name }}.</strong>
        Your choices can no longer change.
        <RouterLink to="/student/deployment" class="font-medium text-brand underline"
          >See my deployment</RouterLink
        >
      </p>

      <div v-else class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <!-- Ranked choices -->
        <section
          class="self-start rounded-[9px] border border-ink/10 bg-white p-5"
          aria-labelledby="choices-title"
        >
          <h2 id="choices-title" class="font-serif text-lg font-semibold text-ink">Your choices</h2>
          <p v-if="data.submitted_at && !store.dirty" class="mt-1 text-xs text-ink/70">
            Saved on {{ formatDate(data.submitted_at) }}
          </p>

          <p v-if="!store.draft.length" class="mt-3 text-sm text-ink/70">
            No choices yet. Add partners from the list.
          </p>
          <ol v-else class="mt-3 space-y-2" data-testid="choice-list">
            <li
              v-for="(p, i) in store.draftPartners"
              :key="p.id"
              class="flex items-center gap-3 rounded-md border border-ink/10 px-3 py-2.5 max-sm:flex-wrap max-sm:gap-y-1"
            >
              <span
                class="grid size-9 shrink-0 place-items-center rounded-full bg-brand/10 font-mono text-xs font-semibold text-brand"
                >{{ ORDINALS[i] }}</span
              >
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-medium text-ink">{{
                  p.company_name
                }}</span>
                <span class="block text-xs text-ink/70">
                  {{ p.city }} ·
                  <template v-if="unavailable(p.id)">no longer available</template>
                  <template v-else-if="p.open < 1">full now</template>
                  <template v-else>{{ p.open }} open</template>
                </span>
              </span>
              <span class="flex gap-1 max-sm:w-full max-sm:justify-end">
                <button
                  type="button"
                  :class="iconBtn"
                  :disabled="i === 0"
                  :aria-label="`Move ${p.company_name} up`"
                  @click="store.move(i, -1)"
                >
                  ↑
                </button>
                <button
                  type="button"
                  :class="iconBtn"
                  :disabled="i === store.draft.length - 1"
                  :aria-label="`Move ${p.company_name} down`"
                  @click="store.move(i, 1)"
                >
                  ↓
                </button>
                <button
                  type="button"
                  :class="iconBtn"
                  :aria-label="`Remove ${p.company_name}`"
                  @click="store.remove(p.id)"
                >
                  ✕
                </button>
              </span>
            </li>
          </ol>

          <p v-if="store.dirty && data.submitted_at" class="mt-3 text-xs text-ink/70">
            Saving changed choices puts you behind students who chose before you.
          </p>
          <div class="mt-4 flex flex-wrap gap-2">
            <button
              type="button"
              :class="primary"
              :disabled="!store.dirty || store.saving"
              @click="store.save()"
            >
              {{ store.saving ? 'Saving…' : 'Save my choices' }}
            </button>
            <button
              v-if="store.dirty"
              type="button"
              :class="secondary"
              :disabled="store.saving"
              @click="store.reset()"
            >
              Undo changes
            </button>
          </div>
          <p v-if="store.notice" role="status" class="mt-3 text-sm text-brand">
            {{ store.notice }}
          </p>
        </section>

        <!-- Partners to choose from -->
        <section
          class="rounded-[9px] border border-ink/10 bg-white p-5"
          aria-labelledby="options-title"
        >
          <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="options-title" class="font-serif text-lg font-semibold text-ink">
              Partners that accept your program
            </h2>
            <label class="w-full sm:w-64">
              <span class="sr-only">Search partners</span>
              <input
                v-model="search"
                type="search"
                placeholder="Search by name or city"
                class="h-10 w-full rounded-md border border-ink/20 px-3 text-sm focus:border-brand focus:outline-none"
              />
            </label>
          </div>
          <p class="mt-1 text-xs text-ink/70">Nearest to your home first.</p>

          <p v-if="!data.options.length" class="mt-4 text-sm text-ink/70">
            No partner accepts your program yet. Check again later.
          </p>
          <p v-else-if="!filtered.length" class="mt-4 text-sm text-ink/70">
            No partner matches “{{ search }}”.
          </p>
          <ul v-else class="mt-3 divide-y divide-ink/10" data-testid="choice-options">
            <li v-for="o in filtered" :key="o.id" class="flex items-center gap-3 py-2.5">
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-medium text-ink">{{
                  o.company_name
                }}</span>
                <span class="block text-xs text-ink/70">
                  {{ o.city }}, {{ o.province }} · {{ distance(o) }} ·
                  <span :class="o.open < 1 ? 'text-red-700' : ''">{{
                    o.open < 1 ? 'no open slot' : `${o.open} open`
                  }}</span>
                </span>
              </span>
              <button
                type="button"
                class="h-9 rounded-md border border-brand px-3 text-sm font-medium text-brand hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:border-ink/15 disabled:text-ink/60 disabled:hover:bg-transparent"
                :disabled="store.draft.includes(o.id) || o.open < 1 || store.full"
                :aria-label="
                  addLabel(o) === 'Add'
                    ? `Add ${o.company_name} to my choices`
                    : `${o.company_name}: ${addLabel(o).toLowerCase()}`
                "
                @click="store.add(o.id)"
              >
                {{ addLabel(o) }}
              </button>
            </li>
          </ul>
          <p v-if="store.full" class="mt-3 text-xs text-ink/70">
            You have {{ data.max_choices }} choices. Remove one to add another.
          </p>
        </section>
      </div>
    </template>
  </div>
</template>
