import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

// The weights are system-wide: the test puts the defaults back at the end, before the
// recommendations and placement test (which runs after this file) uses them.
const STUDENT = 'Andrea Bautista'

const weight = (admin: Page, label: string) => admin.getByRole('slider', { name: label })

/** The WSM lines of "Why this score" for the coordinator's top-ranked partner of Andrea. */
async function wsmWorking(coordinator: Page) {
  await coordinator.goto('/coordinator/recommendations')
  await coordinator.getByRole('button', { name: new RegExp(`^${STUDENT} `) }).click()
  await expect(coordinator.getByRole('heading', { level: 2, name: STUDENT })).toBeVisible()
  await coordinator.getByRole('button', { name: 'Weighted sum (WSM)' }).click()
  await coordinator
    .getByRole('button', { name: /^Why .+ scored / })
    .first()
    .click()
  const card = coordinator.getByRole('region', { name: /^Why this score: / })
  await expect(card).toBeVisible()
  return card
}

test('the admin changes the WSM weights and the coordinator’s scores use them', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  const coordinator = await signedInAs('placementCoordinator')

  // Before: the default weights (40 / 25 / 20 / 15).
  let card = await wsmWorking(coordinator)
  await expect(card).toContainText('Skill coverage — 40% ×')
  await expect(card).toContainText('Open slots — 15% ×')

  await admin.goto('/admin/skills')
  await expect(admin.getByRole('heading', { level: 1, name: 'Matching settings' })).toBeVisible()
  await expect(weight(admin, 'Skill coverage')).toHaveValue('40')

  // All weights at 0 is refused.
  for (const label of ['Skill coverage', 'Proficiency', 'Proximity', 'Open slots']) {
    await weight(admin, label).fill('0')
  }
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(admin.getByText('At least one weight must be above 0.')).toBeVisible()

  // So is a proximity zero-point outside 10–300.
  await weight(admin, 'Skill coverage').fill('50')
  await weight(admin, 'Proximity').fill('50')
  await admin.getByLabel('Proximity zero-point (km)').fill('5')
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(admin.getByText(/proximity zero km .*between 10 and 300/i)).toBeVisible()
  await expect(admin.getByLabel('Proximity zero-point (km)')).toHaveAttribute(
    'aria-invalid',
    'true',
  )

  // Coverage and proximity at 50 each: each is half the score. The live preview shows it.
  await admin.getByLabel('Proximity zero-point (km)').fill('100')
  await expect(admin.getByText('50 → 50%')).toHaveCount(2)
  await expect(admin.getByText('0 → 0%')).toHaveCount(2)
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(
    admin.getByText('Weights saved. New recommendations use them right away.'),
  ).toBeVisible()
  await expect(admin.getByText(/Last changed by \S.*\./)).toBeVisible()

  // Saved: a reload shows them.
  await admin.reload()
  await expect(weight(admin, 'Skill coverage')).toHaveValue('50')
  await expect(weight(admin, 'Proficiency')).toHaveValue('0')
  await expect(weight(admin, 'Proximity')).toHaveValue('50')
  await expect(weight(admin, 'Open slots')).toHaveValue('0')

  // The coordinator's WSM working now uses the new weights.
  card = await wsmWorking(coordinator)
  await expect(card).toContainText('Skill coverage — 50% ×')
  await expect(card).toContainText('Proficiency — 0% ×')
  await expect(card).toContainText('Proximity — 50% ×')
  await expect(card).toContainText('Open slots — 0% ×')

  // Reset to defaults fills in the defaults; saving puts them back.
  await admin.getByRole('button', { name: 'Reset to defaults' }).click()
  await expect(weight(admin, 'Skill coverage')).toHaveValue('40')
  await expect(weight(admin, 'Proficiency')).toHaveValue('25')
  await expect(weight(admin, 'Proximity')).toHaveValue('20')
  await expect(weight(admin, 'Open slots')).toHaveValue('15')
  await admin.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(
    admin.getByText('Weights saved. New recommendations use them right away.'),
  ).toBeVisible()

  card = await wsmWorking(coordinator)
  await expect(card).toContainText('Skill coverage — 40% ×')
})
