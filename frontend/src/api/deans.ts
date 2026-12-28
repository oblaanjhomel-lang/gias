import http from '@/lib/http'
import type {
  Dean,
  DeanListMeta,
  DeanPayload,
  Institute,
  ListParams,
  ManagedStatus,
  Paginated,
} from '@/types/accounts'

/** Admin only: Institute Dean accounts. */
const BASE = '/api/admin/deans'

export async function list(params: ListParams = {}): Promise<Paginated<Dean, DeanListMeta>> {
  const { data } = await http.get<Paginated<Dean, DeanListMeta>>(BASE, {
    params: {
      search: params.search || undefined,
      status: params.status || undefined,
      page: params.page,
    },
  })
  return data
}

/** Every institute with its programs. */
export async function institutes(): Promise<Institute[]> {
  const { data } = await http.get<{ data: Institute[] }>('/api/admin/institutes')
  return data.data
}

export async function create(payload: DeanPayload): Promise<Dean> {
  const { data } = await http.post<{ data: Dean }>(BASE, payload)
  return data.data
}

export async function update(id: number, payload: DeanPayload): Promise<Dean> {
  const { data } = await http.put<{ data: Dean }>(`${BASE}/${id}`, payload)
  return data.data
}

export async function setStatus(id: number, status: ManagedStatus): Promise<Dean> {
  const { data } = await http.patch<{ data: Dean }>(`${BASE}/${id}/status`, { status })
  return data.data
}

export async function remove(id: number): Promise<void> {
  await http.delete(`${BASE}/${id}`)
}
