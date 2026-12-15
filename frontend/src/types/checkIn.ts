// Mirrors backend CheckInSettingsResource.

export interface CheckInSettings {
  /** How far (metres) a photo check-in may be from the partner's pin. */
  radius_m: number
  min_radius_m: number
  max_radius_m: number
  default_radius_m: number
  updated_at: string | null
  updated_by: string | null
}

// Photo check-in (mirrors backend CheckInService::today() and CheckInAttemptResource).

export type CheckInSlotName = 'am_in' | 'am_out' | 'pm_in' | 'pm_out'

/** Why an attempt isn't verified. */
export type CheckInFlag = 'face' | 'liveness' | 'location' | 'pin'

export interface CheckInSlot {
  slot: CheckInSlotName
  /** "08:02", or null while empty. */
  time: string | null
  /** check_in: from a photo check-in; manual: typed by hand. */
  source: 'check_in' | 'manual' | null
  flags: CheckInFlag[]
  attempts: number
  /** Retries are allowed until then. */
  window_ends_at: string | null
  /** A check-in (or a retry) can be started now. */
  open: boolean
}

export interface CheckInToday {
  date: string
  ready: boolean
  not_ready_reason: string | null
  partner: { company_name: string; pin_confirmed: boolean; has_pin: boolean } | null
  radius_m: number
  window_minutes: number
  slots: CheckInSlot[]
}

export interface CheckInChallenge {
  token: string
  prompt: 'blink' | 'turn_left' | 'turn_right'
  expires_at: string
}

export interface CheckInAttempt {
  id: number
  slot: CheckInSlotName
  date: string
  time: string
  attempted_at: string
  prompt: CheckInChallenge['prompt']
  liveness_passed: boolean
  face_score: number
  face_passed: boolean
  distance_m: number | null
  accuracy_m: number | null
  radius_m: number
  location_passed: boolean
  pin_confirmed: boolean
  flags: CheckInFlag[]
  verified: boolean
}

export interface CheckInResult {
  attempt: CheckInAttempt
  /** The attempt the slot keeps (the first passing one, else the best face score). */
  kept: CheckInAttempt
  window_ends_at: string
}

export const SLOT_LABELS: Record<CheckInSlotName, string> = {
  am_in: 'AM in',
  am_out: 'AM out',
  pm_in: 'PM in',
  pm_out: 'PM out',
}

export const FLAG_LABELS: Record<CheckInFlag, string> = {
  face: 'Face didn’t match your approved selfie',
  liveness: 'Prompt not done in time',
  location: 'Not within the partner site',
  pin: 'Partner hasn’t confirmed their site pin',
}
