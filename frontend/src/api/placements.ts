import http from '@/lib/http'
import type { PaginationMeta } from '@/types/accounts'
import type { DeploymentRecord, PlacementHistoryRow, PlacementItem } from '@/types/recommendations'

/** The students of the school year being viewed, each with their placement that year. */
export async function history(params: {
  search: string
  program_id: string
  page: number
}): Promise<{ data: PlacementHistoryRow[]; meta: PaginationMeta }> {
  const { data } = await http.get<{ data: PlacementHistoryRow[]; meta: PaginationMeta }>(
    '/api/placements/history',
    {
      params: {
        search: params.search || undefined,
        program_id: params.program_id || undefined,
        page: params.page,
      },
    },
  )
  return data
}

/** The only way a student gets placed: an explicit coordinator / admin action. */
export async function place(item: PlacementItem): Promise<DeploymentRecord> {
  const { data } = await http.post<{ data: DeploymentRecord }>('/api/placements', item)
  return data.data
}

/** All-or-nothing: a failure rolls back every item and names the failing one. */
export async function placeBatch(items: PlacementItem[]): Promise<DeploymentRecord[]> {
  const { data } = await http.post<{ data: DeploymentRecord[] }>('/api/placements/batch', { items })
  return data.data
}

export async function withdraw(deploymentId: number): Promise<DeploymentRecord> {
  const { data } = await http.patch<{ data: DeploymentRecord }>(
    `/api/placements/${deploymentId}/withdraw`,
  )
  return data.data
}
