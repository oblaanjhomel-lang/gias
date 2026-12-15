import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

const INTERN = 'Camille Reyes'
const PARTNER = 'Northern Davao Water District'
const CRITERIA = [
  'Quality of work',
  'Technical competence',
  'Attendance & punctuality',
  'Initiative',
  'Communication',
  'Teamwork & conduct',
]
const SCALE = ['', 'Poor', 'Fair', 'Satisfactory', 'Very satisfactory', 'Outstanding']
const COORDINATOR_CRITERION = 'OJT requirements, weekly reports and documentation'

/** Picks rating n for a criterion in a RatingScale. */
async function rate(page: Page, criterion: string, n: number): Promise<void> {
  await page.getByRole('radio', { name: `${criterion}: ${n} — ${SCALE[n]}`, exact: true }).check()
}

/**
 * Opens the intern's final evaluation on the partner page. It deliberately doesn't wait for the
 * form to load: the ratings are locked until it has, so rating right away must still stick.
 */
async function openFinalEvaluation(partner: Page): Promise<void> {
  await partner
    .getByRole('navigation', { name: 'Interns' })
    .getByRole('button', { name: new RegExp(`^${INTERN} `) })
    .click()
  await expect(partner.getByRole('heading', { level: 2, name: INTERN })).toBeVisible()
  await partner.getByRole('tab', { name: 'Final' }).click()
  await expect(partner.getByRole('tab', { name: 'Final' })).toHaveAttribute('aria-selected', 'true')
}

test('partner submits the final evaluation, the coordinator returns it, then rates and reviews it', async ({
  signedInAs,
}) => {
  const partner = await signedInAs('evaluationPartner')
  const coordinator = await signedInAs('evaluationCoordinator')
  const student = await signedInAs('evaluationStudent')

  // Nothing is released to the student yet.
  await student.goto('/student/evaluation')
  await expect(student.getByRole('region', { name: 'Final evaluation' })).toContainText(
    'Not available yet.',
  )

  // The partner rates every criterion (attendance a 3) and submits the final evaluation.
  await partner.goto('/partner/evaluations')
  await openFinalEvaluation(partner)

  const submitButton = partner.getByRole('button', { name: 'Submit evaluation' })
  await expect(submitButton).toHaveAttribute('aria-disabled', 'true')
  for (const criterion of CRITERIA) {
    await rate(partner, criterion, criterion === 'Attendance & punctuality' ? 3 : 4)
  }
  await partner.getByLabel('Comments for the intern and coordinator').fill('Reliable and eager.')
  await expect(partner.getByText('3.83', { exact: true })).toBeVisible()
  await expect(submitButton).toHaveAttribute('aria-disabled', 'false')
  await submitButton.click()
  await partner
    .getByRole('alertdialog', { name: `Submit ${INTERN}’s final evaluation?` })
    .getByRole('button', { name: 'Submit evaluation' })
    .click()
  await expect(
    partner.getByText('Submitted. Waiting for the OJT Coordinator to review it.'),
  ).toBeVisible()
  await expect(partner.getByRole('radio', { name: /^Quality of work: 4 / })).toBeDisabled()

  // The coordinator returns it with a note.
  const note = 'Attendance looks low next to the DTR. Please check it again.'
  await coordinator.goto('/coordinator/evaluations')
  await expect(coordinator.getByLabel('Evaluation', { exact: true })).toHaveValue('final')
  // A former intern with the same name is also listed, so match the company too.
  const internButton = coordinator
    .getByRole('navigation', { name: 'Interns' })
    .getByRole('button', { name: new RegExp(`^${INTERN} `) })
    .filter({ hasText: PARTNER })
  await expect(internButton).toContainText('3.83')
  await internButton.click()
  await expect(coordinator.getByText('Reliable and eager.')).toBeVisible()
  await coordinator.getByRole('button', { name: 'Return to partner' }).click()
  const returnDialog = coordinator.getByRole('alertdialog', { name: 'Return to the partner?' })
  await returnDialog.getByLabel('What should the partner change?').fill(note)
  await returnDialog.getByRole('button', { name: 'Return evaluation' }).click()
  await expect(returnDialog).toBeHidden()
  await expect(coordinator.getByText(`Returned to the partner: ${note}`)).toBeVisible()

  // The partner is notified, sees the note, fixes attendance and resubmits.
  await partner.goto('/partner')
  await partner.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await partner
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', { name: new RegExp(`final evaluation for ${INTERN} was returned`) })
    .first()
    .click()
  await expect(partner).toHaveURL(/\/partner\/evaluations/)
  await openFinalEvaluation(partner)
  await expect(partner.getByText(`Returned by the OJT Coordinator: ${note}`)).toBeVisible()
  await rate(partner, 'Attendance & punctuality', 4)
  await expect(partner.getByText('4.00', { exact: true })).toBeVisible()
  await submitButton.click()
  await partner
    .getByRole('alertdialog', { name: `Submit ${INTERN}’s final evaluation?` })
    .getByRole('button', { name: 'Submit evaluation' })
    .click()
  await expect(
    partner.getByText('Submitted. Waiting for the OJT Coordinator to review it.'),
  ).toBeVisible()

  // The coordinator adds their rating (5) and marks it reviewed: 70% × 4.00 + 30% × 5 = 4.30.
  await coordinator.reload()
  await internButton.click()
  await expect(coordinator.getByText(`Returned to the partner:`)).toBeHidden()
  await rate(coordinator, COORDINATOR_CRITERION, 5)
  await expect(coordinator.getByText('4.30', { exact: true })).toBeVisible()
  await coordinator.getByRole('button', { name: 'Mark as reviewed' }).click()
  await expect(coordinator.getByText('✓ Reviewed')).toBeVisible()
  await expect(coordinator.getByRole('button', { name: 'Reopen' })).toBeVisible()

  // The student is notified of the final rating and sees the released evaluation.
  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await student
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', { name: /Your final OJT rating is 4\.30 \(Very satisfactory\)/ })
    .first()
    .click()
  await expect(student).toHaveURL(/\/student\/evaluation$/)
  const finalCard = student.getByRole('region', { name: 'Final evaluation' })
  await expect(finalCard).toContainText('4.00')
  await expect(finalCard).toContainText('Reliable and eager.')
  const rating = student.getByRole('region', { name: 'Final OJT rating' })
  await expect(rating).toContainText('5 / 5')
  await expect(rating).toContainText('4.30')
  await expect(rating).toContainText('Very satisfactory')
})
