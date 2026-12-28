// Mirrors backend SchoolYearOverviewResource (GET/POST /api/admin/school-years).
import type { AcademicTerm } from '@/types/analytics'

/** One year of the top bar's dropdown (GET /api/school-year-options). */
export interface SchoolYearOption {
  ay_start: number
  label: string
  is_current: boolean
}

export interface SchoolYearStudents {
  total: number
  active: number
  /** Inactive: archived when a later school year started. */
  archived: number
  pending: number
}

export interface SchoolYear {
  id: number
  /** 2027 = AY 2027–2028 */
  ay_start: number
  /** "AY 2027–2028" */
  label: string
  is_current: boolean
  started_at: string | null
  students: SchoolYearStudents
}

export interface SchoolYearOverview {
  current: (SchoolYear & { term: AcademicTerm; started_by: string | null }) | null
  /** The suggested next school year (current + 1). */
  next_ay_start: number
  /** What starting a new school year would do right now. */
  rollover: { archive: number; carry: number; move_pending: number }
  /** Newest first. */
  years: SchoolYear[]
  /** Set after a start: what it did. */
  result: { archived: number; carried: number; moved_pending: number } | null
}
