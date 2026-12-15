import { expect, test as setup } from './support/fixtures'
import { ACCOUNT_NAMES, ACCOUNTS, storageStatePath } from './support/accounts'

/** Signs in once per account through the real login form and saves the session for the tests. */
for (const account of ACCOUNT_NAMES) {
  setup(`sign in as ${account}`, async ({ page }) => {
    const { email, password, home } = ACCOUNTS[account]

    await page.goto('/login')
    await page.getByLabel('Email').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(password)
    await page.getByRole('button', { name: 'Sign in' }).click()

    await expect(page).toHaveURL(new RegExp(`${home}$`))
    await page.context().storageState({ path: storageStatePath(account) })
  })
}
