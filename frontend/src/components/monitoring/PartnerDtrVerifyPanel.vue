<script setup lang="ts">
import { computed, onMounted, reactive, ref, useId } from 'vue'
import * as partnerApi from '@/api/partnerReports'
import DtrVerificationChip from '@/components/monitoring/DtrVerificationChip.vue'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { formatDate, formatMinutes } from '@/lib/format'
import type { PartnerDtrCounts, PartnerDtrDay } from '@/types/monitoring'

/**
 * Optional daily DTR verification for the on-site supervisor: every logged day in a week that
 * isn't countersigned yet, grouped by intern. Verify (locks the day for the intern), undo, or
 * flag with a note (the intern must fix it before submitting the week). Countersigning the week
 * still confirms all of its days, so using this list is optional.
 */
const uid = useId()
const days = ref<PartnerDtrDay[]>([])
const counts = ref<PartnerDtrCounts>({ pending: 0, flagged: 0, verified: 0 })
const loading = ref(true)
const error = ref<string | null>(null)
/** `${deployment_id}:${date}` or `all:${deployment_id}` while a request runs. */
const busy = ref<string | null>(null)
const rowErrors = reactive<Record<string, string>>({})

/** The day being flagged, and its note. */
const flagging = ref<string | null>(null)
const flagNote = ref('')
const flagError = ref<string | null>(null)

const key = (day: PartnerDtrDay) => `${day.deployment_id}:${day.date}`

async function load(): Promise<void> {
  try {
    const result = await partnerApi.listOpenDtrDays()
    days.value = result.days
    counts.value = result.counts
    error.value = null
  } catch (e) {
    error.value = errorMessage(e, 'Could not load the daily time records.')
  } finally {
    loading.value = false
  }
}

onMounted(load)
defineExpose({ load })

/** One group per intern, in the order the server sent them. */
const groups = computed(() => {
  const byDeployment = new Map<
    number,
    { name: string; deploymentId: number; days: PartnerDtrDay[] }
  >()
  for (const day of days.value) {
    const group = byDeployment.get(day.deployment_id) ?? {
      name: day.intern.name,
      deploymentId: day.deployment_id,
      days: [],
    }
    group.days.push(day)
    byDeployment.set(day.deployment_id, group)
  }
  return [...byDeployment.values()]
})

async function run(busyKey: string, rowKey: string | null, action: () => Promise<unknown>) {
  busy.value = busyKey
  if (rowKey) delete rowErrors[rowKey]
  error.value = null
  try {
    await action()
    await load()
  } catch (e) {
    const message = errorMessage(e, 'Could not update this day.')
    if (rowKey) rowErrors[rowKey] = message
    else error.value = message
  } finally {
    busy.value = null
  }
}

const verify = (day: PartnerDtrDay) =>
  run(key(day), key(day), () => partnerApi.verifyDtrDays(day.deployment_id, [day.date]))

const undo = (day: PartnerDtrDay) =>
  run(key(day), key(day), () => partnerApi.unverifyDtrDay(day.deployment_id, day.date))

function verifyAll(deploymentId: number, groupDays: PartnerDtrDay[]): Promise<void> {
  const dates = groupDays.filter((d) => d.verification !== 'verified').map((d) => d.date)
  return run(`all:${deploymentId}`, null, () => partnerApi.verifyDtrDays(deploymentId, dates))
}

function startFlag(day: PartnerDtrDay): void {
  flagging.value = key(day)
  flagNote.value = day.flag_note ?? ''
  flagError.value = null
}

async function sendFlag(day: PartnerDtrDay): Promise<void> {
  busy.value = key(day)
  flagError.value = null
  try {
    await partnerApi.flagDtrDay(day.deployment_id, day.date, flagNote.value.trim())
    flagging.value = null
    await load()
  } catch (e) {
    flagError.value = validationErrors(e)?.note ?? errorMessage(e, 'Could not flag this day.')
  } finally {
    busy.value = null
  }
}

const times = (day: PartnerDtrDay) =>
  [day.am_in ? `${day.am_in}–${day.am_out}` : null, day.pm_in ? `${day.pm_in}–${day.pm_out}` : null]
    .filter(Boolean)
    .join(' · ')

const pendingIn = (groupDays: PartnerDtrDay[]) =>
  groupDays.filter((d) => d.verification !== 'verified').length

const button =
  'h-8 rounded-md px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50'
</script>

