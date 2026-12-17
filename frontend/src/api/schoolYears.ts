import http from '@/lib/http'
import type { SchoolYearOverview } from '@/types/schoolYears'

/** Admin: the current school year, past ones, and what starting a new one would do. */
export async function overview(): Promise<SchoolYearOverview> {
  const { data } = await http.get<{ data: SchoolYearOverview }>('/api/admin/school-years')
  return data.data
}

/** Admin: start school year `ayStart` (2027 = AY 2027–2028). Archives the earlier year's students. */
export async function start(ayStart: number): Promise<SchoolYearOverview> {
  const { data } = await http.post<{ data: SchoolYearOverview }>('/api/admin/school-years', {
    ay_start: ayStart,
  })
  return data.data
}
