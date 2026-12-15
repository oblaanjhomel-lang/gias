import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

/**
 * A student's first attempt at their program's skills test: the rules screen, autosave and
 * resuming, the unanswered warning, and the results. Kristine Bautista's BSIT test is timed
 * (45 minutes) and has 24 questions on 12 skills.
 */

const TITLE = 'BSIT skills assessment'
const TOTAL = 24

/** Picks the first option of the question on screen and waits until the answer is saved. */
async function answerCurrent(page: Page, n: number): Promise<void> {
  await expect(page.getByText(`Question ${n} of ${TOTAL}`)).toBeVisible()
  const prompt = await page.locator('legend').innerText()
  // Scope the options to this question, so a radio of the previous one is never picked.
  await page.getByRole('group', { name: prompt, exact: true }).getByRole('radio').first().check()
  await expect(
    page.getByRole('button', { name: `Question ${n}, answered`, exact: true }),
  ).toBeVisible()
}

test('a student takes the skills test for the first time: resume, submit with blanks, results', async ({
  signedInAs,
}) => {
  const student = await signedInAs('firstAttemptStudent')
  const banner = student.getByText('Complete the skills assessment to be considered for placement.')
  const status = student.locator('p').filter({ hasText: /^Status:/ })
  const answered = (count: number) => student.getByText(`${count} of ${TOTAL} answered`)
  const navTo = (n: number, state: 'answered' | 'not answered') =>
    student.getByRole('button', { name: `Question ${n}, ${state}`, exact: true })

  // Not started: the rules come first, and Back returns to the card.
  await student.goto('/student/assessments')
  await expect(banner).toBeVisible()
  await expect(status).toHaveText('Status: Not started')
  await student.getByRole('button', { name: 'Start' }).click()
  const rules = student.getByRole('heading', { name: TITLE })
  await expect(rules).toBeFocused()
  await expect(student.getByText('One attempt only.')).toBeVisible()
  await expect(student.getByText(`${TOTAL} multiple-choice questions.`)).toBeVisible()
  await expect(student.getByText('Time limit: 45 minutes.')).toBeVisible()
  await student.getByRole('button', { name: 'Back' }).click()
  await expect(rules).toBeHidden()
  await expect(status).toHaveText('Status: Not started')

  await student.getByRole('button', { name: 'Start' }).click()
  await student.getByRole('button', { name: 'Start' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/attempts\/\d+$/)
  const attemptUrl = student.url()
  await expect(student.getByRole('heading', { level: 1, name: TITLE })).toBeVisible()
  await expect(student.locator('legend')).toBeFocused()
  await expect(answered(0)).toBeVisible()
  await expect(student.getByText(/^Time left: 4[45]:\d\d$/)).toBeVisible()
  await expect(student.getByRole('button', { name: '← Previous' })).toBeDisabled()

  // Answer 1 and 2, then jump to 5 with the navigator.
  await answerCurrent(student, 1)
  const firstPrompt = await student.locator('legend').innerText()
  await student.getByRole('button', { name: 'Next →' }).click()
  await answerCurrent(student, 2)
  await navTo(5, 'not answered').click()
  await expect(navTo(5, 'not answered')).toHaveAttribute('aria-current', 'step')
  await answerCurrent(student, 5)
  await expect(answered(3)).toBeVisible()
  await expect(student.getByText('✓ Saved')).toBeVisible()

  // A reload resumes at the first unanswered question with every answer kept.
  await student.reload()
  await expect(student.getByText(`Question 3 of ${TOTAL}`)).toBeVisible()
  await expect(answered(3)).toBeVisible()
  for (const n of [1, 2, 5]) await expect(navTo(n, 'answered')).toBeVisible()
  await navTo(1, 'answered').click()
  await expect(
    student.getByRole('group', { name: firstPrompt, exact: true }).getByRole('radio').first(),
  ).toBeChecked()

  // The card shows the attempt in progress; Resume goes back to it.
  await student.goto('/student/assessments')
  await expect(status).toHaveText('Status: In progress')
  await expect(answered(3)).toBeVisible()
  await expect(banner).toBeVisible()
  await student.getByRole('button', { name: 'Resume' }).click()
  await expect(student).toHaveURL(attemptUrl)
  await expect(student.getByText(`Question 3 of ${TOTAL}`)).toBeVisible()

  // Answer everything except the last two.
  for (let n = 3; n <= TOTAL - 2; n++) {
    if (n !== 5) await answerCurrent(student, n)
    await student.getByRole('button', { name: 'Next →' }).click()
  }
  await expect(student.getByText(`Question ${TOTAL - 1} of ${TOTAL}`)).toBeVisible()
  await expect(answered(TOTAL - 2)).toBeVisible()

  // Submitting warns about the blanks; Cancel keeps the test open.
  await student.getByRole('button', { name: 'Submit' }).click()
  const submit = student.getByRole('alertdialog', { name: 'Submit your answers?' })
  await expect(submit).toContainText('You have 2 unanswered questions, which count as wrong.')
  await submit.getByRole('button', { name: 'Cancel' }).click()
  await expect(submit).toBeHidden()
  await expect(student).toHaveURL(attemptUrl)

  await student.getByRole('button', { name: 'Submit' }).click()
  await submit.getByRole('button', { name: 'Submit' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/results$/)

  // A level for each of the 12 skills; not submitted automatically.
  const results = student.getByRole('region', { name: 'Skills assessment' })
  await expect(results.locator('p').filter({ hasText: 'Overall score:' })).toHaveText(
    /Overall score:\s*\d{1,3}%/,
  )
  const skills = results.getByRole('listitem')
  await expect(skills).toHaveCount(12)
  for (const text of await skills.allInnerTexts()) {
    expect(text).toMatch(/\s(None|Beginner|Intermediate|Advanced)$/)
  }
  await expect(results).not.toContainText('automatically')

  // The card now shows it submitted, the banner is gone, and the test can't be reopened.
  await student.getByRole('link', { name: 'Back to assessments' }).click()
  await expect(status).toHaveText(/^Status:\s+Submitted on \w{3} \d{1,2}, \d{4}$/)
  await expect(banner).toBeHidden()
  await expect(student.getByRole('button', { name: 'View results' })).toBeVisible()
  await student.goto(attemptUrl)
  await expect(student).toHaveURL(/\/student\/assessments\/results$/)
})
