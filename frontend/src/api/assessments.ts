import http from '@/lib/http'
import type {
  Assessment,
  AssessmentSettings,
  AttemptReview,
  CurrentAttempt,
  ProgramAssessmentStatus,
  ProgramSkill,
  PublishCheck,
  ResultRow,
  ItemInput,
  StudentAssessmentOverview,
  StudentResults,
} from '@/types/assessments'

/** Coordinators work on their own program; an admin passes programId. */
function scope(programId: number | null): Record<string, number> {
  return programId ? { program_id: programId } : {}
}

// ---- Program skills (coordinator / admin) ----

export async function listProgramSkills(programId: number | null): Promise<ProgramSkill[]> {
  const { data } = await http.get<{ data: ProgramSkill[] }>('/api/program-skills', {
    params: scope(programId),
  })
  return data.data
}

export async function createProgramSkill(
  name: string,
  programId: number | null,
): Promise<ProgramSkill> {
  const { data } = await http.post<{ data: ProgramSkill }>('/api/program-skills', {
    name,
    ...scope(programId),
  })
  return data.data
}

export async function updateProgramSkill(
  id: number,
  changes: { name?: string; is_active?: boolean },
): Promise<ProgramSkill> {
  const { data } = await http.put<{ data: ProgramSkill }>(`/api/program-skills/${id}`, changes)
  return data.data
}

export async function deleteProgramSkill(id: number): Promise<void> {
  await http.delete(`/api/program-skills/${id}`)
}

// ---- Builder (coordinator / admin) ----

export async function listVersions(programId: number | null): Promise<Assessment[]> {
  const { data } = await http.get<{ data: Assessment[] }>('/api/assessments', {
    params: scope(programId),
  })
  return data.data
}

export async function getAssessment(id: number): Promise<Assessment> {
  const { data } = await http.get<{ data: Assessment }>(`/api/assessments/${id}`)
  return data.data
}

/** A new draft: a clone of the published version, or an empty one. */
export async function createDraft(programId: number | null): Promise<Assessment> {
  const { data } = await http.post<{ data: Assessment }>('/api/assessments', scope(programId))
  return data.data
}

export async function updateSettings(
  id: number,
  settings: AssessmentSettings,
): Promise<Assessment> {
  const { data } = await http.put<{ data: Assessment }>(`/api/assessments/${id}`, settings)
  return data.data
}

export async function addItem(id: number, item: ItemInput): Promise<Assessment> {
  const { data } = await http.post<{ data: Assessment }>(`/api/assessments/${id}/items`, item)
  return data.data
}

export async function updateItem(itemId: number, item: ItemInput): Promise<Assessment> {
  const { data } = await http.put<{ data: Assessment }>(`/api/assessment-items/${itemId}`, item)
  return data.data
}

export async function deleteItem(itemId: number): Promise<Assessment> {
  const { data } = await http.delete<{ data: Assessment }>(`/api/assessment-items/${itemId}`)
  return data.data
}

export async function reorder(id: number, itemIds: number[]): Promise<Assessment> {
  const { data } = await http.post<{ data: Assessment }>(`/api/assessments/${id}/reorder`, {
    item_ids: itemIds,
  })
  return data.data
}

export async function publishCheck(id: number): Promise<PublishCheck> {
  const { data } = await http.get<{ data: PublishCheck }>(`/api/assessments/${id}/publish-check`)
  return data.data
}

export async function publish(id: number): Promise<Assessment> {
  const { data } = await http.post<{ data: Assessment }>(`/api/assessments/${id}/publish`)
  return data.data
}

export async function newVersion(id: number): Promise<Assessment> {
  const { data } = await http.post<{ data: Assessment }>(`/api/assessments/${id}/new-version`)
  return data.data
}

// ---- Results (coordinator / admin) ----

export async function results(id: number): Promise<ResultRow[]> {
  const { data } = await http.get<{ data: ResultRow[] }>(`/api/assessments/${id}/results`)
  return data.data
}

export async function reviewAttempt(attemptId: number): Promise<AttemptReview> {
  const { data } = await http.get<{ data: AttemptReview }>(`/api/assessment-attempts/${attemptId}`)
  return data.data
}

export async function resetAttempt(attemptId: number, reason: string): Promise<AttemptReview> {
  const { data } = await http.post<{ data: AttemptReview }>(
    `/api/assessment-attempts/${attemptId}/reset`,
    { reason },
  )
  return data.data
}

export async function programStatus(programId: number): Promise<ProgramAssessmentStatus> {
  const { data } = await http.get<{ data: ProgramAssessmentStatus }>(
    `/api/programs/${programId}/assessment-status`,
  )
  return data.data
}

// ---- Student ----

export async function myAssessment(): Promise<StudentAssessmentOverview> {
  const { data } = await http.get<{ data: StudentAssessmentOverview }>('/api/student/assessment')
  return data.data
}

export async function start(): Promise<CurrentAttempt> {
  const { data } = await http.post<{ data: CurrentAttempt }>('/api/student/assessment/start')
  return data.data
}

export async function currentAttempt(attemptId: number): Promise<CurrentAttempt> {
  const { data } = await http.get<{ data: CurrentAttempt }>(`/api/student/attempts/${attemptId}`)
  return data.data
}

export async function saveAnswer(
  attemptId: number,
  answer: { item_id: number; option_id: number },
): Promise<{ item_id: number; answered: number; total: number; remaining_seconds: number | null }> {
  const { data } = await http.put<{
    data: { item_id: number; answered: number; total: number; remaining_seconds: number | null }
  }>(`/api/student/attempts/${attemptId}/answers`, answer)
  return data.data
}

export async function submit(attemptId: number): Promise<void> {
  await http.post(`/api/student/attempts/${attemptId}/submit`)
}

export async function myResults(): Promise<StudentResults> {
  const { data } = await http.get<{ data: StudentResults }>('/api/student/assessment-results')
  return data.data
}
