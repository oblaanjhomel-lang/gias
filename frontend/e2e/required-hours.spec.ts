import { expect, test } from './support/fixtures'

// BPED starts at 486 hours. No other test uses BPED.
const STUDENT = 'Daniel Dela Cruz'
// A former intern has the same name; the current deployment is at this partner.
const PARTNER = 'Davao Agri-Ventures Packing Plant'

test('the admin changes a program’s required hours; the coordinator and the student see the new target', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  const coordinator = await signedInAs('hoursCoordinator')
  const student = await signedInAs('hoursStudent')

  // Before: 486 hours everywhere.
  await student.goto('/student/deployment')
  const progress = student.getByRole('region', { name: 'Progress' })
  await expect(progress).toContainText(/of 486 hours/)

  await coordinator.goto('/coordinator/monitoring')
  await expect(
    coordinator.getByText(/Required hours: 486 \(set per program by Admin\)/),
  ).toBeVisible()
  const row = coordinator.getByRole('row').filter({ hasText: STUDENT }).filter({ hasText: PARTNER })
  await expect(row).toContainText(/\/ 486 h/)

  // The admin's table: Save is off until the value changes.
  await admin.goto('/admin/monitoring')
  const table = admin.getByRole('table', { name: 'Required OJT hours' })
  const hours = table.getByLabel('Required hours for BPED', { exact: true })
  const save = table.getByRole('button', {
    name: 'Save required hours for BPED',
    exact: true,
  })
  await expect(hours).toHaveValue('486')
  await expect(save).toBeDisabled()

  // Outside 100–2000 is refused.
  await hours.fill('50')
  await save.click()
  await expect(table.getByText(/must be between 100 and 2000/)).toBeVisible()
  await expect(hours).toHaveAttribute('aria-invalid', 'true')

  await hours.fill('600')
  await save.click()
  await expect(admin.getByText('BPED now requires 600 hours.')).toBeVisible()
  await expect(hours).not.toHaveAttribute('aria-invalid')
  await expect(save).toBeDisabled()

  // Saved: a reload shows it.
  await admin.reload()
  await expect(hours).toHaveValue('600')

  // The coordinator's monitoring and the student's progress use the new target right away.
  await coordinator.reload()
  await expect(
    coordinator.getByText(/Required hours: 600 \(set per program by Admin\)/),
  ).toBeVisible()
  await expect(row).toContainText(/\/ 600 h/)

  await student.reload()
  await expect(progress).toContainText(/of 600 hours/)
})
