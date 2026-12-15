import http from '@/lib/http'
import type { Position } from '@/lib/location'
import type {
  CheckInAttempt,
  CheckInChallenge,
  CheckInResult,
  CheckInSettings,
  CheckInSlotName,
  CheckInToday,
} from '@/types/checkIn'
import type { FaceCapture } from '@/types/face'

/** Admin only. */
export async function getSettings(): Promise<CheckInSettings> {
  const { data } = await http.get<{ data: CheckInSettings }>('/api/admin/check-in-settings')
  return data.data
}

/** Admin only. */
export async function updateSettings(radiusM: number): Promise<CheckInSettings> {
  const { data } = await http.put<{ data: CheckInSettings }>('/api/admin/check-in-settings', {
    radius_m: radiusM,
  })
  return data.data
}

// Student

export async function today(): Promise<CheckInToday> {
  const { data } = await http.get<{ data: CheckInToday }>('/api/student/check-ins/today')
  return data.data
}

/** A random liveness prompt and a one-time token for one attempt. */
export async function challenge(slot: CheckInSlotName): Promise<CheckInChallenge> {
  const { data } = await http.post<{ data: CheckInChallenge }>('/api/student/check-ins/challenge', {
    slot,
  })
  return data.data
}

export async function attempt(input: {
  token: string
  slot: CheckInSlotName
  capture: FaceCapture
  livenessPassed: boolean
  position: Position | null
}): Promise<CheckInResult> {
  const form = new FormData()
  form.append('token', input.token)
  form.append('slot', input.slot)
  form.append('photo', input.capture.photo, 'check-in.jpg')
  form.append('embedding', JSON.stringify(input.capture.embedding))
  form.append('liveness_passed', input.livenessPassed ? '1' : '0')
  if (input.position) {
    form.append('latitude', String(input.position.latitude))
    form.append('longitude', String(input.position.longitude))
    form.append('accuracy_m', String(Math.round(input.position.accuracy)))
  }
  const { data } = await http.post<{
    data: CheckInAttempt
    meta: { kept: CheckInAttempt; window_ends_at: string }
  }>('/api/student/check-ins', form)
  return { attempt: data.data, kept: data.meta.kept, window_ends_at: data.meta.window_ends_at }
}
