<script setup lang="ts">
import { computed } from 'vue'
import TraitBars from '@/components/assessments/TraitBars.vue'
import { useRecommendationsStore } from '@/stores/recommendations'
import { TRAIT_LABELS } from '@/types/assessments'

/**
 * The student's personality profile, for information only. When a partner is selected in
 * "Why this score", that partner's preferred traits are highlighted.
 */
const store = useRecommendationsStore()

const personality = computed(() => store.result?.personality ?? null)
const partner = computed(() =>
  store.explainPartnerId === null ? null : (store.partnerById.get(store.explainPartnerId) ?? null),
)
const preferred = computed(
  () =>
    personality.value?.partners.find((p) => p.partner_id === store.explainPartnerId)
      ?.preferred_traits ?? [],
)
const comparison = computed(() => {
  if (!preferred.value.length) return null
  const bands = preferred.value.map((t) => {
    const band = personality.value?.student?.find((r) => r.trait === t)?.band
    return band ?? 'not answered'
  })
  return `Prefers: ${preferred.value.map((t) => TRAIT_LABELS[t].toLowerCase()).join(', ')} — student is ${bands.join(', ')}`
})
</script>

<template>
  <section
    v-if="personality"
    aria-labelledby="personality-title"
    class="rounded-[9px] border border-ink/10 bg-white p-4"
  >
    <h2 id="personality-title" class="font-serif text-base font-semibold text-ink">
      Personality <span class="text-sm font-normal text-ink/70">(for information only)</span>
    </h2>
    <p v-if="!personality.student" class="mt-2 text-sm text-ink/70">No personality results.</p>
    <div v-else class="mt-3 max-w-md">
      <TraitBars :results="personality.student" :highlight="preferred" />
    </div>
    <p v-if="partner && comparison" class="mt-3 text-sm text-ink">
      <span class="font-medium">{{ partner.company_name }}.</span> {{ comparison }}
    </p>
    <p v-else-if="partner" class="mt-3 text-sm text-ink/70">
      {{ partner.company_name }} hasn’t chosen preferred traits.
    </p>
    <p class="mt-3 text-xs text-ink/70">Not used in Cosine, WSM or Fuzzy scores.</p>
  </section>
</template>
