import http from '@/lib/http'
import type { Dashboard, HostingHistory, HostingHistoryRow } from '@/types/dashboard'

/** The signed-in user's dashboard numbers (shape depends on the role). */
export async function get(): Promise<Dashboard> {
  const { data } = await http.get<{ data: Dashboard }>('/api/dashboard')
  return data.data
}

/** Partner: interns hosted per academic term and program, counts only (last 8 terms). */
export async function hostingHistory(): Promise<HostingHistory> {
  const { data } = await http.get<{
    data: HostingHistoryRow[]
    meta: { totals: HostingHistory['totals'] }
  }>('/api/partner/hosting-history')
  return { rows: data.data, totals: data.meta.totals }
}
