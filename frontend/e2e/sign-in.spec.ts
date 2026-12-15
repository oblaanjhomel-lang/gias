import type { Page } from '@playwright/test'
import { ACCOUNTS } from './support/accounts'
import { expect, test } from './support/fixtures'
import { latestSetPasswordLink } from './support/mail'

async function signIn(page: Page, email: string, password: string): Promise<void> {
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password', { exact: true }).fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
}

test('sign-in: wrong password, return to the page asked for, role guard, sign out', async ({
  page,
}) => {
  // Each step signs in on this page, never with the saved sessions: signing out ends the session.
  const { email, password } = ACCOUNTS.coordinator

  // A wrong password is refused.
  await page.goto('/login')
  await signIn(page, email, 'not-the-password')
  await expect(page.getByText('These credentials do not match our records.')).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // A signed-out visit goes to sign-in, then back to the page that was asked for.
  await page.goto('/coordinator/evaluations')
  await expect(page).toHaveURL(/\/login\?redirect=\/coordinator\/evaluations$/)
  await signIn(page, email, password)
  await expect(page).toHaveURL(/\/coordinator\/evaluations$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Evaluations' })).toBeVisible()

  // Another role's page sends the coordinator to their own home.
  await page.goto('/admin/accounts')
  await expect(page).toHaveURL(/\/coordinator$/)

  // Signing out ends the session: coordinator pages need a sign-in again.
  await page.getByRole('button', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(/\/login/)
  await page.goto('/coordinator')
  await expect(page).toHaveURL(/\/login\?redirect=\/coordinator$/)
})

test('a new account sets its password from the emailed link, then signs in', async ({
  signedInAs,
  page,
}) => {
  // The admin creates a partner account, which emails a set-password link.
  const company = 'Carmen Rice Mill Cooperative'
  const email = 'office@carmenricemill.test'
  const admin = await signedInAs('admin')
  await admin.goto('/admin/accounts')
  await admin.getByRole('tab', { name: /^Industry Partners/ }).click()
  await admin.getByRole('button', { name: 'Add industry partner' }).click()
  const form = admin.getByRole('dialog', { name: 'Add Industry Partner' })
  await form.getByLabel('Company name').fill(company)
  await form.getByLabel('Contact person').fill('Noel Abellana')
  await form.getByLabel('Email').fill(email)
  await form.getByLabel('Street / barangay').fill('Purok 1, Barangay Tuganay')
  await form.getByLabel('City or municipality').fill('Carmen')
  await form.getByLabel('Province').selectOption('Davao del Norte')
  await form.getByLabel('Intern slots').fill('3')
  await form.getByRole('button', { name: 'Create account' }).click()
  await expect(admin.getByText(`A set-password link was sent to ${email}.`)).toBeVisible()

  // A link without its token is refused up front.
  await page.goto(`/reset-password?email=${encodeURIComponent(email)}`)
  await expect(page.getByRole('alert')).toContainText('This link is incomplete.')

  // Open the emailed link.
  await expect.poll(() => latestSetPasswordLink(email)).not.toBeNull()
  const link = latestSetPasswordLink(email)!
  await page.goto(link)
  await expect(page.getByRole('heading', { name: 'Set your password' })).toBeVisible()
  await expect(page.getByText(`For ${email}`)).toBeVisible()

  // The password rules and the confirmation are checked.
  await page.getByLabel('Password', { exact: true }).fill('onlyletters')
  await page.getByLabel('Confirm password').fill('onlyletters')
  await page.getByRole('button', { name: 'Set password' }).click()
  await expect(page.getByText('The password field must contain at least one number.')).toBeVisible()

  const newPassword = 'Carmen2026rice'
  await page.getByLabel('Password', { exact: true }).fill(newPassword)
  await page.getByLabel('Confirm password').fill('Carmen2026ricf')
  await page.getByRole('button', { name: 'Set password' }).click()
  await expect(page.getByText('The password field confirmation does not match.')).toBeVisible()

  // A valid password is saved; the sign-in page says so.
  await page.getByLabel('Confirm password').fill(newPassword)
  await page.getByRole('button', { name: 'Set password' }).click()
  await expect(page).toHaveURL(/\/login\?notice=password-set$/)
  await expect(page.getByText('Password set. You can sign in now.')).toBeVisible()

  // The new partner signs in with it.
  await signIn(page, email, newPassword)
  await expect(page).toHaveURL(/\/partner$/)

  // The link works once only.
  await page.getByRole('button', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(/\/login/)
  await page.goto(link)
  await page.getByLabel('Password', { exact: true }).fill('Another2026pass')
  await page.getByLabel('Confirm password').fill('Another2026pass')
  await page.getByRole('button', { name: 'Set password' }).click()
  await expect(page.getByRole('alert')).toContainText('This password reset token is invalid.')
})
