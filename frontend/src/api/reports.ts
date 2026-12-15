import http from '@/lib/http'
import { filterParams } from '@/api/analytics'
import { saveDownload } from '@/lib/download'
import type { AnalyticsFilters, ReportFormat, ReportType } from '@/types/analytics'

/**
 * Downloads a report through the axios instance (so the session cookie is sent) and saves it
 * with the server's file name.
 */
export async function download(
  type: ReportType,
  format: ReportFormat,
  filters: Partial<AnalyticsFilters>,
): Promise<void> {
  const response = await http.get<Blob>(`/api/reports/${type}`, {
    params: { ...filterParams(filters), format },
    responseType: 'blob',
  })
  saveDownload(response, `gias-${type}.${format}`)
}
