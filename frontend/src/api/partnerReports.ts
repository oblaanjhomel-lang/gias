import http from '@/lib/http'
import { saveDownload } from '@/lib/download'
import type { PaginationMeta } from '@/types/accounts'
import type {
  CloseImpact,
  DtrEntry,
  PartnerDtrCounts,
  PartnerDtrDay,
  PartnerIntern,
  WeeklyReport,
} from '@/types/monitoring'

export type PartnerReportTab = 'submitted' | 'signed' | 'returned'

export async function listInterns(): Promise<PartnerIntern[]> {
  const { data } = await http.get<{ data: PartnerIntern[] }>('/api/partner/interns')
  return data.data
}

export async function listReports(
  status: PartnerReportTab,
  page = 1,
): Promise<{
  reports: WeeklyReport[]
  meta: PaginationMeta
  counts: Record<PartnerReportTab, number>
}> {
  const { data } = await http.get<{
    data: WeeklyReport[]
    meta: PaginationMeta & { counts: Record<PartnerReportTab, number> }
  }>('/api/partner/reports', { params: { status, page } })
  return { reports: data.data, meta: data.meta, counts: data.meta.counts }
}

export async function signReport(id: number): Promise<WeeklyReport> {
  const { data } = await http.post<{ data: WeeklyReport }>(`/api/partner/reports/${id}/sign`)
  return data.data
}

export async function returnReport(id: number, note: string): Promise<WeeklyReport> {
  const { data } = await http.post<{ data: WeeklyReport }>(`/api/partner/reports/${id}/return`, {
    note,
  })
  return data.data
}

/** One report with its week's DTR entries (Revision R5). */
export async function getReport(id: number): Promise<WeeklyReport> {
  const { data } = await http.get<{ data: WeeklyReport }>(`/api/partner/reports/${id}`)
  return data.data
}

/** An intern's monthly DTR (YYYY-MM) as a PDF, while the deployment is active or completed. */
export async function downloadInternDtr(deploymentId: number, month: string): Promise<void> {
  const response = await http.get<Blob>(`/api/partner/interns/${deploymentId}/dtr/pdf`, {
    params: { month },
    responseType: 'blob',
  })
  saveDownload(response, `dtr-${month}.pdf`)
}

/** Days in not-yet-countersigned weeks of the partner's active interns (optional daily verification). */
export async function listOpenDtrDays(): Promise<{
  days: PartnerDtrDay[]
  counts: PartnerDtrCounts
}> {
  const { data } = await http.get<{ data: PartnerDtrDay[]; meta: PartnerDtrCounts }>(
    '/api/partner/dtr',
  )
  return { days: data.data, counts: data.meta }
}

/** Verify one or more of an intern's days (Y-m-d). The student can no longer change them. */
export async function verifyDtrDays(deploymentId: number, dates: string[]): Promise<DtrEntry[]> {
  const { data } = await http.post<{ data: DtrEntry[] }>(
    `/api/partner/interns/${deploymentId}/dtr/verify`,
    { dates },
  )
  return data.data
}

/** A check-in photo of one of the partner's interns, as an object URL. Revoke it when done. */
export async function checkInPhotoUrl(checkInId: number): Promise<string> {
  const { data } = await http.get<Blob>(`/api/partner/check-ins/${checkInId}/photo`, {
    responseType: 'blob',
  })
  return URL.createObjectURL(data)
}

/** Undo a day's verification, so the student can change it again. */
export async function unverifyDtrDay(deploymentId: number, date: string): Promise<DtrEntry> {
  const { data } = await http.delete<{ data: DtrEntry }>(
    `/api/partner/interns/${deploymentId}/dtr/${date}/verification`,
  )
  return data.data
}

/** Ask the intern to fix a day. Its week can't be submitted until they do. */
export async function flagDtrDay(
  deploymentId: number,
  date: string,
  note: string,
): Promise<DtrEntry> {
  const { data } = await http.post<{ data: DtrEntry }>(
    `/api/partner/interns/${deploymentId}/dtr/${date}/flag`,
    { note },
  )
  return data.data
}

/** Would countersigning (or returning) this report close the intern's deployment? Never writes. */
export async function reportCloseImpact(id: number): Promise<CloseImpact> {
  const { data } = await http.get<{ data: CloseImpact }>(`/api/partner/reports/${id}/close-impact`)
  return data.data
}
