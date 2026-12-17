import { expect, test } from './support/fixtures'

// Read-only: starting a year would archive the shared e2e database's students and break the
// other tests, so this stops at the confirmation. The rollover itself is covered by
// backend/tests/Feature/SchoolYearTest.php.
test('admin sees the current school year and what starting the next one would do', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin')
  await admin
    .getByRole('navigation', { name: 'Main' })
    .getByRole('link', { name: 'School year' })
    .click()

  await expect(admin.getByTestId('current-school-year')).toHaveText('AY 2026–2027')
  await expect(admin.getByRole('table')).toContainText(/AY 2026–2027\s*Current/)
  await expect(admin.getByLabel('School year', { exact: true })).toHaveValue('2027')
  await expect(admin.getByTestId('rollover-preview')).toContainText(
    'from earlier years will be archived',
  )

  await admin.getByRole('button', { name: 'Start AY 2027–2028' }).click()
  const dialog = admin.getByRole('alertdialog', { name: 'Start AY 2027–2028?' })
  await expect(dialog).toContainText('This can’t be undone.')
  await dialog.getByRole('button', { name: 'Cancel' }).click()
  await expect(dialog).toBeHidden()
  await expect(admin.getByTestId('current-school-year')).toHaveText('AY 2026–2027')
})
