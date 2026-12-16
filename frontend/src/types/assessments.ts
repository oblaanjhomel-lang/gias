// Mirrors the Module 5R backend resources (program skills, the skills assessment, attempts).

export type AssessmentStatus = 'draft' | 'published' | 'archived'
export type AttemptStatus = 'in_progress' | 'submitted' | 'voided'
/** not_required: the program places by random draw (no skills test). */
export type ProgressStatus = 'none' | 'in_progress' | 'submitted' | 'not_required'

export const LEVEL_LABELS: Record<number, string> = {
  0: 'None',
  1: 'Beginner',
  2: 'Intermediate',
  3: 'Advanced',
}

export interface ProgramSkill {
  id: number
  program_id: number
  name: string
  is_active: boolean
  items_count: number
  partners_count: number
  students_count: number
}

export interface BuilderOption {
  id: number
  position: number
  label: string
  is_correct: boolean
}

export interface BuilderItem {
  id: number
  position: number
  prompt: string
  skill: { id: number; name: string; is_active: boolean } | null
  options: BuilderOption[]
}

export interface Assessment {
  id: number
  program_id: number
  program?: { id: number; code: string; name: string }
  version: number
  title: string
  instructions: string | null
  time_limit_minutes: number | null
  beginner_min: number
  intermediate_min: number
  advanced_min: number
  status: AssessmentStatus
  locked: boolean
  published_at: string | null
  created_by?: string | null
  items_count?: number
  attempts_count?: number
  items?: BuilderItem[]
}

export interface AssessmentSettings {
  title?: string
  instructions?: string | null
  time_limit_minutes?: number | null
  beginner_min?: number
  intermediate_min?: number
  advanced_min?: number
}

export interface ItemInput {
  prompt: string
  skill_id: number
  options: { label: string; is_correct: boolean }[]
}

export interface PublishCheck {
  ok: boolean
  checks: { key: string; label: string; passed: boolean; detail: string | null }[]
}

export interface SkillResult {
  skill_id: number
  name: string
  correct?: number
  total?: number
  percent: number
  level: number
  level_label?: string
}

export interface ResultRow {
  student: { id: number; name: string; student_number: string | null }
  status: 'not_started' | AttemptStatus
  attempt: {
    id: number
    version: number | null
    started_at: string | null
    submitted_at: string | null
    auto_submitted: boolean
    score_percent: number | null
    results: SkillResult[] | null
    void_reason: string | null
  } | null
}

export interface AttemptReview {
  id: number
  status: AttemptStatus
  version: number
  student: { id: number; name: string }
  started_at: string | null
  submitted_at: string | null
  auto_submitted: boolean
  score_percent: number | null
  results: SkillResult[] | null
  voided: { by: string | null; at: string | null; reason: string | null } | null
  items: {
    id: number
    number: number
    prompt: string
    skill: string | null
    options: { id: number; label: string; is_correct: boolean }[]
    chosen_option_id: number | null
    is_correct: boolean
  }[]
}

export interface ProgramAssessmentStatus {
  program_id: number
  published: boolean
  students_not_ready: number
}

/** A student's skills assessment status; "ready" = submitted (needed to be recommended / placed). */
export interface AssessmentReadiness {
  status: ProgressStatus
  ready: boolean
}

// Student side (never carries correct answers)

export interface AttemptBrief {
  id: number
  status: AttemptStatus
  started_at: string | null
  expires_at: string | null
  submitted_at: string | null
  auto_submitted: boolean
  remaining_seconds: number | null
  answered: number
  total: number
}

export interface AssessmentBrief {
  id: number
  version: number
  title: string
  instructions: string | null
  time_limit_minutes: number | null
  item_count: number
}

export interface StudentAssessmentOverview {
  /** false when the program places by random draw: there is no skills test to take. */
  required: boolean
  available: boolean
  assessment: AssessmentBrief | null
  attempt: AttemptBrief | null
}

export interface AttemptItem {
  id: number
  number: number
  prompt: string
  options: { id: number; label: string }[]
  answer: { option_id: number | null } | null
}

export interface CurrentAttempt {
  attempt: AttemptBrief
  assessment: AssessmentBrief
  items: AttemptItem[]
}

export type StudentResults =
  | { submitted: false }
  | {
      submitted: true
      submitted_at: string | null
      auto_submitted: boolean
      score_percent: number | null
      results: SkillResult[]
    }
