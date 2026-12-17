// Mirrors backend PlacementPreferencesResource (GET/PUT /api/student/placement-preferences).
import type { PlacementMethod } from '@/types/auth'

/** A partner the student can choose. `id` is the partner's user id. */
export interface PreferenceOption {
  id: number
  company_name: string
  city: string
  province: string
  open: number
  distance_km: number | null
}

export interface PreferenceChoice {
  /** 1 = first choice. */
  choice: number
  /** false when the partner has left the pool (deactivated, or no longer accepts the program). */
  available: boolean
  partner: PreferenceOption
}

export interface PlacementPreferences {
  placement_method: PlacementMethod | null
  /** true only when the student's program places by student preference. */
  enabled: boolean
  max_choices: number
  placement: { partner_id: number; company_name: string; start_date: string | null } | null
  /** When the current choices were made (earlier choices are served first). */
  submitted_at: string | null
  choices: PreferenceChoice[]
  /** Partners accepting the program, nearest first. */
  options: PreferenceOption[]
}
