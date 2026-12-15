import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'
import { fillStudentRegistration } from './support/registration'

/**
 * Photo check-in enrolment. A fake camera can't show a real face, so the page's face reader is
 * replaced by a stand-in (dev server only, src/lib/face.ts): a usable face unless a hint is set.
 */
async function fakeFace(page: Page, hint: string | null = null): Promise<void> {
  await page.addInitScript({ content: `window.__GIAS_FAKE_FACE__ = ${JSON.stringify({ hint })}` })
}

async function setFaceHint(page: Page, hint: string | null): Promise<void> {
  await page.evaluate(`window.__GIAS_FAKE_FACE__ = ${JSON.stringify({ hint })}`)
}

/** Consent → camera → "Take selfie" → the preview's main button. */
async function takeSelfie(page: Page, useLabel: string): Promise<void> {
  await page.getByRole('checkbox', { name: /I agree to GIAS collecting/ }).check()
  await page.getByRole('button', { name: 'Continue to camera' }).click()
  const take = page.getByRole('button', { name: 'Take selfie' })
  await expect(page.getByText('Looks good. Hold still and take your selfie.')).toBeVisible()
  await take.click()
  await expect(page.getByRole('img', { name: 'Your selfie' })).toBeVisible()
  await page.getByRole('button', { name: useLabel }).click()
}

/** The image has really loaded (a fetched object URL, not a broken image). */
async function expectLoaded(image: ReturnType<Page['getByRole']>): Promise<void> {
  await expect(image).toBeVisible()
  await expect
    .poll(() => image.evaluate((img: { naturalWidth: number }) => img.naturalWidth))
    .toBeGreaterThan(0)
}

test('a student sends a selfie with their registration and it is approved with it', async ({
  page,
  signedInAs,
}) => {
  const STUDENT = {
    name: 'Joanna Villarin',
    email: 'joanna.villarin@student.test',
    password: 'Register2026',
    studentNumber: 'E2E-2026-0301',
    program: 'BSEDENG — Bachelor of Secondary Education Major in English',
  }

  await fakeFace(page)
  await fillStudentRegistration(page, STUDENT)

  // Optional: open it, read the consent, back out, then set it up.
  await page.getByRole('button', { name: 'Set up photo check-in' }).click()
  await expect(page.getByText('Photo check-in is optional.')).toBeVisible()
  await page.getByRole('button', { name: 'Continue to camera' }).click()
  await expect(page.getByText('Tick the box to agree first.')).toBeVisible()
  await page.getByRole('button', { name: 'Not now' }).click()
  await page.getByRole('button', { name: 'Set up photo check-in' }).click()
  await takeSelfie(page, 'Use this selfie')
  await expect(page.getByText('Selfie ready.')).toBeVisible()

  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByRole('heading', { name: 'Registration received.' })).toBeVisible()

  // The coordinator sees the selfie on the registration and approves both.
  const coordinator = await signedInAs('coordinator')
  await coordinator.goto('/coordinator/approvals')
  const card = coordinator.getByRole('article', { name: STUDENT.name })
  await expect(card).toContainText('approving the registration approves this selfie')
  await expectLoaded(card.getByRole('img', { name: `Selfie of ${STUDENT.name}` }))
  await card.getByRole('button', { name: `Approve ${STUDENT.name}` }).click()
  await expect(card.getByText('✓ Approved')).toBeVisible()

  // The student is ready for photo check-in.
  await page.goto('/login')
  await page.getByLabel('Email').fill(STUDENT.email)
  await page.getByLabel('Password', { exact: true }).fill(STUDENT.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/student$/)
  await page.getByRole('link', { name: 'Photo check-in' }).click()
  const approved = page.getByTestId('approved-selfie')
  await expect(approved).toContainText('Ready for check-in')
  await expectLoaded(approved.getByRole('img', { name: 'Your approved selfie' }))
})

test('a student enrols later: returned, retaken, approved, then consent withdrawn', async ({
  signedInAs,
}) => {
  const NAME = 'Harold Dela Cruz'
  const REASON = 'Your face is too dark. Stand facing a window and try again.'
  const student = await signedInAs('student')
  const coordinator = await signedInAs('coordinator')
  await fakeFace(student, 'Move closer to the camera.')

  await student.goto('/student/photo-check-in')
  await expect(student.getByText('Not set up.')).toBeVisible()
  await student.getByRole('button', { name: 'Set up photo check-in' }).click()

  // The camera guides the student; "Take selfie" waits for a usable face.
  await student.getByRole('checkbox', { name: /I agree to GIAS collecting/ }).check()
  await student.getByRole('button', { name: 'Continue to camera' }).click()
  await expect(student.getByText('Move closer to the camera.')).toBeVisible()
  await expect(student.getByRole('button', { name: 'Take selfie' })).toBeDisabled()
  await setFaceHint(student, null)
  await student.getByRole('button', { name: 'Take selfie' }).click()
  await student.getByRole('button', { name: 'Send to my coordinator' }).click()
  await expect(student.getByText('Selfie sent. Your coordinator will review it.')).toBeVisible()
  await expect(student.getByTestId('pending-selfie')).toContainText('Waiting for your coordinator')

  // The coordinator returns it with a reason.
  await coordinator.goto('/coordinator/approvals')
  const queue = coordinator.getByRole('region', { name: /Photo check-in selfies/ })
  const item = queue.getByRole('listitem', { name: `Selfie of ${NAME}` })
  await expectLoaded(item.getByRole('img', { name: `Selfie of ${NAME}` }))
  await item.getByRole('button', { name: `Return selfie of ${NAME}` }).click()
  const dialog = coordinator.getByRole('alertdialog', { name: `Return ${NAME}’s selfie?` })
  await dialog.getByLabel('Reason').fill(REASON)
  await dialog.getByRole('button', { name: 'Return selfie' }).click()
  await expect(item.getByText('Returned', { exact: true })).toBeVisible()

  // The student sees why, and tries again.
  await student.reload()
  await expect(student.getByText(REASON)).toBeVisible()
  await setFaceHint(student, null) // the reload brought back the "Move closer" stand-in
  await student.getByRole('button', { name: 'Try again' }).click()
  await takeSelfie(student, 'Send to my coordinator')
  await expect(student.getByTestId('pending-selfie')).toBeVisible()
  await expect(student.getByText(REASON)).toBeHidden()

  // Approved this time.
  await coordinator.reload()
  await item.getByRole('button', { name: `Approve selfie of ${NAME}` }).click()
  await expect(item.getByText('✓ Approved')).toBeVisible()
  await student.reload()
  await expect(student.getByTestId('approved-selfie')).toContainText('Ready for check-in')

  // Withdrawing consent deletes everything; photo check-in is off again.
  await student.getByRole('button', { name: 'Withdraw consent and delete my face data' }).click()
  await student
    .getByRole('alertdialog', { name: 'Withdraw your consent?' })
    .getByRole('button', { name: 'Withdraw and delete' })
    .click()
  await expect(
    student.getByText('Your consent is withdrawn and your selfies and face template are deleted.'),
  ).toBeVisible()
  await expect(student.getByText('Not set up.')).toBeVisible()
  await expect(student.getByTestId('approved-selfie')).toHaveCount(0)
})
