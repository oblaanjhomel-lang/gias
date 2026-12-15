import { defineStore } from 'pinia'
import * as monitoringApi from '@/api/monitoring'
import * as placementsApi from '@/api/placements'
import { errorMessage, validationErrors } from '@/lib/apiErrors'
import type { PaginationMeta } from '@/types/accounts'
import type {
  DeploymentDetail,
  DtrEntry,
  DtrMonthMeta,
  MonitoringFilter,
  MonitoringRow,
  MonitoringSummary,
} from '@/types/monitoring'

/** Drops list responses that a newer filter / search has superseded. */
let latestList = 0

/** Coordinator / admin "Intern monitoring". */
export const useMonitoringStore = defineStore('monitoring', {
  state: () => ({
    filter: 'all' as MonitoringFilter,
    search: '',
    programId: null as number | null,
    province: '',
    page: 1,

    rows: [] as MonitoringRow[],
    meta: null as PaginationMeta | null,
    scopeTotal: 0,
    summary: null as MonitoringSummary | null,
    loading: false,

    /** The slide-over. */
    selectedId: null as number | null,
    detail: null as DeploymentDetail | null,
    loadingDetail: false,
    working: false,

    /** Revision R5: the slide-over's DTR tab (one month at a time). */
    dtrMonth: '',
    dtrEntries: [] as DtrEntry[],
    dtrMeta: null as DtrMonthMeta | null,
    loadingDtr: false,
    dtrError: null as string | null,

    notice: null as string | null,
    error: null as string | null,
  }),

  actions: {
    async load(): Promise<void> {
      await Promise.all([this.fetch(), this.fetchSummary()])
    },

    async fetch(): Promise<void> {
      const request = ++latestList
      this.loading = true
      try {
        const result = await monitoringApi.listDeployments({
          filter: this.filter,
          search: this.search.trim(),
          programId: this.programId,
          province: this.province,
          page: this.page,
        })
        if (request !== latestList) return
        this.rows = result.rows
        this.meta = result.meta
        this.scopeTotal = result.scopeTotal
      } catch (e) {
        if (request === latestList) this.error = errorMessage(e, 'Could not load deployments.')
      } finally {
        if (request === latestList) this.loading = false
      }
    },

    async fetchSummary(): Promise<void> {
      try {
        this.summary = await monitoringApi.getSummary()
      } catch {
        // Cards are secondary; the table reports its own errors.
      }
    },

    setFilter(filter: MonitoringFilter): Promise<void> {
      this.filter = filter
      this.page = 1
      return this.fetch()
    },

    setSearch(search: string): Promise<void> {
      this.search = search
      this.page = 1
      return this.fetch()
    },

    setProgram(programId: number | null): Promise<void> {
      this.programId = programId
      this.page = 1
      return this.fetch()
    },

    setProvince(province: string): Promise<void> {
      this.province = province
      this.page = 1
      return this.fetch()
    },

    setPage(page: number): Promise<void> {
      this.page = page
      return this.fetch()
    },

    // Slide-over

    async open(id: number): Promise<void> {
      this.selectedId = id
      this.detail = null
      this.loadingDetail = true
      try {
        this.detail = await monitoringApi.getDeployment(id)
      } catch (e) {
        this.error = errorMessage(e)
        this.selectedId = null
      } finally {
        this.loadingDetail = false
      }
    },

    close(): void {
      this.selectedId = null
      this.detail = null
      this.dtrMonth = ''
      this.dtrEntries = []
      this.dtrMeta = null
      this.dtrError = null
    },

    /** Revision R5: the open deployment's DTR for a month (YYYY-MM). */
    async loadDtr(month: string): Promise<void> {
      const id = this.detail?.id
      if (!id) return
      this.dtrMonth = month
      this.loadingDtr = true
      this.dtrError = null
      try {
        const result = await monitoringApi.getDtr(id, month)
        if (this.detail?.id !== id || this.dtrMonth !== month) return
        this.dtrEntries = result.entries
        this.dtrMeta = result.meta
      } catch (e) {
        this.dtrError = errorMessage(e, 'Could not load the DTR.')
      } finally {
        this.loadingDtr = false
      }
    },

    /** Error message, or null on success. */
    async downloadDtr(): Promise<string | null> {
      if (!this.detail || !this.dtrMonth) return null
      try {
        await monitoringApi.downloadDtr(this.detail.id, this.dtrMonth)
        return null
      } catch (e) {
        return errorMessage(e, 'Could not download the DTR.')
      }
    },

    /** Returns an error message, or null on success. */
    async complete(options: { force?: boolean; note?: string } = {}): Promise<string | null> {
      if (!this.detail) return null
      this.working = true
      try {
        this.detail = await monitoringApi.completeDeployment(this.detail.id, options)
        this.notice =
          `Marked ${this.detail.student.name}’s deployment as completed.` +
          (this.detail.status === 'closed'
            ? ' All requirements were met, so it closed automatically.'
            : '')
        await this.load()
        return null
      } catch (e) {
        return errorMessage(e)
      } finally {
        this.working = false
      }
    },

    /** Revision R3: reopen a closed deployment for corrections. Error message, or null. */
    async reopen(reason: string): Promise<string | null> {
      if (!this.detail) return null
      this.working = true
      try {
        this.detail = await monitoringApi.reopenDeployment(this.detail.id, reason)
        this.notice = `Reopened ${this.detail.student.name}’s deployment for corrections. ${this.detail.partner.company_name} can see it again until it closes.`
        await this.load()
        return null
      } catch (e) {
        return errorMessage(e)
      } finally {
        this.working = false
      }
    },

    /** Revision R3: close now (all four conditions hold). Error message, or null. */
    async closeNow(): Promise<string | null> {
      if (!this.detail) return null
      this.working = true
      try {
        this.detail = await monitoringApi.closeNow(this.detail.id)
        this.notice = `Closed ${this.detail.student.name}’s deployment.`
        await this.load()
        return null
      } catch (e) {
        const fields = validationErrors(e)
        return fields?.conditions ?? errorMessage(e)
      } finally {
        this.working = false
      }
    },

    /** Revision R3: unlock a signed report for correction. Error message, or null. */
    async unlockReport(reportId: number, note: string): Promise<string | null> {
      if (!this.detail) return null
      this.working = true
      try {
        const report = await monitoringApi.unlockReport(reportId, note)
        this.detail = await monitoringApi.getDeployment(this.detail.id)
        this.notice = `Unlocked week ${report.week_number} for correction. The intern and the partner were told.`
        await this.load()
        return null
      } catch (e) {
        const fields = validationErrors(e)
        return fields?.note ?? fields?.deployment ?? fields?.status ?? errorMessage(e)
      } finally {
        this.working = false
      }
    },

    async withdraw(): Promise<string | null> {
      if (!this.detail) return null
      this.working = true
      try {
        const result = await placementsApi.withdraw(this.detail.id)
        this.notice = `Withdrew ${result.student.name} from ${result.partner.company_name}.`
        this.detail = await monitoringApi.getDeployment(this.detail.id)
        await this.load()
        return null
      } catch (e) {
        return errorMessage(e)
      } finally {
        this.working = false
      }
    },
  },
})
