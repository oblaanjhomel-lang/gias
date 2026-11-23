// Mirrors the Module 5R backend resources (program skills, assessments, attempts).

export type AssessmentKind = 'skills' | 'personality'
export type AssessmentStatus = 'draft' | 'published' | 'archived'
export type AttemptStatus = 'in_progress' | 'submitted' | 'voided'
export type ProgressStatus = 'none' | 'in_progress' | 'submitted'

export type Trait =
  'openness' | 'conscientiousness' | 'extraversion' | 'agreeableness' | 'emotional_stability'

export const TRAITS: Trait[] = [
  'openness',
  'conscientiousness',
  'extraversion',
  'agreeableness',
  'emotional_stability',
]

export const TRAIT_LABELS: Record<Trait, string> = {
  openness: 'Openness',
  conscientiousness: 'Conscientiousness',
  extraversion: 'Extraversion',
  agreeableness: 'Agreeableness',
  emotional_stability: 'Emotional stability',
}

/** One plain-language line per trait (partner preferences, results pages). */
export const TRAIT_DESCRIPTIONS: Record<Trait, string> = {
  openness: 'Curious, imaginative, open to new ideas and ways of working.',
  conscientiousness: 'Organized, dependable, careful with tasks and deadlines.',
  extraversion: 'Outgoing, energized by people, comfortable speaking up.',
  agreeableness: 'Cooperative, considerate, easy to work with.',
  emotional_stability: 'Calm under pressure, steady when things go wrong.',
}

export const LEVEL_LABELS: Record<number, string> = {
  0: 'None',
  1: 'Beginner',
  2: 'Intermediate',
  3: 'Advanced',
}

export const LIKERT_LABELS = [
  'Strongly disagree',
  'Disagree',
  'Neither agree nor disagree',
  'Agree',
  'Strongly agree',
]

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
  trait: Trait | null
  reverse_keyed: boolean
  options: BuilderOption[]
}

export interface Assessment {
  id: number
  program_id: number
  program?: { id: number; code: string; name: string }
  kind: AssessmentKind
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

export interface SkillsItemInput {
  prompt: string
  skill_id: number
  options: { label: string; is_correct: boolean }[]
}

export interface PersonalityItemInput {
  prompt: string
  trait: Trait
  reverse_keyed: boolean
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

export interface TraitResult {
  trait: Trait
  mean: number | null
  percent: number | null
  band: 'low' | 'average' | 'high' | null
  answered?: number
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
    results: SkillResult[] | TraitResult[] | null
    void_reason: string | null
  } | null
}

export interface AttemptReview {
  id: number
  kind: AssessmentKind
  status: AttemptStatus
  version: number
  student: { id: number; name: string }
  started_at: string | null
  submitted_at: string | null
  auto_submitted: boolean
  consent_at: string | null
  score_percent: number | null
  results: SkillResult[] | TraitResult[] | null
  voided: { by: string | null; at: string | null; reason: string | null } | null
  items: {
    id: number
    number: number
    prompt: string
    skill: string | null
    trait: Trait | null
    reverse_keyed: boolean
    options: { id: number; label: string; is_correct: boolean }[]
    chosen_option_id: number | null
    likert: number | null
    is_correct: boolean | null
  }[]
}

export interface ProgramAssessmentStatus {
  program_id: number
  skills_published: boolean
  personality_published: boolean
  students_not_ready: number
}

export interface AssessmentReadiness {
  skills: ProgressStatus
  personality: ProgressStatus
  ready: boolean
}

// Student side (never carries correct answers)

export interface AttemptBrief {
  id: number
  kind: AssessmentKind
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
  kind: AssessmentKind
  version: number
  title: string
  instructions: string | null
  time_limit_minutes: number | null
  item_count: number
}

export interface StudentAssessmentOverview {
  kind: AssessmentKind
  available: boolean
  assessment: AssessmentBrief | null
  attempt: AttemptBrief | null
}

export interface AttemptItem {
  id: number
  number: number
  prompt: string
  options: { id: number; label: string }[]
  answer: { option_id: number | null; likert: number | null } | null
}

export interface CurrentAttempt {
  attempt: AttemptBrief
  assessment: AssessmentBrief
  items: AttemptItem[]
}

export interface StudentResults {
  skills: {
    submitted_at: string | null
    auto_submitted: boolean
    score_percent: number | null
    results: SkillResult[]
  } | null
  personality: {
    submitted_at: string | null
    auto_submitted: boolean
    score_percent: null
    results: TraitResult[]
  } | null
}
