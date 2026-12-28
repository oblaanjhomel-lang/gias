import { defineStore } from 'pinia'
import * as preferencesApi from '@/api/placementPreferences'
import { errorMessage } from '@/lib/apiErrors'
import type { PlacementPreferences, PreferenceOption } from '@/types/placementPreferences'

/**
 * The signed-in student's ranked partner choices (student-preference programs). `draft` is the
 * list being edited (partner user ids, first choice first); `save()` sends it.
 */
export const usePlacementPreferencesStore = defineStore('placementPreferences', {
  state: () => ({
    data: null as PlacementPreferences | null,
    draft: [] as number[],
    loading: false,
    saving: false,
    error: null as string | null,
    notice: null as string | null,
  }),

  getters: {
    saved: (state): number[] => (state.data?.choices ?? []).map((c) => c.partner.id),

    dirty(): boolean {
      return this.draft.join() !== this.saved.join()
    },

    full: (state): boolean => state.draft.length >= (state.data?.max_choices ?? 3),

    /** Chosen partners in order, looked up in the options (or the saved choices, for one that left). */
    draftPartners: (state): PreferenceOption[] =>
      state.draft
        .map(
          (id) =>
            state.data?.options.find((o) => o.id === id) ??
            state.data?.choices.find((c) => c.partner.id === id)?.partner,
        )
        .filter((p): p is PreferenceOption => p !== undefined),
  },

  actions: {
    async load(): Promise<void> {
      this.loading = true
      this.error = null
      try {
        this.data = await preferencesApi.get()
        this.draft = this.saved
      } catch (e) {
        this.error = errorMessage(e, 'Could not load your choices.')
      } finally {
        this.loading = false
      }
    },

    add(partnerId: number): void {
      if (this.full || this.draft.includes(partnerId)) return
      this.draft = [...this.draft, partnerId]
      this.notice = null
    },

    remove(partnerId: number): void {
      this.draft = this.draft.filter((id) => id !== partnerId)
      this.notice = null
    },

    /** Swap the choice at `index` with its neighbour (`step` −1 = up, +1 = down). */
    move(index: number, step: -1 | 1): void {
      const target = index + step
      if (target < 0 || target >= this.draft.length) return
      const next = [...this.draft]
      ;[next[index], next[target]] = [next[target]!, next[index]!]
      this.draft = next
      this.notice = null
    },

    reset(): void {
      this.draft = this.saved
      this.notice = null
    },

    async save(): Promise<void> {
      this.saving = true
      this.error = null
      this.notice = null
      try {
        this.data = await preferencesApi.save(this.draft)
        this.draft = this.saved
        this.notice = this.draft.length
          ? 'Your choices are saved. Your OJT Coordinator places students by these choices.'
          : 'Your choices are cleared.'
      } catch (e) {
        this.error = errorMessage(e, 'Could not save your choices.')
      } finally {
        this.saving = false
      }
    },
  },
})
