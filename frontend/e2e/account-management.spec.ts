import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

/** The demo BSIT coordinator (DemoSeeder). No other test signs in as them. */
const BSIT_COORDINATOR = {
  name: 'Joel Sumalinog',
  email: 'demo.coordinator.bsit@dnsc.edu.ph',
  password: 'password',
}
const BSIT = 'BSIT — Bachelor of Science in Information Technology'
/** A demo partner with placements (no other test uses it). */
const PARTNER_WITH_HISTORY = 'Davao Agri-Ventures Packing Plant'

/** Searches the current tab and returns the account's table row. */
async function findRow(admin: Page, search: string, text: string) {
  await admin.getByRole('searchbox').fill(search)
  const row = admin.getByRole('row').filter({ hasText: text })
  await expect(row).toHaveCount(1)
  return row
}

/** Notice banner shown after each action. */
const notice = (admin: Page, text: string) =>
  expect(admin.getByRole('status').filter({ hasText: text })).toBeVisible()

test('admin manages coordinator accounts: one active per program, deactivate, create, edit, delete', async ({
  signedInAs,
  page,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/accounts')
  await expect(admin.getByRole('tab', { name: /^OJT Coordinators/ })).toHaveAttribute(
    'aria-selected',
    'true',
  )

  // BSIT already has an active coordinator, so a second one is refused.
  const newName = 'Maricel Dumaguing'
  const newEmail = 'maricel.dumaguing@dnsc.edu.ph'
  await admin.getByRole('button', { name: 'Add coordinator' }).click()
  const form = admin.getByRole('dialog', { name: 'Add OJT Coordinator' })
  await form.getByLabel('Full name').fill(newName)
  await form.getByLabel('DNSC email').fill(newEmail)
  await form.getByLabel('Program').selectOption({ label: BSIT })
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(form).toContainText(
    'Bachelor of Science in Information Technology already has an active coordinator. Deactivate that account first.',
  )
  await form.getByRole('button', { name: 'Cancel' }).click()

  // Deactivating the current one leaves BSIT without a coordinator, and they can't sign in.
  const original = await findRow(admin, BSIT_COORDINATOR.email, BSIT_COORDINATOR.email)
  await original.getByRole('button', { name: `Deactivate ${BSIT_COORDINATOR.name}` }).click()
  await notice(admin, `Deactivated ${BSIT_COORDINATOR.name}. They have been signed out.`)
  await expect(original).toContainText('Inactive')
  await expect(admin.getByText('No active coordinator for BSIT.')).toBeVisible()

  await page.goto('/login')
  await page.getByLabel('Email').fill(BSIT_COORDINATOR.email)
  await page.getByLabel('Password', { exact: true }).fill(BSIT_COORDINATOR.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByText('Your account has been deactivated.')).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // Now the new coordinator can be created for BSIT.
  await admin.getByRole('button', { name: 'Add coordinator' }).click()
  await form.getByLabel('Full name').fill(newName)
  await form.getByLabel('DNSC email').fill(newEmail)
  await form.getByLabel('Program').selectOption({ label: BSIT })
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(form).toBeHidden()
  await notice(admin, `Created ${newName}. A set-password link was sent to ${newEmail}.`)
  await expect(admin.getByText('No active coordinator for BSIT.')).toBeHidden()

  // Edit the new account's name.
  const editedName = 'Maricel D. Dumaguing'
  const created = await findRow(admin, newEmail, newEmail)
  await expect(created).toContainText('Active')
  await created.getByRole('button', { name: `Edit ${newName}` }).click()
  const editForm = admin.getByRole('dialog', { name: 'Edit OJT Coordinator' })
  await expect(editForm.getByLabel('DNSC email')).toHaveValue(newEmail)
  await editForm.getByLabel('Full name').fill(editedName)
  await editForm.getByRole('button', { name: 'Save changes' }).click()
  await notice(admin, `Saved changes to ${editedName}.`)
  await expect(created).toContainText(editedName)

  // The original can't be reactivated while the new one is active.
  const originalAgain = await findRow(admin, BSIT_COORDINATOR.email, BSIT_COORDINATOR.email)
  await originalAgain.getByRole('button', { name: `Activate ${BSIT_COORDINATOR.name}` }).click()
  await expect(admin.getByRole('alert')).toContainText('already has an active coordinator')
  await expect(originalAgain).toContainText('Inactive')

  // Delete the new one, then reactivate the original.
  const toDelete = await findRow(admin, newEmail, newEmail)
  await toDelete.getByRole('button', { name: `Delete ${editedName}` }).click()
  const confirmDelete = admin.getByRole('alertdialog', { name: `Delete ${editedName}?` })
  await confirmDelete.getByRole('button', { name: 'Delete account' }).click()
  await expect(confirmDelete).toBeHidden()
  await notice(admin, `Deleted ${editedName}.`)
  await admin.getByRole('searchbox').fill(newEmail)
  await expect(admin.getByText('No accounts match your search or filter.')).toBeVisible()

  const restored = await findRow(admin, BSIT_COORDINATOR.email, BSIT_COORDINATOR.email)
  await restored.getByRole('button', { name: `Activate ${BSIT_COORDINATOR.name}` }).click()
  await notice(admin, `Activated ${BSIT_COORDINATOR.name}.`)
  await expect(restored).toContainText('Active')
  await expect(admin.getByText('No active coordinator for BSIT.')).toBeHidden()

  // The original coordinator can sign in again.
  await page.goto('/login')
  await page.getByLabel('Email').fill(BSIT_COORDINATOR.email)
  await page.getByLabel('Password', { exact: true }).fill(BSIT_COORDINATOR.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/coordinator$/)
})

test('admin manages industry partner accounts: create, edit, deactivate, delete', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/accounts')
  await admin.getByRole('tab', { name: /^Industry Partners/ }).click()

  // Create a partner; its address is located (geocoding is faked in e2e).
  const company = 'Panabo Seaport Logistics Co.'
  const email = 'hr@panaboseaport.test'
  await admin.getByRole('button', { name: 'Add industry partner' }).click()
  const form = admin.getByRole('dialog', { name: 'Add Industry Partner' })
  await form.getByLabel('Company name').fill(company)
  await form.getByLabel('Contact person').fill('Rhea Montecillo')
  await form.getByLabel('Contact number').fill('09171234567')
  await form.getByLabel('Email').fill(email)
  await form.getByLabel('Street / barangay').fill('Purok 3, Barangay San Francisco')
  await form.getByLabel('City or municipality').fill('Panabo City')
  await form.getByLabel('Province').selectOption('Davao del Norte')
  await form.getByLabel('Intern slots').fill('4')
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(form).toBeHidden()
  await notice(admin, `Created ${company}. A set-password link was sent to ${email}.`)

  const row = await findRow(admin, company, company)
  await expect(row).toContainText('Panabo City, Davao del Norte')
  await expect(row).toContainText('Located')
  await expect(row).toContainText('Active')

  // Edit the slots.
  await row.getByRole('button', { name: `Edit ${company}` }).click()
  const editForm = admin.getByRole('dialog', { name: 'Edit Industry Partner' })
  await expect(editForm.getByLabel('Company name')).toHaveValue(company)
  await editForm.getByLabel('Intern slots').fill('6')
  await editForm.getByRole('button', { name: 'Save changes' }).click()
  await notice(admin, `Saved changes to ${company}.`)
  await expect(row.getByRole('cell').nth(2)).toHaveText('6')

  // Deactivate and reactivate.
  await row.getByRole('button', { name: `Deactivate ${company}` }).click()
  await notice(admin, `Deactivated ${company}. They have been signed out.`)
  await expect(row).toContainText('Inactive')
  await row.getByRole('button', { name: `Activate ${company}` }).click()
  await notice(admin, `Activated ${company}.`)
  await expect(row).toContainText('Active')

  // A partner with placement history can't be deleted.
  const withHistory = await findRow(admin, PARTNER_WITH_HISTORY, PARTNER_WITH_HISTORY)
  await withHistory.getByRole('button', { name: `Delete ${PARTNER_WITH_HISTORY}` }).click()
  await admin
    .getByRole('alertdialog', { name: `Delete ${PARTNER_WITH_HISTORY}?` })
    .getByRole('button', { name: 'Delete account' })
    .click()
  await expect(admin.getByRole('alert')).toContainText(
    'This partner has deployment records, so it can’t be deleted. Deactivate it instead.',
  )
  await expect(withHistory).toBeVisible()

  // The new partner has no history, so it can be deleted.
  const created = await findRow(admin, company, company)
  await created.getByRole('button', { name: `Delete ${company}` }).click()
  const confirmDelete = admin.getByRole('alertdialog', { name: `Delete ${company}?` })
  await confirmDelete.getByRole('button', { name: 'Delete account' }).click()
  await expect(confirmDelete).toBeHidden()
  await notice(admin, `Deleted ${company}.`)
  await expect(admin.getByText('No accounts match your search or filter.')).toBeVisible()
})
