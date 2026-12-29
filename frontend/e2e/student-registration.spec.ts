import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'
import { fillStudentRegistration } from './support/registration'

// The coordinator account reviews BSEDENG; the BSSW coordinator must not see the registration.
const STUDENT = {
  name: 'Rhea Mae Labrador',
  email: 'rhea.labrador@student.test',
  password: 'Register2026',
  studentNumber: 'E2E-2026-0101',
  program: 'BSEDENG — Bachelor of Secondary Education Major in English',
}
const REASON = 'Your student number does not match the registrar’s list'

async function signIn(page: Page): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('Email').fill(STUDENT.email)
  await page.getByLabel('Password', { exact: true }).fill(STUDENT.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
}

test('a student registers, the coordinator returns it and then approves it, and the student signs in', async ({
  page,
  signedInAs,
}) => {
  // The student fills in the form. A student number that is already registered is refused.
  await fillStudentRegistration(page, { ...STUDENT, studentNumber: 'DEMO-2026-0008' })
  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByText('This student number is already registered.')).toBeVisible()
  await expect(page.getByLabel('Student number')).toBeFocused()

  await page.getByLabel('Student number').fill(STUDENT.studentNumber)
  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByRole('heading', { name: 'Registration received.' })).toBeVisible()
  await expect(
    page.getByText(`We'll email ${STUDENT.email} once it has been reviewed.`),
  ).toBeVisible()

  // Until it is reviewed the student cannot sign in.
  await signIn(page)
  await expect(page.getByText('Your account is awaiting approval.')).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // Another program's coordinator doesn't see it.
  const otherCoordinator = await signedInAs('evaluationCoordinator')
  await otherCoordinator.goto('/coordinator/approvals')
  await expect(
    otherCoordinator.getByRole('heading', { level: 1, name: 'Student approvals' }),
  ).toBeVisible()
  await otherCoordinator.waitForLoadState('networkidle')
  await expect(otherCoordinator.getByRole('heading', { name: STUDENT.name })).toHaveCount(0)

  // The program's coordinator is notified; the notification opens the approvals page.
  const coordinator = await signedInAs('coordinator')
  await coordinator.goto('/coordinator')
  await coordinator.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await coordinator
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', {
      name: new RegExp(`${STUDENT.name} \\(BSEDENG\\) registered as a student`),
    })
    .click()
  await expect(coordinator).toHaveURL(/\/coordinator\/approvals/)

  const card = coordinator.getByRole('article', { name: STUDENT.name })
  await expect(card).toContainText(`BSEDENG · 4th year · ${STUDENT.studentNumber}`)
  await expect(card).toContainText('09171234567')
  await expect(card).toContainText('Purok 3, Barangay Apokon, Tagum City, Davao del Norte')

  // The coordinator returns it with a reason.
  await card.getByRole('button', { name: `Return ${STUDENT.name}` }).click()
  const dialog = coordinator.getByRole('alertdialog', {
    name: `Return ${STUDENT.name}’s registration?`,
  })
  await dialog.getByLabel('Reason (sent to the applicant)').fill(REASON)
  await dialog.getByRole('button', { name: 'Return registration' }).click()
  await expect(dialog).toBeHidden()
  await expect(
    coordinator.getByText(
      `Returned ${STUDENT.name}’s registration. They have been emailed your reason.`,
    ),
  ).toBeVisible()
  await expect(card.getByText('Returned', { exact: true })).toBeVisible()

  // The student is refused with the reason.
  await signIn(page)
  await expect(
    page.getByText(
      `Your registration was returned: ${REASON}. Contact your OJT Coordinator or the System Development Office.`,
    ),
  ).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // The coordinator finds it under Returned, with the reason, and approves it.
  await coordinator.reload()
  await coordinator
    .getByRole('group', { name: 'Show' })
    .getByRole('button', { name: 'Returned' })
    .click()
  await expect(card).toContainText(REASON)
  await expect(card.getByRole('button', { name: `Return ${STUDENT.name}` })).toHaveCount(0)
  await card.getByRole('button', { name: `Approve ${STUDENT.name}` }).click()
  await expect(
    coordinator.getByText(`Approved ${STUDENT.name}. They have been emailed a sign-in link.`),
  ).toBeVisible()
  await expect(card.getByText('✓ Approved')).toBeVisible()

  // Now the student signs in to their home.
  await signIn(page)
  await expect(page).toHaveURL(/\/student$/)
  await expect(page.getByRole('banner').getByText(STUDENT.name)).toBeVisible()
})
