// Mirrors backend RecommendationService output (via RecommendationResource), placements and suggestions.
import type { AssessmentReadiness } from '@/types/assessments'
import type { PlacementMethod } from '@/types/auth'
import type { Level } from '@/types/skills'

export type Algorithm = 'cos' | 'wsm' | 'fuzzy'

export const ALGORITHMS: Algorithm[] = ['cos', 'wsm', 'fuzzy']

export const ALGORITHM_LABELS: Record<Algorithm, string> = {
  cos: 'Cosine similarity',
  wsm: 'Weighted sum (WSM)',
  fuzzy: 'Fuzzy logic',
}

/** What a stored placement was made with. */
export type PlacementMethodUsed = Algorithm | 'random' | 'preference' | 'manual'

/** A student of a past school year (GET /api/placements/history). `id` = user id. */
export interface PlacementHistoryRow {
  id: number
  name: string
  student_number: string
  program: string | null
  placement: {
    deployment_id: number
    company_name: string
    city: string
    start_date: string
    status: 'active' | 'completed' | 'closed' | 'withdrawn'
    /** null: placed before this was recorded. */
    method: PlacementMethodUsed | null
    /** The partner's rank by that method (skills-based only). */
    rank: number | null
  } | null
}

/** The page's algorithm tabs. */
export type RecommendationView = Algorithm | 'compare'

export interface PlacementInfo {
  deployment_id: number
  partner_id: number
  company_name: string
  start_date?: string | null
}

/** A student in the "awaiting placement" queue. `id` is the user id. */
export interface PlacementStudent {
  id: number
  name: string
  program: string | null
  placement_method: PlacementMethod | null
  city: string
  top_skills: { name: string; level: Level }[]
  skills_count: number
  /** Student-preference programs: the student's choices (company names), first choice first. */
  preferences: string[]
  placement: PlacementInfo | null
  /** Module 5R: only "ready" students (both tests submitted) can be ranked or placed. */
  assessment: AssessmentReadiness
}

export interface RankedPartner {
  /** Partner user id. */
  id: number
  company_name: string
  city: string
  province: string
  distance_km: number | null
  intern_slots: number
  open: number
  skills_needed: number
  skills_matched: number
  is_current_placement: boolean
}

export interface RankEntry {
  partner_id: number
  score: number
  rank: number
}

export interface CompareRow {
  partner_id: number
  company_name: string
  cos: { score: number; rank: number }
  wsm: { score: number; rank: number }
  fuzzy: { score: number; rank: number }
  average_rank: number
}

export interface NeededSkill {
  skill_id: number
  name: string
  importance: 1 | 2
  /** null when the student doesn't have it. */
  level: Level | null
}

export interface CosineExplanation {
  score: number
  dot: number
  norm_s: number
  norm_p: number
  needed: NeededSkill[]
  matched: NeededSkill[]
  missing_required: NeededSkill[]
}

export type WsmCriterion = 'coverage' | 'proficiency' | 'proximity' | 'slots'

export interface WsmExplanation {
  score: number
  criteria: { key: WsmCriterion; value: number; weight: number; contribution: number }[]
  distance_km: number | null
  open: number
}

export interface FuzzyExplanation {
  score: number
  fit: number
  fit_membership: { low: number; medium: number; high: number }
  distance_km: number
  distance_missing: boolean
  distance_membership: { near: number; mid: number; far: number }
  rules_fired: { fit: string; distance: string; then: string; strength: number }[]
  centroid: number
}

export interface Explanation {
  partner_id: number
  cos: CosineExplanation
  wsm: WsmExplanation
  fuzzy: FuzzyExplanation
}

export interface RecommendationResult {
  student: {
    id: number
    name: string
    program: { code: string; name: string } | null
    city: string
    province: string
    has_home_location: boolean
    placement_method: PlacementMethod | null
    /** Student-preference programs: the student's ranked choices; empty otherwise. */
    preferences: { choice: number; partner_id: number; company_name: string }[]
    skills: { skill_id: number; name: string; level: Level }[]
    placement: PlacementInfo | null
  }
  partners: RankedPartner[]
  rankings: Record<Algorithm, RankEntry[]>
  compare: CompareRow[]
  agreement: { all_agree: boolean; top: Record<Algorithm, number | null> }
  excluded: { id: number; company_name: string; city: string; intern_slots: number }[]
  explanations: Explanation[]
}

export interface DraftProposal {
  student: { id: number; name: string; program: string | null }
  partner: { id: number; company_name: string; city: string }
  /** null in a random draw or a placement by preference. */
  score: number | null
  /** Placement by preference: which of the student's choices they got (1 = first choice). */
  choice?: number
  distance_km: number | null
}

/** The random draw for random-draw programs (a "draft algorithm", and the placements' algorithm_used). */
export const RANDOM = 'random'

/** Placing by the students' own choices (student-preference programs). */
export const PREFERENCE = 'preference'

/** What a draft can be made with. */
export type DraftAlgorithm = Algorithm | typeof RANDOM | typeof PREFERENCE

export interface DraftPlan {
  algorithm: DraftAlgorithm
  proposals: DraftProposal[]
  unassigned: { id: number; name: string; program: string | null }[]
  /** Unplaced students who haven't submitted the skills assessment (left out of the draft). */
  not_assessed: {
    id: number
    name: string
    program: string | null
    assessment: AssessmentReadiness
  }[]
  /** Placement by preference: unplaced students who haven't chosen any partner yet. */
  no_preferences?: { id: number; name: string; program: string | null }[]
}

export interface DeploymentRecord {
  id: number
  status: 'active' | 'completed' | 'closed' | 'withdrawn'
  student: { id: number; name: string }
  partner: { id: number; company_name: string }
  algorithm_used: DraftAlgorithm | 'manual' | null
  rank_cos: number | null
  rank_wsm: number | null
  rank_fuzzy: number | null
  start_date: string | null
  end_date: string | null
}

export interface PlacementItem {
  student_id: number
  partner_id: number
  algorithm: DraftAlgorithm | 'manual' | null
  start_date: string
}

/** Student view (top 3 by WSM). */
export interface PartnerSuggestion {
  id: number
  company_name: string
  city: string
  province: string
  distance_km: number | null
  open: number
  score: number
}

/** Partner view (Revision R2): counts per accepted program only, never per-student data. */
export interface PartnerFitSummary {
  program: { code: string; name: string }
  placement_method: PlacementMethod
  /** Assessed (both tests submitted), unplaced students in the program. */
  assessed_unplaced: number
  /** Of those, how many score ≥ the fit threshold on WSM for this partner. */
  good_fit: number
}
