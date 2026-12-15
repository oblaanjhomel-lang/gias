import { escapeRegExp, expect, test } from './support/fixtures'

const STUDENT = 'Andrea Bautista'

test('coordinator rates the recommendations, places the student at the top pick, then withdraws', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('placementCoordinator')
  const student = await signedInAs('placementStudent')

  // The student is assessed and waiting for a placement.
  await coordinator.goto('/coordinator/recommendations')
  const queueEntry = coordinator.getByRole('button', { name: new RegExp(`^${STUDENT} `) })
  await expect(queueEntry).toContainText('Assessed')
  await expect(queueEntry).toContainText('Not yet placed')
  await queueEntry.click()
  await expect(coordinator.getByRole('heading', { level: 2, name: STUDENT })).toBeVisible()

  // Compare all three algorithms and rate each one.
  await coordinator.getByRole('button', { name: 'Compare all three' }).click()
  const rate = coordinator.getByRole('region', { name: 'Rate these recommendations' })
  for (const [algorithm, rating] of [
    ['Cosine similarity', 3],
    ['Weighted sum (WSM)', 4],
    ['Fuzzy logic', 5],
  ] as const) {
    const fieldset = rate.getByRole('group', { name: algorithm, exact: true })
    await fieldset.getByRole('button', { name: `${rating} out of 5` }).click()
    await expect(fieldset.getByRole('button', { name: `${rating} out of 5` })).toHaveAttribute(
      'aria-pressed',
      'true',
    )
    await fieldset.getByRole('button', { name: 'Save rating' }).click()
    await expect(fieldset.getByText('Saved')).toBeVisible()
  }

  // Under WSM, open the explanation for the top-ranked partner.
  await coordinator.getByRole('button', { name: 'Weighted sum (WSM)' }).click()
  const topPick = coordinator.getByRole('button', { name: /^Place here: / }).first()
  const company = ((await topPick.getAttribute('aria-label')) ?? '').replace('Place here: ', '')
  expect(company).not.toBe('')
  const whyButton = coordinator.getByRole('button', {
    name: new RegExp(`^Why ${escapeRegExp(company)} scored `),
  })
  await whyButton.click()
  await expect(
    coordinator.getByRole('heading', { name: `Why this score: ${company}` }),
  ).toBeVisible()

  // Place the student there.
  await topPick.click()
  const place = coordinator.getByRole('dialog', { name: `Place ${STUDENT} at ${company}?` })
  await expect(place.getByLabel('Start date')).not.toHaveValue('')
  await place.getByRole('button', { name: 'Confirm' }).click()
  await expect(place).toBeHidden()
  await expect(coordinator.getByText(`Placed ${STUDENT} at ${company}.`)).toBeVisible()
  await expect(queueEntry).toContainText(`Placed: ${company}`)
  await expect(coordinator.getByText(`Placed at ${company}`, { exact: true })).toBeVisible()
  const pickRow = coordinator.getByRole('row').filter({ has: whyButton })
  await expect(pickRow).toContainText('✓ Placed')

  // The student is notified; the notification opens their deployment.
  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await student
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', { name: new RegExp(`placed at ${escapeRegExp(company)}`) })
    .first()
    .click()
  await expect(student).toHaveURL(/\/student\/deployment$/)
  await expect(student.getByRole('heading', { level: 2, name: company })).toBeVisible()

  // The coordinator withdraws the placement; the student sees it marked withdrawn.
  await coordinator.getByRole('button', { name: `Withdraw placement at ${company}` }).click()
  await expect(coordinator.getByText(`Withdrew ${STUDENT} from ${company}.`)).toBeVisible()
  await expect(queueEntry).toContainText('Not yet placed')
  await expect(pickRow).not.toContainText('✓ Placed')
  await expect(coordinator.getByRole('button', { name: `Place here: ${company}` })).toBeEnabled()

  await student.reload()
  await expect(student.getByRole('region', { name: company })).toContainText('withdrawn')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await expect(
    student.getByRole('dialog', { name: 'Notifications' }).getByRole('button', {
      name: new RegExp(`placement at ${escapeRegExp(company)} was withdrawn`),
    }),
  ).toBeVisible()
})
