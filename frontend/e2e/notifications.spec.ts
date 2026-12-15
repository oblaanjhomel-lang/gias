import type { Page } from '@playwright/test'
import { ACCOUNTS } from './support/accounts'
import { expect, test } from './support/fixtures'
import { emailCount } from './support/mail'
import { fillStudentRegistration } from './support/registration'

// Two students register for BSMB, so its coordinator gets two notifications. No other test uses
// BSMB, so these are the only ones she has.
const COORDINATOR = ACCOUNTS.notificationsCoordinator.email
const SUBJECT = 'GIAS: new registration to review'
const PROGRAM = 'BSMB — Bachelor of Science in Marine Biology'
const FIRST = 'Nathaniel Ybañez'
const SECOND = 'Kristine Joy Alcantara'

async function register(page: Page, name: string, studentNumber: string): Promise<void> {
  await fillStudentRegistration(page, {
    name,
    email: `${studentNumber.toLowerCase()}@student.test`,
    password: 'Register2026',
    studentNumber,
    program: PROGRAM,
  })
  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByRole('heading', { name: 'Registration received.' })).toBeVisible()
}

const message = (name: string) =>
  `${name} (BSMB) registered as a student and is waiting for approval.`

test('email preference, opening a notification, and marking all as read', async ({
  page,
  signedInAs,
}) => {
  const coordinator = await signedInAs('notificationsCoordinator')
  const bell = (unread: number) =>
    coordinator.getByRole('button', { name: `Notifications, ${unread} unread` })
  const panel = coordinator.getByRole('dialog', { name: 'Notifications' })
  const emailToggle = panel.getByRole('checkbox', { name: `Also email these to ${COORDINATOR}` })

  // With email on (the default), a notification is also emailed.
  const emailsBefore = emailCount(COORDINATOR, SUBJECT)
  await register(page, FIRST, 'E2E-2026-0201')
  await expect.poll(() => emailCount(COORDINATOR, SUBJECT)).toBe(emailsBefore + 1)

  await coordinator.goto('/coordinator')
  await bell(1).click()
  await expect(panel.getByRole('button', { name: new RegExp(FIRST) })).toBeVisible()
  await expect(emailToggle).toBeChecked()

  // She turns email off; the choice is saved.
  await emailToggle.uncheck()
  await expect(coordinator.getByText('Email notifications turned off.')).toBeVisible()
  await coordinator.reload()
  await bell(1).click()
  await expect(emailToggle).not.toBeChecked()
  await coordinator.keyboard.press('Escape')
  await expect(panel).toBeHidden()

  // The next notification arrives in the app but is not emailed.
  await register(page, SECOND, 'E2E-2026-0202')
  await coordinator.reload()
  await expect(bell(2)).toBeVisible()
  expect(emailCount(COORDINATOR, SUBJECT)).toBe(emailsBefore + 1)

  // The notifications page: both are unread, newest first.
  await coordinator.goto('/notifications')
  const filters = coordinator.getByRole('group', { name: 'Show' })
  await filters.getByRole('button', { name: 'Unread (2)' }).click()
  const items = coordinator.getByRole('main').getByRole('listitem')
  await expect(items).toHaveCount(2)
  await expect(items.nth(0)).toContainText(message(SECOND))
  await expect(items.nth(1)).toContainText(message(FIRST))

  // Opening one marks it read and goes to the approvals page.
  await items.nth(0).getByRole('button').click()
  await expect(coordinator).toHaveURL(/\/coordinator\/approvals$/)
  await expect(coordinator.getByRole('article', { name: SECOND })).toBeVisible()
  await expect(bell(1)).toBeVisible()

  await coordinator.goto('/notifications')
  await expect(filters.getByRole('button', { name: 'Unread (1)' })).toBeVisible()
  const all = coordinator.getByRole('main').getByRole('listitem')
  await expect(all.filter({ hasText: message(SECOND) })).not.toContainText('Unread.')
  await expect(all.filter({ hasText: message(FIRST) })).toContainText('Unread.')

  // Mark all as read clears the rest.
  await coordinator.getByRole('button', { name: 'Mark all as read' }).click()
  await expect(filters.getByRole('button', { name: 'Unread (0)' })).toBeVisible()
  await expect(coordinator.getByRole('button', { name: 'Mark all as read' })).toBeDisabled()
  await expect(bell(0)).toBeVisible()
  await filters.getByRole('button', { name: 'Unread (0)' }).click()
  await expect(coordinator.getByText("You're all caught up.")).toBeVisible()

  // Both are still listed under All, now read.
  await filters.getByRole('button', { name: 'All' }).click()
  await expect(all).toHaveCount(2)
  await expect(all.filter({ hasText: 'Unread.' })).toHaveCount(0)
})
