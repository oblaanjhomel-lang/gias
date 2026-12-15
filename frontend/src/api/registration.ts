import http from '@/lib/http'
import { csrf } from '@/api/auth'
import type { PartnerRegistrationPayload, StudentRegistrationPayload } from '@/types/approvals'

/**
 * Returns the confirmation message (who reviews the registration). JSON, or multipart when
 * the student consented to photo check-in (selfie + face template).
 */
export async function registerStudent(payload: StudentRegistrationPayload): Promise<string> {
  const { face, ...fields } = payload
  let body: StudentRegistrationPayload | FormData = fields

  if (face) {
    const form = new FormData()
    for (const [key, value] of Object.entries(fields)) {
      if (value !== null) form.append(key, String(value))
    }
    form.append('face_photo', face.photo, 'selfie.jpg')
    form.append('face_embedding', JSON.stringify(face.embedding))
    form.append('face_consent', '1')
    body = form
  }

  await csrf()
  const { data } = await http.post<{ message: string }>('/api/register/student', body)
  return data.message
}

/** Multipart: documents go as documents[i][file] + documents[i][type]. */
export async function registerPartner(payload: PartnerRegistrationPayload): Promise<string> {
  const form = new FormData()
  const { documents, ...fields } = payload

  for (const [key, value] of Object.entries(fields)) {
    form.append(key, value)
  }
  documents.forEach((document, i) => {
    form.append(`documents[${i}][file]`, document.file)
    form.append(`documents[${i}][type]`, document.type)
  })

  await csrf()
  const { data } = await http.post<{ message: string }>('/api/register/partner', form)
  return data.message
}
