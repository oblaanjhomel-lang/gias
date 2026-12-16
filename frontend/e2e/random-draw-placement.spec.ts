import { expect, test } from './support/fixtures'

const STUDENT = 'Jerome Santos'
const CURRENT_PARTNER = 'Kapalong Agri-Tech Cooperative'

test('coordinator switches BTLED to random draw once nothing is active, then places by the draw', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('drawCoordinator')
  const student = await signedInAs('drawStudent')

  // BTLED has one active placement, so the placement method is locked.
  await coordinator.goto('/coordinator/assessments')
  const card = coordinator.getByRole('region', { name: 'Placement method' })
  await expect(card.getByTestId('placement-method-locked')).toContainText(
    'BTLED has 1 active placement',
  )
  await expect(card.getByRole('radio', { name: /^Random draw/ })).toBeDisabled()

  // Withdraw it (the end of the term, in effect).
  await coordinator.goto('/coordinator/recommendations')
  const queueEntry = coordinator.getByRole('button', { name: new RegExp(`^${STUDENT} `) })
  await queueEntry.click()
  await coordinator
    .getByRole('button', { name: `Withdraw placement at ${CURRENT_PARTNER}` })
    .click()
  await expect(coordinator.getByText(`Withdrew ${STUDENT} from ${CURRENT_PARTNER}.`)).toBeVisible()

  // Now the coordinator can switch to random draw.
  await coordinator.goto('/coordinator/assessments')
  await expect(card.getByTestId('placement-method-locked')).toBeHidden()
  await card.getByRole('radio', { name: /^Random draw/ }).check()
  await card.getByRole('button', { name: 'Save placement method' }).click()
  await expect(
    card.getByText('Saved. Students in this program no longer need the skills test.'),
  ).toBeVisible()

  // The student is told there's no test to take.
  await student.goto('/student/assessments')
  await expect(student.getByTestId('assessment-not-required')).toContainText(
    'Your program places students by random draw',
  )

  // In the queue the student needs no test; partners are listed without skill scores.
  await coordinator.goto('/coordinator/recommendations')
  await expect(queueEntry).toContainText('No test needed')
  await queueEntry.click()
  await expect(coordinator.getByText('BTLED places by random draw')).toBeVisible()
  await expect(coordinator.getByRole('columnheader', { name: 'WSM score' })).toHaveCount(0)
  await expect(coordinator.getByRole('button', { name: 'Draft placements for all' })).toHaveCount(0)

  // Draw. Each proposal shows the distance instead of a score; place only this student.
  await coordinator.getByRole('button', { name: 'Random draw for all' }).click()
  const draft = coordinator.getByRole('dialog', { name: 'Draft placements' })
  await expect(draft).toContainText('Random draw.')
  await expect(draft.getByRole('columnheader', { name: 'Distance' })).toBeVisible()
  await draft.getByRole('button', { name: 'Draw again' }).click()
  await expect(draft.getByRole('button', { name: 'Draw again' })).toBeEnabled()

  const checkboxes = draft.getByRole('checkbox')
  for (const box of await checkboxes.all()) await box.uncheck()
  const mine = draft.getByRole('checkbox', { name: new RegExp(`^${STUDENT} `) })
  await mine.check()
  const label = await draft.locator(`label[for="${await mine.getAttribute('id')}"]`).innerText()
  const company = label.split('→')[1].split('·')[0].trim()
  expect(company).not.toBe('')
  await expect(draft.getByRole('row').filter({ hasText: STUDENT })).toContainText(/km|—/)

  await draft.getByRole('button', { name: 'Place selected (1)' }).click()
  await expect(draft).toBeHidden()
  await expect(coordinator.getByText('Placed 1 student.')).toBeVisible()
  await expect(queueEntry).toContainText(`Placed: ${company}`)
})
