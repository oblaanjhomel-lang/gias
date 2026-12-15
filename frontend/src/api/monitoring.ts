import http from '@/lib/http'
import { saveDownload } from '@/lib/download'
import type { PaginationMeta, Program } from '@/types/accounts'
import type {
  CloseCheck,
  CloseImpact,
  DeploymentDetail,
  DtrEntry,
  DtrMonthMeta,
  MonitoringFilter,
  MonitoringRow,
  MonitoringSummary,
  WeeklyReport,
} from '@/types/monitoring'

export interface MonitoringQuery {
  filter: MonitoringFilter
  search?: string
  /** Admin only. */
  programId?: number | null
  province?: string
  page?: number
}

export async function getSummary(): Promise<MonitoringSummary> {
  const { data } = await http.get<{ data: MonitoringSummary }>('/api/monitoring/summary')
  return data.data
}

export async function listDeployments(
  query: MonitoringQuery,
): Promise<{ rows: MonitoringRow[]; meta: PaginationMeta; scopeTotal: number }> {
  const { data } = await http.get<{
    data: MonitoringRow[]
    meta: PaginationMeta & { scope_total: number }
  }>('/api/monitoring/deployments', {
    params: {
      filter: query.filter,
      search: query.search || undefined,
      program_id: query.programId ?? undefined,
      province: query.province || undefined,
      page: query.page,
    },
  })
  return { rows: data.data, meta: data.meta, scopeTotal: data.meta.scope_total }
}

export async function getDeployment(id: number): Promise<DeploymentDetail> {
  const { data } = await http.get<{ data: DeploymentDetail }>(`/api/monitoring/deployments/${id}`)
  return data.data
}

/** force (admin only) completes below the required hours and needs a note. */
export async function completeDeployment(
  id: number,
  options: { force?: boolean; note?: string } = {},
): Promise<DeploymentDetail> {
  const { data } = await http.post<{ data: DeploymentDetail }>(
    `/api/monitoring/deployments/${id}/complete`,
    options,
  )
  return data.data
}

/** Admin: required OJT hours for a program (100–2000). */
export async function updateRequiredHours(programId: number, hours: number): Promise<Program> {
  const { data } = await http.put<{ data: Program }>(
    `/api/admin/programs/${programId}/required-hours`,
    { required_ojt_hours: hours },
  )
  return data.data
}

/** Would marking this deployment completed close it? Never writes. */
export async function completionCloseImpact(id: number): Promise<CloseImpact> {
  const { data } = await http.get<{ data: CloseImpact }>(
    `/api/monitoring/deployments/${id}/close-impact`,
  )
  return data.data
}

/** Revision R3: each closing condition and whether "Close now" is allowed. */
export async function closeCheck(id: number): Promise<CloseCheck> {
  const { data } = await http.get<{ data: CloseCheck }>(
    `/api/monitoring/deployments/${id}/close-check`,
  )
  return data.data
}

/** Revision R3: closed → completed, with a reason (10–500 characters). */
export async function reopenDeployment(id: number, reason: string): Promise<DeploymentDetail> {
  const { data } = await http.post<{ data: DeploymentDetail }>(
    `/api/monitoring/deployments/${id}/reopen`,
    { reason },
  )
  return data.data
}

/** Revision R3: close a completed deployment whose four conditions already hold. */
export async function closeNow(id: number): Promise<DeploymentDetail> {
  const { data } = await http.post<{ data: DeploymentDetail }>(
    `/api/monitoring/deployments/${id}/close-now`,
  )
  return data.data
}

/** Revision R5: a deployment's DTR for a month (YYYY-MM). */
export async function getDtr(
  id: number,
  month: string,
): Promise<{ entries: DtrEntry[]; meta: DtrMonthMeta }> {
  const { data } = await http.get<{ data: DtrEntry[]; meta: DtrMonthMeta }>(
    `/api/monitoring/deployments/${id}/dtr`,
    { params: { month } },
  )
  return { entries: data.data, meta: data.meta }
}

/** Revision R5: the month's DTR as a PDF. */
export async function downloadDtr(id: number, month: string): Promise<void> {
  const response = await http.get<Blob>(`/api/monitoring/deployments/${id}/dtr/pdf`, {
    params: { month },
    responseType: 'blob',
  })
  saveDownload(response, `dtr-${month}.pdf`)
}

/** Revision R3: unlock a signed report for correction (signed → returned, with a note). */
export async function unlockReport(id: number, note: string): Promise<WeeklyReport> {
  const { data } = await http.post<{ data: WeeklyReport }>(`/api/monitoring/reports/${id}/unlock`, {
    note,
  })
  return data.data
}