<template>
  <section class="rounded-[9px] border border-ink/10 bg-white" :aria-labelledby="`${uid}-title`">
    <div class="flex flex-wrap items-baseline justify-between gap-2 px-4 pt-4">
      <h2 :id="`${uid}-title`" class="font-serif text-lg font-semibold text-ink">
        Daily time records
      </h2>
      <p class="text-sm text-ink/70">
        <span class="font-mono text-ink">{{ counts.pending }}</span> to verify ·
        <span class="font-mono text-ink">{{ counts.flagged }}</span> flagged
      </p>
    </div>
    <p class="px-4 pt-1 text-sm text-ink/70">
      Optional: check days as your interns log them. A verified day is locked for the intern;
      countersigning the weekly report confirms the whole week either way.
    </p>

    <p
      v-if="error"
      role="alert"
      class="mx-4 mt-3 rounded-md border border-red-700/30 bg-red-50 px-3 py-2 text-sm text-red-800"
    >
      {{ error }}
    </p>

    <p v-if="loading" class="px-4 py-8 text-center text-sm text-ink/70">Loading…</p>
    <p v-else-if="!groups.length" class="px-4 py-8 text-center text-sm text-ink/70">
      No open days. Days appear here when your interns log them, until their week is countersigned.
    </p>

    <div v-for="group in groups" :key="group.deploymentId" class="mt-3 border-t border-ink/10">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3">
        <h3 class="text-sm font-medium text-ink">{{ group.name }}</h3>
        <button
          v-if="pendingIn(group.days)"
          type="button"
          :disabled="busy !== null"
          :class="[button, 'border border-brand text-brand hover:bg-brand/5']"
          @click="verifyAll(group.deploymentId, group.days)"
        >
          {{
            busy === `all:${group.deploymentId}`
              ? 'Verifying…'
              : `Verify all ${pendingIn(group.days)}`
          }}
        </button>
      </div>
      <ul class="divide-y divide-ink/10">
        <li v-for="day in group.days" :key="day.date" class="px-4 py-2.5">
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <p class="min-w-[8.5rem] text-sm text-ink">
              <span class="font-mono text-xs text-ink/70">{{ day.weekday }}</span>
              {{ formatDate(day.date) }}
              <span class="text-xs text-ink/60">· wk {{ day.week_number }}</span>
            </p>
            <p class="font-mono text-sm text-ink">{{ times(day) }}</p>
            <p class="font-mono text-sm text-ink/80">{{ formatMinutes(day.minutes) }}</p>
            <p class="flex flex-wrap items-center gap-1 text-sm text-ink/80">
              <DtrVerificationChip :state="day.verification" />
              <span
                v-if="day.late_entry"
                class="rounded-full bg-accent/20 px-2 py-0.5 text-[11px] font-medium text-accent-ink"
                >Late entry</span
              >
              {{ day.remarks }}
            </p>
            <div class="ml-auto flex gap-1">
              <template v-if="day.verification === 'verified'">
                <button
                  type="button"
                  :disabled="busy !== null"
                  :class="[button, 'text-ink/75 hover:bg-ink/5']"
                  :aria-label="`Undo verification of ${formatDate(day.date)} for ${group.name}`"
                  @click="undo(day)"
                >
                  Undo
                </button>
              </template>
              <template v-else>
                <button
                  type="button"
                  :disabled="busy !== null"
                  :class="[button, 'bg-brand text-white hover:bg-brand-dark']"
                  :aria-label="`Verify ${formatDate(day.date)} for ${group.name}`"
                  @click="verify(day)"
                >
                  {{ busy === key(day) ? 'Saving…' : 'Verify' }}
                </button>
                <button
                  type="button"
                  :disabled="busy !== null"
                  :class="[
                    button,
                    'border border-ink/20 text-ink hover:border-red-700 hover:text-red-800',
                  ]"
                  :aria-label="`Flag ${formatDate(day.date)} for ${group.name}`"
                  :aria-expanded="flagging === key(day)"
                  @click="startFlag(day)"
                >
                  {{ day.verification === 'flagged' ? 'Edit flag' : 'Flag' }}
                </button>
              </template>
            </div>
          </div>

          <p v-if="day.flag_note && flagging !== key(day)" class="mt-1 text-sm text-red-800">
            Your note: {{ day.flag_note }}
          </p>

          <form v-if="flagging === key(day)" class="mt-2 space-y-2" @submit.prevent="sendFlag(day)">
            <label :for="`${uid}-${key(day)}-note`" class="block text-sm font-medium text-ink">
              What should {{ group.name }} fix on {{ formatDate(day.date) }}?
            </label>
            <textarea
              :id="`${uid}-${key(day)}-note`"
              v-model="flagNote"
              rows="2"
              maxlength="500"
              :aria-invalid="flagError ? 'true' : undefined"
              class="block w-full rounded-md border border-ink/25 px-3 py-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand"
              placeholder="e.g. You left at 3 pm that day, not 5 pm."
            />
            <p v-if="flagError" role="alert" class="text-sm text-red-700">{{ flagError }}</p>
            <div class="flex gap-2">
              <button
                type="submit"
                :disabled="busy !== null || flagNote.trim().length < 5"
                :class="[button, 'bg-red-800 text-white hover:bg-red-900']"
              >
                {{ busy === key(day) ? 'Sending…' : 'Flag day' }}
              </button>
              <button
                type="button"
                :class="[button, 'text-ink/75 hover:bg-ink/5']"
                @click="flagging = null"
              >
                Cancel
              </button>
            </div>
          </form>

          <p v-if="rowErrors[key(day)]" role="alert" class="mt-1 text-sm text-red-700">
            {{ rowErrors[key(day)] }}
          </p>
        </li>
      </ul>
    </div>
    <div class="h-3" />
  </section>
</template>
