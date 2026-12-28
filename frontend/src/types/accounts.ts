// Mirrors backend DeanResource / CoordinatorResource / IndustryPartnerResource / ProgramResource.
import type { InstituteSummary, Program, Status } from '@/types/auth'

export type { Program, Status }

/** Mirrors backend App\Enums\Province. */
export const PROVINCES = [
  'Davao del Norte',
  'Davao City',
  'Davao de Oro',
  'Davao del Sur',
  'Davao Oriental',
  'Davao Occidental',
] as const

export type Province = (typeof PROVINCES)[number]

export type GeocodeStatus = 'pending' | 'located' | 'failed' | 'manual'

/** Statuses an admin can set directly (pending is only for self-registered accounts). */
export type ManagedStatus = 'active' | 'inactive'

/** `deans` is for the Admin only. */
export type AccountTab = 'deans' | 'coordinators' | 'partners'

export interface Institute extends InstituteSummary {
  programs?: Program[]
}

export interface Dean {
  id: number
  name: string
  email: string
  status: Status
  institute: Institute | null
  last_login_at: string | null
  created_at: string
}

export interface Coordinator {
  id: number
  name: string
  email: string
  status: Status
  program: Program | null
  last_login_at: string | null
  created_at: string
}

export interface IndustryPartner {
  /** The partner's USER id (what /api/admin/partners/{id} takes). */
  id: number
  email: string
  status: Status
  company_name: string
  contact_person: string
  contact_number: string | null
  address: string
  city: string
  province: Province
  intern_slots: number
  latitude: number | null
  longitude: number | null
  geocode_status: GeocodeStatus
  created_at: string
}

/** Mirrors backend PartnerDetailResource. Optional fields are not sent to students. */
export interface PartnerDetail {
  /** The partner's USER id. */
  id: number
  company_name: string
  status: Status
  city: string
  province: Province
  /** Has a pin on the map. */
  located: boolean
  intern_slots: number
  filled: number
  open: number
  programs: {
    id: number
    code: string
    name: string
    /** importance: 1 preferred, 2 required. */
    skills?: { name: string; importance: number }[]
  }[]
  address?: string
  contact_person?: string
  contact_number?: string | null
  email?: string
  /**
   * Interns the viewer works with: the current ones, or everyone placed here in the past school
   * year being viewed. `filled` counts every program's; in a past
   * year only the viewer's own students (not the withdrawn ones).
   */
  interns?: {
    id: number
    name: string
    program: string | null
    start_date: string
    status: 'active' | 'completed' | 'closed' | 'withdrawn'
  }[]
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface Paginated<T, M extends object = object> {
  data: T[]
  meta: PaginationMeta & M
}

export interface CoordinatorListMeta {
  programs_without_active_coordinator: Program[]
}

export interface DeanListMeta {
  institutes_without_active_dean: Institute[]
}

export interface ListParams {
  search?: string
  status?: Status | ''
  page?: number
}

export interface CoordinatorPayload {
  name: string
  email: string
  program_id: number | null
  status?: ManagedStatus
}

export interface DeanPayload {
  name: string
  email: string
  institute_id: number | null
  status?: ManagedStatus
}

export interface PartnerPayload {
  company_name: string
  contact_person: string
  email: string
  contact_number: string | null
  address: string
  city: string
  province: Province | ''
  intern_slots: number | null
  status?: ManagedStatus
  /** Manual pin; send both or neither. */
  latitude?: number
  longitude?: number
}
