import http from '@/lib/http'
import type { Program } from '@/types/accounts'
import type { PlacementMethod, PlacementMethodState } from '@/types/auth'

export async function list(): Promise<Program[]> {
  const { data } = await http.get<{ data: Program[] }>('/api/programs')
  return data.data
}

/** Admin: every program; dean: their institute's. */
export async function listManaged(): Promise<Program[]> {
  const { data } = await http.get<{ data: Program[] }>('/api/admin/programs')
  return data.data
}

/** Coordinator: own program (programId null); admin and dean: the chosen program. */
export async function getPlacementMethod(programId: number | null): Promise<PlacementMethodState> {
  const { data } = await http.get<{ data: PlacementMethodState }>('/api/placement-method', {
    params: programId === null ? {} : { program_id: programId },
  })
  return data.data
}

export async function updatePlacementMethod(
  method: PlacementMethod,
  programId: number | null,
): Promise<PlacementMethodState> {
  const { data } = await http.put<{ data: PlacementMethodState }>('/api/placement-method', {
    placement_method: method,
    ...(programId === null ? {} : { program_id: programId }),
  })
  return data.data
}
