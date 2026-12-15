import { defineStore } from 'pinia'
import * as studentApi from '@/api/studentDeployment'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import type { DtrEntry, DtrEntryPayload, DtrMonthMeta, DtrWeekMeta } from '@/types/monitoring'

/** Drops responses that a newer week / month request has superseded. */
let latestWeek = 0
let latestMonth = 0

/** Revision R5: the signed-in student's Daily Time Record (week editor and month view). */
export const useStudentDtrStore = defineStore('studentDtr', {
  state: () => ({
    weekEntries: [] as DtrEntry[],
    weekMeta: null as DtrWeekMeta | null,
    loadingWeek: false,

    month: '',
    monthEntries: [] as DtrEntry[],
    monthMeta: null as DtrMonthMeta | null,
    loadingMonth: false,

    /** Date (Y-m-d) of the row being saved or cleared. */
    savingDate: null as string | null,
    error: null as string | null,
  }),

  actions: {
    async loadWeek(week: number): Promise<void> {
      const request = ++latestWeek
      this.loadingWeek = true
      this.error = null
      try {
        const result = await studentApi.getDtrWeek(week)
        if (request !== latestWeek) return
        this.weekEntries = result.entries
        this.weekMeta = result.meta
      } catch (e) {
        if (request === latestWeek) this.error = errorMessage(e, 'Could not load your DTR.')
      } finally {
        if (request === latestWeek) this.loadingWeek = false
      }
    },

    async loadMonth(month: string): Promise<void> {
      const request = ++latestMonth
      this.month = month
      this.loadingMonth = true
      this.error = null
      try {
        const result = await studentApi.getDtrMonth(month)
        if (request !== latestMonth) return
        this.monthEntries = result.entries
        this.monthMeta = result.meta
      } catch (e) {
        if (request === latestMonth) this.error = errorMessage(e, 'Could not load your DTR.')
      } finally {
        if (request === latestMonth) this.loadingMonth = false
      }
    },

    /**
     * Save one day, then reload its week (the total changes). Returns field errors (422) or a
     * `form` message (409 locked, network), or null on success.
     */
    async save(date: string, payload: DtrEntryPayload): Promise<Record<string, string> | null> {
      this.savingDate = date
      try {
        await studentApi.saveDtrEntry(date, payload)
        if (this.weekMeta) await this.loadWeek(this.weekMeta.week.week_number)
        return null
      } catch (e) {
        return validationErrors(e) ?? { form: errorMessage(e) }
      } finally {
        this.savingDate = null
      }
    },

    /** Clear a day's entry. Error message, or null. */
    async remove(date: string): Promise<string | null> {
      this.savingDate = date
      try {
        await studentApi.deleteDtrEntry(date)
        if (this.weekMeta) await this.loadWeek(this.weekMeta.week.week_number)
        return null
      } catch (e) {
        return errorMessage(e)
      } finally {
        this.savingDate = null
      }
    },

    /** Error message, or null. */
    async downloadPdf(): Promise<string | null> {
      if (!this.month) return null
      try {
        await studentApi.downloadDtrPdf(this.month)
        return null
      } catch (e) {
        return errorMessage(e, 'Could not download your DTR.')
      }
    },
  },
})
