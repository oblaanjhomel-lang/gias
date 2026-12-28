<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import * as assistantApi from '@/api/assistant'
import { errorMessage } from '@/lib/apiErrors'
import type { AssistantUsage } from '@/types/assistant'

/** Admin and dean analytics (Module 11): GIAS Assistant usage by role, last 30 days. Numbers only. */
const usage = ref<AssistantUsage | null>(null)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    usage.value = await assistantApi.usage()
  } catch (e) {
    error.value = errorMessage(e, 'Could not load assistant usage.')
  }
})

const ROLE_LABELS: Record<string, string> = {
  admin: 'Admin',
  dean: 'Deans',
  coordinator: 'Coordinators',
  partner: 'Partners',
  student: 'Students',
}

const rows = computed(() =>
  (usage.value?.by_role ?? []).map((r) => {
    const input = r.input_tokens + r.cache_creation_tokens + r.cache_read_tokens
    return {
      role: ROLE_LABELS[r.role] ?? r.role,
      messages: r.messages,
      tokens: input + r.output_tokens,
      cacheShare: input > 0 ? Math.round((r.cache_read_tokens / input) * 100) : null,
      denied: r.denied_tool_calls,
    }
  }),
)

const number = new Intl.NumberFormat('en-PH')
const th = 'py-2 font-medium'
const td = 'py-2.5 text-right font-mono text-[13px]'
</script>

<template>
  <section
    class="rounded-[10px] border border-ink/10 bg-white p-5"
    aria-labelledby="assistant-usage-title"
  >
    <h2 id="assistant-usage-title" class="font-serif text-lg font-semibold text-ink">
      Assistant usage
    </h2>
    <p class="mt-0.5 text-[13px] text-ink/65">
      GIAS Assistant, last 30 days<template v-if="usage">
        ({{ usage.from }} to {{ usage.to }})</template
      >. Counts only; no message content.
    </p>

    <p v-if="error" role="alert" class="mt-3 text-sm text-red-800">{{ error }}</p>
    <p v-else-if="!usage" class="mt-3 text-sm text-ink/65">Loading…</p>
    <p v-else-if="!rows.length" class="mt-3 text-sm text-ink/65">
      No one has used the assistant yet.
    </p>
    <div v-else class="mt-2 overflow-x-auto">
      <table class="w-full text-left text-sm">
        <caption class="sr-only">
          GIAS Assistant usage by role
        </caption>
        <thead>
          <tr
            class="border-b border-ink/15 font-mono text-[11px] tracking-wider text-ink/65 uppercase"
          >
            <th scope="col" :class="th">Role</th>
            <th scope="col" :class="[th, 'text-right']">Messages</th>
            <th scope="col" :class="[th, 'text-right']">Tokens</th>
            <th scope="col" :class="[th, 'text-right']">Cache-read share</th>
            <th scope="col" :class="[th, 'text-right']">Denied tool calls</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.role" class="border-b border-ink/5">
            <th scope="row" class="py-2.5 font-normal text-ink">{{ row.role }}</th>
            <td :class="td">{{ number.format(row.messages) }}</td>
            <td :class="td">{{ number.format(row.tokens) }}</td>
            <td :class="td">{{ row.cacheShare === null ? '—' : `${row.cacheShare}%` }}</td>
            <td :class="[td, row.denied > 0 ? 'text-accent-ink' : '']">{{ row.denied }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
