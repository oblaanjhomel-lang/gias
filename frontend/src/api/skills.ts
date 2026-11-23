import http from '@/lib/http'
import type { Trait } from '@/types/assessments'
import type {
  Importance,
  PartnerProgram,
  PartnerSkill,
  RecommendationSettings,
  Skill,
  WsmWeights,
} from '@/types/skills'

// WSM settings (admin) + read-only fuzzy config

export async function getSettings(): Promise<RecommendationSettings> {
  const { data } = await http.get<{ data: RecommendationSettings }>(
    '/api/admin/recommendation-settings',
  )
  return data.data
}

export async function updateSettings(values: WsmWeights): Promise<RecommendationSettings> {
  const { data } = await http.put<{ data: RecommendationSettings }>(
    '/api/admin/recommendation-settings',
    values,
  )
  return data.data
}

// Partner matching profile (Module 5R)

export async function getPartnerPrograms(): Promise<PartnerProgram[]> {
  const { data } = await http.get<{ data: PartnerProgram[] }>('/api/partner/programs')
  return data.data
}

export async function savePartnerPrograms(programIds: number[]): Promise<PartnerProgram[]> {
  const { data } = await http.put<{ data: PartnerProgram[] }>('/api/partner/programs', {
    program_ids: programIds,
  })
  return data.data
}

interface PartnerSkillsResponse {
  data: PartnerSkill[]
  meta: { available: Skill[] }
}

/** The needs for one accepted program, and that program's active skills to choose from. */
export async function getPartnerSkills(
  programId: number,
): Promise<{ selected: PartnerSkill[]; available: Skill[] }> {
  const { data } = await http.get<PartnerSkillsResponse>('/api/partner/skills', {
    params: { program_id: programId },
  })
  return { selected: data.data, available: data.meta.available }
}

export async function savePartnerSkills(
  programId: number,
  skills: { skill_id: number; importance: Importance }[],
): Promise<{ selected: PartnerSkill[]; available: Skill[] }> {
  const { data } = await http.put<PartnerSkillsResponse>('/api/partner/skills', {
    program_id: programId,
    skills,
  })
  return { selected: data.data, available: data.meta.available }
}

export async function getTraitPreferences(): Promise<Trait[]> {
  const { data } = await http.get<{ data: { traits: Trait[] } }>('/api/partner/trait-preferences')
  return data.data.traits
}

export async function saveTraitPreferences(traits: Trait[]): Promise<Trait[]> {
  const { data } = await http.put<{ data: { traits: Trait[] } }>('/api/partner/trait-preferences', {
    traits,
  })
  return data.data.traits
}
