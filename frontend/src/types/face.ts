// Mirrors backend FaceEnrolmentResource / FaceEnrolmentSummaryResource.

export type FaceEnrolmentStatus = 'pending' | 'approved' | 'returned' | 'replaced'

export interface FaceEnrolment {
  id: number
  status: FaceEnrolmentStatus
  /** False once the selfie has been deleted (returned / replaced). */
  has_photo: boolean
  consent_version: string
  consented_at: string
  submitted_at: string | null
  reviewed_at: string | null
  review_note: string | null
  /** Only in the review queue. */
  student?: {
    /** User id. */
    id: number
    name: string
    email: string
    student_number: string
    program: string | null
  }
}

export interface FaceEnrolmentSummary {
  approved: FaceEnrolment | null
  pending: FaceEnrolment | null
  /** The latest returned enrolment, while nothing newer is waiting. */
  returned: FaceEnrolment | null
  consent_version: string
}

/** What the camera step produces: the selfie and the face template computed from it. */
export interface FaceCapture {
  photo: Blob
  embedding: number[]
}

/**
 * Version of the consent text in FaceConsentNotice.vue (backend config gias.face.consent_version).
 * Change both when the text changes.
 */
export const FACE_CONSENT_VERSION = '2026-12-15'
