import http from '@/lib/http'
import type { FaceCapture, FaceEnrolment, FaceEnrolmentSummary } from '@/types/face'

// Student

export async function getSummary(): Promise<FaceEnrolmentSummary> {
  const { data } = await http.get<{ data: FaceEnrolmentSummary }>('/api/student/face-enrolment')
  return data.data
}

/** Consent is given by submitting. A pending submission is replaced. */
export async function submit(capture: FaceCapture): Promise<FaceEnrolment> {
  const form = new FormData()
  form.append('photo', capture.photo, 'selfie.jpg')
  form.append('embedding', JSON.stringify(capture.embedding))
  form.append('consent', '1')
  const { data } = await http.post<{ data: FaceEnrolment }>('/api/student/face-enrolment', form)
  return data.data
}

/** Withdraws consent: every selfie and face template is deleted. */
export async function withdraw(): Promise<void> {
  await http.delete('/api/student/face-enrolment')
}

// Review (admin, coordinator)

export async function queue(): Promise<FaceEnrolment[]> {
  const { data } = await http.get<{ data: FaceEnrolment[] }>('/api/face-enrolments')
  return data.data
}

export async function approve(id: number): Promise<FaceEnrolment> {
  const { data } = await http.post<{ data: FaceEnrolment }>(`/api/face-enrolments/${id}/approve`)
  return data.data
}

export async function returnEnrolment(id: number, reason: string): Promise<FaceEnrolment> {
  const { data } = await http.post<{ data: FaceEnrolment }>(`/api/face-enrolments/${id}/return`, {
    reason,
  })
  return data.data
}

/**
 * The selfie as an object URL (the request carries the session). Revoke it when done.
 */
export async function photoUrl(id: number): Promise<string> {
  const { data } = await http.get<Blob>(`/api/face-enrolments/${id}/photo`, {
    responseType: 'blob',
  })
  return URL.createObjectURL(data)
}
