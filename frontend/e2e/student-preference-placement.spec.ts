import { expect, test } from './support/fixtures'

const STUDENT = 'Bryan Bautista'

test('coordinator switches BSDRM to student preference; the student chooses and is placed', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('preferenceCoordinator')
  const student = await signedInAs('preferenceStudent')

  await coordinator.goto('/coordinator/assessments')
  const card = coordinator.getByRole('region', { name: 'Placement method' })
  await card.getByRole('radio', { name: /^Student preference/ }).check()
  await card.getByRole('button', { name: 'Save placement method' }).click()
  await expect(card.getByText(/can now choose their partners/)).toBeVisible()

  // The student gets a "My partner choices" page and ranks two partners.
  await student.goto('/student')
  await student.getByRole('link', { name: 'My partner choices' }).first().click()
  await expect(student).toHaveURL(/\/student\/choices$/)
  const options = student.getByTestId('choice-options')
  const addable = options.getByRole('button', { name: /^Add .* to my choices$/, disabled: false })
  const first = (await addable.first().getAttribute('aria-label'))!
    .replace(/^Add /, '')
    .replace(/ to my choices$/, '')
  await addable.first().click()
  await expect(options.getByRole('button', { name: `${first}: chosen` })).toBeDisabled()
  await addable.first().click()
  const list = student.getByTestId('choice-list')
  await expect(list.getByRole('listitem')).toHaveCount(2)
  await expect(list.getByRole('listitem').first()).toContainText(first)
  await student.getByRole('button', { name: 'Save my choices' }).click()
  await expect(student.getByText(/Your choices are saved/)).toBeVisible()

  // No skills test for this program.
  await student.goto('/student/assessments')
  await expect(student.getByTestId('assessment-not-required')).toContainText(
    'places students by their own choices',
  )

  // The coordinator sees the choices and places by preference.
  await coordinator.goto('/coordinator/recommendations')
  const queueEntry = coordinator.getByRole('button', { name: new RegExp(`^${STUDENT} `) })
  await expect(queueEntry).toContainText(`chose ${first}`)
  await queueEntry.click()
  await expect(coordinator.getByText('BSDRM places by student preference')).toBeVisible()
  await expect(coordinator.getByText(`Choice 1 · ${first}`)).toBeVisible()

  await coordinator.getByRole('button', { name: 'Place by preference' }).click()
  const draft = coordinator.getByRole('dialog', { name: 'Draft placements' })
  await expect(draft).toContainText('Student preference.')
  for (const box of await draft.getByRole('checkbox').all()) await box.uncheck()
  await draft.getByRole('checkbox', { name: new RegExp(`^${STUDENT} `) }).check()
  await expect(draft.getByRole('row').filter({ hasText: STUDENT })).toContainText(first)
  await expect(draft.getByRole('row').filter({ hasText: STUDENT })).toContainText('1st')
  await draft.getByRole('button', { name: 'Place selected (1)' }).click()
  await expect(draft).toBeHidden()
  await expect(queueEntry).toContainText(`Placed: ${first}`)

  // Once placed, the student's choices are locked.
  await student.goto('/student/choices')
  await expect(student.getByTestId('choices-placed')).toContainText(`You’re placed at ${first}`)
})
