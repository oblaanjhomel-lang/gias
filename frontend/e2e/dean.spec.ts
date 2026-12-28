import { expect, test } from './support/fixtures'

/** The demo IAAS dean (DemoDeanSeeder). No other test signs in as them. */
const IAAS_DEAN = { name: 'Rosalinda Magbanua', email: 'demo.dean.iaas@dnsc.edu.ph' }
const IAAS = 'IAAS — Institute of Applied and Aquatic Sciences'

test('admin manages dean accounts: one active per institute, deactivate, create, delete', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/accounts')
  await admin.getByRole('tab', { name: /^Deans/ }).click()

  const original = admin.getByRole('row').filter({ hasText: IAAS_DEAN.email })
  await expect(original).toContainText('BSAF, BSFAS, BSFT, BSMB')

  // IAAS already has an active dean, so a second one is refused.
  const newName = 'Celestina Arnado'
  const newEmail = 'celestina.arnado@dnsc.edu.ph'
  await admin.getByRole('button', { name: 'Add dean' }).click()
  const form = admin.getByRole('dialog', { name: 'Add Dean' })
  await form.getByLabel('Full name').fill(newName)
  await form.getByLabel('DNSC email').fill(newEmail)
  await form.getByLabel('Institute').selectOption({ label: IAAS })
  await expect(form).toContainText('Programs: BSAF, BSFAS, BSFT, BSMB')
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(form).toContainText('already has an active dean. Deactivate that account first.')
  await form.getByRole('button', { name: 'Cancel' }).click()

  await original.getByRole('button', { name: `Deactivate ${IAAS_DEAN.name}` }).click()
  await expect(original).toContainText('Inactive')
  await expect(admin.getByText('No active dean for IAAS.')).toBeVisible()

  // Now a new dean can be created.
  await admin.getByRole('button', { name: 'Add dean' }).click()
  await form.getByLabel('Full name').fill(newName)
  await form.getByLabel('DNSC email').fill(newEmail)
  await form.getByLabel('Institute').selectOption({ label: IAAS })
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(form).toBeHidden()
  await expect(admin.getByText('No active dean for IAAS.')).toBeHidden()
  const created = admin.getByRole('row').filter({ hasText: newEmail })
  await expect(created).toContainText('Active')

  // Put things back: delete the new dean and reactivate the original.
  await created.getByRole('button', { name: `Delete ${newName}` }).click()
  await admin
    .getByRole('alertdialog', { name: `Delete ${newName}?` })
    .getByRole('button', { name: 'Delete account' })
    .click()
  await expect(created).toHaveCount(0)
  await original.getByRole('button', { name: `Activate ${IAAS_DEAN.name}` }).click()
  await expect(original).toContainText(/Active/)
  await expect(admin.getByText('No active dean for IAAS.')).toBeHidden()
})

test('a dean works only within their institute, and only views the school-wide settings', async ({
  signedInAs,
}) => {
  const dean = await signedInAs('dean')

  // Accounts: their institute's coordinators, every partner, no deans.
  await dean.goto('/dean/accounts')
  await expect(dean.getByRole('banner')).toContainText('Dean · IC')
  await expect(dean.getByRole('tab', { name: 'OJT Coordinators (2)' })).toBeVisible()
  await expect(dean.getByRole('tab', { name: /^Deans/ })).toHaveCount(0)
  await expect(dean.getByRole('row')).toHaveCount(3) // header, BSIS, BSIT
  await dean.getByRole('button', { name: 'Add coordinator' }).click()
  await expect(
    dean
      .getByRole('dialog', { name: 'Add OJT Coordinator' })
      .getByLabel('Program')
      .locator('option'),
  ).toHaveText([/Select/, /^BSIS/, /^BSIT/])
  await dean.getByRole('button', { name: 'Cancel' }).click()

  // Deployments: only IC programs.
  await dean.goto('/dean/monitoring')
  await expect(dean.getByRole('option', { name: 'All IC programs' })).toBeAttached()
  await expect(dean.getByRole('option', { name: /BSCRIM/ })).toHaveCount(0)

  // School-wide settings are view only.
  await dean.goto('/dean/skills')
  await expect(dean.getByRole('slider', { name: 'Skill coverage' })).toBeDisabled()
  await expect(dean.getByRole('button', { name: 'Save' })).toHaveCount(0)
  await dean.goto('/dean/school-year')
  await expect(dean.getByTestId('current-school-year')).toBeVisible()
  await expect(dean.getByRole('heading', { name: 'Start a new school year' })).toHaveCount(0)

  // The Admin's pages send a dean back to their own dashboard.
  await dean.goto('/admin/accounts')
  await expect(dean).toHaveURL(/\/dean$/)
})
