import { defineStore } from 'pinia'
import * as schoolYearsApi from '@/api/schoolYears'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import { useAnalyticsStore } from '@/stores/analytics'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { SchoolYearOverview } from '@/types/schoolYears'

/** Admin: school years and starting a new one. */
export const useSchoolYearsStore = defineStore('schoolYears', {
  state: () => ({
    overview: null as SchoolYearOverview | null,
    loading: false,
    starting: false,
    error: null as string | null,
    notice: null as string | null,
  }),

  actions: {
    async load(): Promise<void> {
      this.loading = true
      this.error = null
      try {
        this.overview = await schoolYearsApi.overview()
      } catch (e) {
        this.error = errorMessage(e, 'Could not load the school years.')
      } finally {
        this.loading = false
      }
    },

    /** Returns an error message, or null when the new school year started. */
    async start(ayStart: number): Promise<string | null> {
      this.starting = true
      this.notice = null
      try {
        this.overview = await schoolYearsApi.start(ayStart)
        const r = this.overview.result
        this.notice = `${this.overview.current?.label} started. ${r?.archived ?? 0} students from earlier years were archived, ${r?.carried ?? 0} stay until their placement ends, and ${r?.moved_pending ?? 0} pending registrations moved to the new year.`
        // The header's "AY … · Semester" and school year dropdown
        await Promise.all([useAnalyticsStore().reloadTerms(), useViewedYearStore().load()])
        return null
      } catch (e) {
        return validationErrors(e)?.ay_start ?? errorMessage(e, 'Could not start the school year.')
      } finally {
        this.starting = false
      }
    },
  },
})
