import { escapeRegExp, expect, test } from './support/fixtures'

/**
 * The GIAS Assistant against a stub of the Claude API (support/anthropic-stub.ts). The backend,
 * the student's tools and the saved conversations are real; only the model's replies are
 * scripted. No other test uses the assistant, so the usage numbers start at zero.
 */
const UNAVAILABLE = 'The assistant is unavailable right now. Please try again later.'
const QUESTION = 'How many hours do I still need?'

test('a student asks the assistant, keeps chatting, recovers from an error and manages their chats', async ({
  signedInAs,
}) => {
  const student = await signedInAs('hoursStudent')
  const admin = await signedInAs('admin')

  // The hours the deployment page shows, for comparing with the answer.
  await student.goto('/student/deployment')
  const progress = student.getByRole('region', { name: 'Progress' })
  await expect(progress).toContainText(/[\d.]+ of \d+ hours/)
  const [, signed, required] = (await progress.innerText()).match(/([\d.]+) of (\d+) hours/)!

  // Open the panel on the dashboard: a greeting and the student's suggested questions.
  await student.goto('/student')
  const launcher = student.getByRole('button', { name: 'Open GIAS Assistant' })
  await launcher.click()
  const panel = student.getByRole('dialog', { name: 'GIAS Assistant' })
  const input = panel.getByLabel('Message GIAS Assistant')
  await expect(input).toBeFocused()
  await expect(
    panel.getByText('Hi Daniel! Ask about your GIAS pages or your records.'),
  ).toBeVisible()

  // A suggestion: the model calls get_my_deployment and answers from Daniel's real hours.
  await panel
    .getByRole('list', { name: 'Suggested questions' })
    .getByRole('button', { name: QUESTION })
    .click()
  const log = panel.getByRole('log')
  await expect(log).toContainText(`You:${QUESTION}`)
  await expect(log).toContainText(`You have signed ${signed} of ${required} hours`)
  await expect(log.locator('strong', { hasText: signed })).toBeVisible()

  // A follow-up in the same chat (Enter sends): the backend sent both questions.
  await input.fill('What else should I know?')
  await input.press('Enter')
  await expect(log).toContainText('Answer 2: you asked “What else should I know?”.')
  await expect(input).toHaveValue('')
  // Markdown: bold text and internal links; an outside link stays plain text.
  await expect(log.getByRole('listitem').locator('strong', { hasText: 'Bold point' })).toBeVisible()
  await expect(log.getByText('an outside site')).toBeVisible()
  await expect(log.getByRole('link', { name: 'an outside site' })).toHaveCount(0)
  await expect(log.getByRole('link', { name: 'your deployment' })).toHaveCount(2)

  // An internal link opens the page; the chat stays open.
  await log.getByRole('link', { name: 'your deployment' }).first().click()
  await expect(student).toHaveURL(/\/student\/deployment$/)
  await expect(log).toContainText('Answer 2:')

  // The API fails: a friendly message; the question stays, marked "Not answered" (the server
  // keeps it), and goes back into the input to try again.
  await input.fill('Please fail now')
  await panel.getByRole('button', { name: 'Send' }).click()
  await expect(panel.getByRole('alert')).toHaveText(UNAVAILABLE)
  await expect(input).toHaveValue('Please fail now')
  await expect(log).toContainText('Please fail nowNot answered')
  await expect(log.getByText('Not answered')).toHaveCount(1)

  // Too long: counted, marked invalid, and Send is disabled.
  await input.fill('x'.repeat(1001))
  await expect(panel.getByText('1001/1000 · too long')).toBeVisible()
  await expect(input).toHaveAttribute('aria-invalid', 'true')
  await expect(panel.getByRole('button', { name: 'Send' })).toBeDisabled()
  await input.fill('')

  // The admin sees counts only: 3 questions (the failed one too) and 3 successful API calls
  // of 120 tokens each (the hours question took two: the tool call and the answer).
  await admin.goto('/admin/analytics')
  const usage = admin.getByRole('table', { name: 'GIAS Assistant usage by role' })
  await expect(usage.getByRole('row', { name: /^Students/ }).getByRole('cell')).toHaveText([
    '3',
    '360',
    '0%',
    '0',
  ])

  // New chat, then reopen the saved one from History.
  await panel.getByRole('button', { name: 'New chat' }).click()
  await expect(log).not.toContainText('Answer 2:')
  await expect(panel.getByRole('list', { name: 'Suggested questions' })).toBeVisible()

  const history = panel.getByRole('button', { name: 'History' })
  await history.click()
  await expect(history).toHaveAttribute('aria-pressed', 'true')
  // Each entry shows the chat's title (its first question) and when it was last used.
  await panel.getByRole('button', { name: new RegExp(`^${escapeRegExp(QUESTION)} `) }).click()
  await expect(log).toContainText(`You have signed ${signed} of ${required} hours`)
  await expect(log).toContainText('Answer 2:')
  await expect(log).toContainText('Please fail nowNot answered') // reopened, it looks the same

  // Delete it.
  await history.click()
  await panel.getByRole('button', { name: `Delete chat: ${QUESTION}` }).click()
  await expect(panel.getByText('No conversations yet.')).toBeVisible()

  // A new chat whose first question fails: the retry continues that chat, not a second one.
  await panel.getByRole('button', { name: 'New chat' }).click()
  await input.fill('Please fail first')
  await input.press('Enter')
  await expect(panel.getByRole('alert')).toHaveText(UNAVAILABLE)
  await expect(log).toContainText('Please fail firstNot answered')
  await input.fill('Is it back?')
  await input.press('Enter')
  await expect(log).toContainText('Answer 1: you asked “Is it back?”.')
  await expect(panel.getByRole('alert')).toHaveText('')
  await expect(log.getByText('Not answered')).toHaveCount(1)

  await history.click()
  await expect(panel.getByRole('button', { name: /^Delete chat: / })).toHaveCount(1)
  await expect(panel.getByRole('button', { name: 'Delete chat: Please fail first' })).toBeVisible()

  // Escape closes the panel and returns focus to the launcher.
  await history.press('Escape')
  await expect(panel).toBeHidden()
  await expect(launcher).toBeFocused()
})
