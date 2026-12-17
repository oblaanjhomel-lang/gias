import http from '@/lib/http'
import type { PlacementPreferences } from '@/types/placementPreferences'

/** Student: own partner choices and what they can choose from. */
export async function get(): Promise<PlacementPreferences> {
  const { data } = await http.get<{ data: PlacementPreferences }>(
    '/api/student/placement-preferences',
  )
  return data.data
}

/** Student: replace the choices (partner user ids, first choice first; [] clears them). */
export async function save(partnerIds: number[]): Promise<PlacementPreferences> {
  const { data } = await http.put<{ data: PlacementPreferences }>(
    '/api/student/placement-preferences',
    { partner_ids: partnerIds },
  )
  return data.data
}
