// Mirrors backend App\Http\Resources\UserResource.

export type Role = 'admin' | 'dean' | 'coordinator' | 'partner' | 'student'

/** `rejected` = registration returned by a reviewer (shown as "Returned"). */
export type Status = 'pending' | 'active' | 'inactive' | 'rejected'

export interface Program {
  id: number
  code: string
  name: string
  /** Hours that must be countersigned to complete OJT (Module 6). */
  required_ojt_hours?: number
  placement_method?: PlacementMethod
}

/**
 * How a program places its students: skills (skills test + recommendations), random_draw (no
 * skills test; GIAS draws students in random order, each gets the nearest partner with a slot)
 * or student_preference (no skills test; each student ranks up to 3 partners, and the
 * coordinator places by those choices).
 */
export type PlacementMethod = 'skills' | 'random_draw' | 'student_preference'

/** GET/PUT /api/placement-method */
export interface PlacementMethodState {
  program_id: number
  program_code: string
  placement_method: PlacementMethod
  /** Active placements in the program; while any, the method can't change. */
  active_placements: number
  locked: boolean
}

/** A DNSC institute; an Institute Dean manages its programs. */
export interface InstituteSummary {
  id: number
  code: string
  name: string
}

export interface User {
  id: number
  name: string
  email: string
  role: Role
  status: Status
  program: Program | null
  /** Deans only. */
  institute: InstituteSummary | null
  last_login_at: string | null
}

export interface LoginPayload {
  email: string
  password: string
  remember: boolean
}
