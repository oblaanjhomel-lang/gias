import { setAttemptDeadline } from './support/artisan'
import { expect, test } from './support/fixtures'

/**
 * A timed skills test running out. The browser's clock is faked (page.clock), so the countdown
 * runs in an instant; the server's clock is real, so its deadline is moved with
 * setAttemptDeadline to match. Jerome Bautista's BSIS test is 45 minutes, 24 questions.
 */

const TOTAL = 24

test('a timed skills test warns at 5 and 1 minutes left, then submits the saved answers', async ({
  signedInAs,
}) => {
  const student = await signedInAs('timeUpStudent')
  await student.clock.install()

  await student.goto('/student/assessments')
  await student.getByRole('button', { name: 'Start' }).click()
  await expect(student.getByText('Time limit: 45 minutes.')).toBeVisible()
  await student.getByRole('button', { name: 'Start' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/attempts\/\d+$/)
  const attemptUrl = student.url()
  const attemptId = Number(attemptUrl.match(/(\d+)$/)![1])

  const clock = student.locator('p').filter({ hasText: 'Time left:' })
  await expect(clock).toHaveText(/^Time left: 4[45]:\d\d$/)

  // Two saved answers.
  for (const n of [1, 2]) {
    await expect(student.getByText(`Question ${n} of ${TOTAL}`)).toBeVisible()
    const prompt = await student.locator('legend').innerText()
    await student
      .getByRole('group', { name: prompt, exact: true })
      .getByRole('radio')
      .first()
      .check()
    await expect(
      student.getByRole('button', { name: `Question ${n}, answered`, exact: true }),
    ).toBeVisible()
    if (n === 1) await student.getByRole('button', { name: 'Next →' }).click()
  }
  await expect(student.getByText(`2 of ${TOTAL} answered`)).toBeVisible()

  // Skip ahead on the server: a little over 5 minutes left. The page takes its time from there.
  setAttemptDeadline(attemptId, 310)
  await student.reload()
  await expect(clock).toHaveText(/^Time left: 05:\d\d$/)
  const [, minutes, seconds] = (await clock.innerText()).match(/(\d\d):(\d\d)$/)!
  const left = Number(minutes) * 60 + Number(seconds)

  await student.clock.runFor((left - 300) * 1000)
  await expect(clock).toHaveText('Time left: 05:00')
  await expect(student.getByText('5 minutes left.')).toBeAttached()
  await expect(clock).not.toHaveClass(/bg-red-700/)

  await student.clock.runFor(240_000)
  await expect(clock).toHaveText('Time left: 01:00')
  await expect(student.getByText('1 minute left.')).toBeAttached()
  await expect(clock).toHaveClass(/bg-red-700/)

  // The deadline passes on the server too; the last minute runs out in the browser.
  setAttemptDeadline(attemptId, -1)
  await student.clock.runFor(60_000)
  const timeUp = student.getByRole('alert').filter({ hasText: 'Time is up' })
  await expect(timeUp).toContainText(
    'Your test was submitted automatically with the answers you saved.',
  )
  await expect(clock).toBeHidden()
  await expect(student.getByRole('radio')).toHaveCount(0)

  // The results say it was submitted automatically and give a level per skill.
  await timeUp.getByRole('button', { name: 'See my results' }).click()
  await expect(student).toHaveURL(/\/student\/assessments\/results$/)
  const results = student.getByRole('region', { name: 'Skills assessment' })
  await expect(results).toContainText('(automatically, when time ran out)')
  await expect(results.locator('p').filter({ hasText: 'Overall score:' })).toHaveText(
    /Overall score:\s*\d{1,3}%/,
  )
  const skills = results.getByRole('listitem')
  await expect(skills.first()).toBeVisible()
  for (const text of await skills.allInnerTexts()) {
    expect(text).toMatch(/\s(None|Beginner|Intermediate|Advanced)$/)
  }

  // It is closed: the card shows it submitted, and the attempt link goes to the results.
  await student.getByRole('link', { name: 'Back to assessments' }).click()
  await expect(student.locator('p').filter({ hasText: /^Status:/ })).toHaveText(
    /^Status:\s+Submitted on \w{3} \d{1,2}, \d{4}$/,
  )
  await expect(student.getByRole('button', { name: 'View results' })).toBeVisible()
  await student.goto(attemptUrl)
  await expect(student).toHaveURL(/\/student\/assessments\/results$/)
})
