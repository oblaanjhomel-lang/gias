import { defineStore } from 'pinia'
import * as schoolYearsApi from '@/api/schoolYears'
import { useAnalyticsStore } from '@/stores/analytics'
import type { SchoolYearOption } from '@/types/schoolYears'

/** Kept for this browser tab only, so a reload stays in the same year. */
const STORAGE_KEY = 'gias.viewed-school-year'

/**
 * The school year an admin, dean or coordinator is looking at (the top bar's dropdown). Past years
 * are view only. While one is selected, every request carries it (see main.ts and lib/http.ts).
 */
export const useViewedYearStore = defineStore('viewedYear', {
  state: () => ({
    /** Newest first. */
    options: [] as SchoolYearOption[],
    /** First year of the past school year being viewed (2025 = AY 2025–2026); null = the current one. */
    past: null as number | null,
  }),

  getters: {
    isPast: (state): boolean => state.past !== null,
    current: (state): SchoolYearOption | null => state.options.find((o) => o.is_current) ?? null,
    /** "AY 2025–2026" while viewing a past year. */
    pastLabel: (state): string => (state.past === null ? '' : `AY ${state.past}–${state.past + 1}`),
  },

  actions: {
    /** Before the first page loads its data. */
    restore(): void {
      this.past = Number(sessionStorage.getItem(STORAGE_KEY)) || null
    },

    async load(): Promise<void> {
      try {
        this.options = await schoolYearsApi.options()
      } catch {
        return // the top bar simply shows no dropdown
      }
      // The remembered year is gone, or is the current one.
      if (this.isPast && !this.options.some((o) => o.ay_start === this.past && !o.is_current)) {
        this.select(null)
      }
    },

    /** `ayStart`: a past year, or null for the current one. The layout then reloads the page's data. */
    select(ayStart: number | null): void {
      this.past = ayStart
      if (ayStart === null) sessionStorage.removeItem(STORAGE_KEY)
      else sessionStorage.setItem(STORAGE_KEY, String(ayStart))

      const analytics = useAnalyticsStore()
      analytics.clear() // terms and figures of the other year
      void analytics.loadTerms()
    },

    /** Called on sign-out. */
    clear(): void {
      sessionStorage.removeItem(STORAGE_KEY)
      this.$reset()
    },
  },
})
