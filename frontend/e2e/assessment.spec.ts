import { expect, test } from './support/fixtures'

const STUDENT = 'Camille Bautista'
const PROMPT = 'Which word means the same as “happy”?'
const CORRECT = 'Joyful'
const OPTIONS = ['Angry', CORRECT, 'Tired', 'Hungry']

test('coordinator publishes a new test version and resets an attempt, the student retakes it', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('coordinator')
  const student = await signedInAs('assessmentStudent')
  /** The current version's badge (the same text is also an option of the version history). */
  const badge = (text: string) => coordinator.locator('span').getByText(text, { exact: true })

  // The seeded version 1 has attempts, so it is locked: the coordinator starts version 2.
  await coordinator.goto('/coordinator/assessments')
  await expect(badge('Version 1 · Published')).toBeVisible()
  await coordinator.getByRole('button', { name: 'Create new version' }).click()
  await expect(badge('Version 2 · Draft')).toBeVisible()

  // Add a question, then move it up one place.
  await coordinator.getByRole('button', { name: '+ Add question' }).click()
  const editor = coordinator.getByRole('dialog', { name: 'Add a question' })
  await editor.getByLabel('Question').fill(PROMPT)
  await editor.getByLabel('Skill').selectOption({ label: 'English language & literature' })
  for (const [i, label] of OPTIONS.entries()) {
    await editor.getByLabel(`Option ${i + 1} text`).fill(label)
  }
  await editor.getByLabel('Option 2 is the correct answer').check()
  await editor.getByRole('button', { name: 'Save' }).click()
  await expect(editor).toBeHidden()

  const questions = coordinator.getByRole('region', { name: /^Questions/ }).getByRole('listitem')
  const count = await questions.count()
  await expect(questions.last()).toContainText(PROMPT)
  await coordinator.getByRole('button', { name: `Move question ${count} up` }).click()
  await expect(questions.nth(count - 2)).toContainText(PROMPT)
  await expect(questions.last()).not.toContainText(PROMPT)

  // Every publish check passes; publishing replaces version 1.
  await coordinator.getByRole('button', { name: 'Check & publish' }).click()
  const publish = coordinator.getByRole('dialog', { name: 'Check & publish' })
  await expect(publish.getByText('Not yet:')).toHaveCount(0)
  await publish.getByRole('button', { name: 'Publish and notify students' }).click()
  await expect(publish).toBeHidden()
  await expect(badge('Version 2 · Published')).toBeVisible()

  // The coordinator resets the student's version 1 attempt with a reason.
  const reason = 'The test was updated, so please take the new version.'
  await coordinator.getByRole('tab', { name: 'Results' }).click()
  await coordinator.getByRole('button', { name: `Reset ${STUDENT}’s attempt` }).click()
  const confirm = coordinator.getByRole('alertdialog', { name: `Reset ${STUDENT}’s attempt?` })
  await confirm.getByLabel('Reason (the student will see it)').fill(reason)
  await confirm.getByRole('button', { name: 'Reset attempt' }).click()
  await expect(confirm).toBeHidden()
  const row = coordinator
    .getByRole('row')
    .filter({ has: coordinator.getByRole('button', { name: `View ${STUDENT}’s attempt` }) })
  await expect(row).toContainText('Voided')

  // The student is notified with the reason; the notification opens the assessment.
  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await student
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', { name: /attempt was reset/ })
    .first()
    .click()
  await expect(student).toHaveURL(/\/student\/assessments$/)
  await expect(student.getByText('Status: Not started')).toBeVisible()

  // The student takes version 2: the new question is in it.
  await student.getByRole('button', { name: 'Start' }).click()
  await expect(student.getByText(`${count} multiple-choice questions.`)).toBeVisible()
  await student.getByRole('button', { name: 'Start' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/attempts\/\d+$/)
  // Once the attempt is loaded, focus moves to the question.
  await expect(student.locator('legend')).toBeFocused()

  let sawNewQuestion = false
  for (let n = 1; n <= count; n++) {
    await expect(student.getByText(`Question ${n} of ${count}`)).toBeVisible()
    const prompt = await student.locator('legend').innerText()
    const isNew = prompt === PROMPT
    sawNewQuestion ||= isNew
    // Scope the options to this question, so a radio of the previous one is never picked.
    const options = student.getByRole('group', { name: prompt, exact: true })
    await (
      isNew ? options.getByRole('radio', { name: CORRECT }) : options.getByRole('radio').first()
    ).check()
    // Move on only once the answer is saved.
    await expect(
      student.getByRole('button', { name: `Question ${n}, answered`, exact: true }),
    ).toBeVisible()
    if (n < count) await student.getByRole('button', { name: 'Next →' }).click()
  }
  expect(sawNewQuestion).toBe(true)
  await expect(student.getByText(`${count} of ${count} answered`)).toBeVisible()
  await expect(student.getByText('✓ Saved')).toBeVisible()

  await student.getByRole('button', { name: 'Submit' }).click()
  const submit = student.getByRole('alertdialog', { name: 'Submit your answers?' })
  await expect(submit).toContainText('You answered every question.')
  await submit.getByRole('button', { name: 'Submit' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/results$/)
  await expect(student.getByText('Overall score:')).toBeVisible()

  // The coordinator sees the version 2 result and the student's answer to the new question.
  await coordinator.reload()
  await coordinator.getByRole('tab', { name: 'Results' }).click()
  await expect(row).toContainText('version 2')
  await expect(row).toContainText('Submitted')
  await row.getByRole('button', { name: `View ${STUDENT}’s attempt` }).click()
  const review = coordinator.getByRole('region', {
    name: `${STUDENT} · Skills test, version 2`,
  })
  await expect(review.getByRole('listitem').filter({ hasText: PROMPT })).toContainText(
    `✓ Correct · Answer: ${CORRECT}`,
  )
})
