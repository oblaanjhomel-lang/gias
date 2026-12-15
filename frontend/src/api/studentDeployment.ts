import axios from 'axios'
import http from '@/lib/http'
import { saveDownload } from '@/lib/download'
import type {
  DeploymentDetail,
  DtrEntry,
  DtrEntryPayload,
  DtrMonthMeta,
  DtrWeekMeta,
  ReportPayload,
  WeeklyReport,
} from '@/types/monitoring'

/** The student's active (or latest) deployment; null if they've never been placed (404). */
export async function getDeployment(): Promise<DeploymentDetail | null> {
  try {
    const { data } = await http.get<{ data: DeploymentDetail }>('/api/student/deployment')
    return data.data
  } catch (e) {
    if (axios.isAxiosError(e) && e.response?.status === 404) return null
    throw e
  }
}

/** Create the week's draft (or update it while still draft / returned). Dates are computed by the server. */
export async function saveDraft(weekNumber: number, payload: ReportPayload): Promise<WeeklyReport> {
  const { data } = await http.post<{ data: WeeklyReport }>('/api/student/reports', {
    week_number: weekNumber,
    ...payload,
  })
  return data.data
}

export async function updateReport(id: number, payload: ReportPayload): Promise<WeeklyReport> {
  const { data } = await http.put<{ data: WeeklyReport }>(`/api/student/reports/${id}`, payload)
  return data.data
}

export async function submitReport(id: number): Promise<WeeklyReport> {
  const { data } = await http.post<{ data: WeeklyReport }>(`/api/student/reports/${id}/submit`)
  return data.data
}

// Revision R5: Daily Time Record

/** One week's DTR with its report and whether it can still change. */
export async function getDtrWeek(
  week: number,
): Promise<{ entries: DtrEntry[]; meta: DtrWeekMeta }> {
  const { data } = await http.get<{ data: DtrEntry[]; meta: DtrWeekMeta }>('/api/student/dtr', {
    params: { week },
  })
  return { entries: data.data, meta: data.meta }
}

/** A calendar month (YYYY-MM) with days logged, total hours and late entries. */
export async function getDtrMonth(
  month: string,
): Promise<{ entries: DtrEntry[]; meta: DtrMonthMeta }> {
  const { data } = await http.get<{ data: DtrEntry[]; meta: DtrMonthMeta }>('/api/student/dtr', {
    params: { month },
  })
  return { entries: data.data, meta: data.meta }
}

/** Create or update the day's entry (the server finds or creates the week's draft). */
export async function saveDtrEntry(date: string, payload: DtrEntryPayload): Promise<DtrEntry> {
  const { data } = await http.put<{ data: DtrEntry }>(`/api/student/dtr/${date}`, payload)
  return data.data
}

export async function deleteDtrEntry(date: string): Promise<void> {
  await http.delete(`/api/student/dtr/${date}`)
}

/** The month's DTR as a PDF (Civil Service Form 48 style). */
export async function downloadDtrPdf(month: string): Promise<void> {
  const response = await http.get<Blob>('/api/student/dtr/pdf', {
    params: { month },
    responseType: 'blob',
  })
  saveDownload(response, `dtr-${month}.pdf`)
}
