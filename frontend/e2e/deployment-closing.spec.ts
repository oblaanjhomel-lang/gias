import type { Page } from '@playwright/test'
import { escapeRegExp, expect, test } from './support/fixtures'

const INTERN = 'Lorenzo Dela Cruz'
const STUDENT_NUMBER = 'DEMO-2026-0012'
const PARTNER = 'Tagum City IT Solutions Hub'

/** Opens the intern's deployment from Intern monitoring (searching by student number). */
async function openDeployment(coordinator: Page): Promise<void> {
  await coordinator.goto('/coordinator/monitoring')
  await coordinator.getByLabel('Search interns').fill(STUDENT_NUMBER)
  await expect(coordinator.getByText(/Showing 1 of \d+ in your scope/)).toBeVisible()
  await coordinator.getByRole('button', { name: `Open ${INTERN}’s deployment` }).click()
  await expect(
    coordinator.getByRole('dialog').getByRole('heading', { level: 2, name: INTERN }),
  ).toBeVisible()
}

/**
 * Rows for this name and program on the partner's Interns table. A former intern with the same
 * name and program is also listed (completed earlier), so tests compare the count: this
 * deployment's row is gone while it is closed.
 */
const partnerRows = (partner: Page) =>
  partner
    .getByRole('region', { name: 'Interns' })
    .getByRole('row')
    .filter({ hasText: INTERN })
    .filter({ hasText: 'BSENTREPSPA' })

test('completing a deployment closes it; the coordinator reopens it, then closes it again', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('closingCoordinator')
  const partner = await signedInAs('partner')
  const student = await signedInAs('closingStudent')

  // The partner still sees the intern (an active row).
  await partner.goto('/partner/interns')
  await expect(partnerRows(partner).filter({ hasText: 'Active' })).toHaveCount(1)
  const rowsWhileOpen = await partnerRows(partner).count()

  // The coordinator reviews the submitted final evaluation (the deployment is still active,
  // so this doesn't close it).
  await coordinator.goto('/coordinator/evaluations')
  await coordinator
    .getByRole('navigation', { name: 'Interns' })
    .getByRole('button', { name: new RegExp(`^${INTERN} `) })
    .filter({ hasText: PARTNER })
    .filter({ hasText: 'To review' }) // a former intern with the same name is already reviewed
    .click()
  await coordinator
    .getByRole('radio', {
      name: 'OJT requirements, weekly reports and documentation: 4 — Very satisfactory',
    })
    .check()
  await coordinator.getByRole('button', { name: 'Mark as reviewed', exact: true }).click()
  await expect(coordinator.getByText('✓ Reviewed')).toBeVisible()

  // Every hour is signed, so "Mark completed" is allowed, and it closes the deployment at once.
  await openDeployment(coordinator)
  const panel = coordinator.getByRole('dialog')
  /** The status label under the intern's name (History also says Closed / Reopened). */
  const statusPill = (text: string) => panel.locator('header').getByText(text, { exact: true })
  await panel.getByRole('button', { name: 'Mark completed' }).click()
  const confirm = panel.getByRole('alertdialog')
  await expect(confirm).toContainText(`Mark ${INTERN}’s OJT as completed?`)
  await expect(confirm).toContainText('Marking this completed closes the deployment.')
  await confirm.getByRole('button', { name: 'Mark completed and close' }).click()
  await expect(statusPill('Closed')).toBeVisible()
  await expect(panel.getByRole('button', { name: 'Reopen' })).toBeVisible()

  // The partner loses access; the student is told and sees the closed record.
  await partner.reload()
  await expect(
    partner.getByRole('heading', { level: 2, name: 'Interns', exact: true }),
  ).toBeVisible()
  await expect(partnerRows(partner)).toHaveCount(rowsWhileOpen - 1)

  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await student
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', {
      name: new RegExp(`OJT at ${escapeRegExp(PARTNER)} is complete and closed`),
    })
    .first()
    .click()
  await expect(student).toHaveURL(/\/student\/deployment/)
  await expect(student.getByRole('heading', { name: 'Completed and closed' })).toBeVisible()

  // The coordinator reopens it with a reason.
  const reason = 'Week 3 hours need a correction from the supervisor.'
  await panel.getByRole('button', { name: 'Reopen' }).click()
  await confirm.getByLabel('Reason').fill(reason)
  await confirm.getByRole('button', { name: 'Reopen deployment' }).click()
  await expect(
    coordinator.getByText(`Reopened ${INTERN}’s deployment for corrections.`, { exact: false }),
  ).toBeVisible()
  await expect(statusPill('Reopened')).toBeVisible()
  await expect(panel.getByText(`for corrections: ${reason}`)).toBeVisible()

  // The partner sees the intern again, with the reason; the student sees the reason too.
  await partner.reload()
  await expect(partnerRows(partner)).toHaveCount(rowsWhileOpen)
  await expect(partner.getByRole('list', { name: 'Reopened for corrections' })).toContainText(
    `${INTERN}:`,
  )
  await expect(partner.getByRole('list', { name: 'Reopened for corrections' })).toContainText(
    reason,
  )

  await student.reload()
  await expect(student.getByText(`Reopened for corrections: ${reason}`)).toBeVisible()
  await expect(student.getByRole('heading', { name: 'Completed and closed' })).toBeHidden()

  // Every condition still holds, so the coordinator can close it again by hand.
  await expect(panel.getByText('Every closing condition holds.')).toBeVisible()
  await panel.getByRole('button', { name: 'Close now' }).click()
  await expect(confirm).toContainText(`Close ${INTERN}’s deployment now?`)
  await confirm.getByRole('button', { name: 'Close now' }).click()
  await expect(coordinator.getByText(`Closed ${INTERN}’s deployment.`)).toBeVisible()
  await expect(statusPill('Closed')).toBeVisible()

  // The history records the close, the reopen and the second close.
  const history = panel
    .locator('section')
    .filter({ has: coordinator.getByRole('heading', { name: 'History' }) })
    .getByRole('listitem')
  await expect(history).toHaveCount(3)

  await partner.reload()
  await expect(
    partner.getByRole('heading', { level: 2, name: 'Interns', exact: true }),
  ).toBeVisible()
  await expect(partnerRows(partner)).toHaveCount(rowsWhileOpen - 1)
  await student.reload()
  await expect(student.getByRole('heading', { name: 'Completed and closed' })).toBeVisible()
})
