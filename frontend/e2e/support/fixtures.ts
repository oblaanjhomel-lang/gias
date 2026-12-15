import {
  expect,
  test as base,
  type BrowserContext,
  type BrowserContextOptions,
  type Page,
} from '@playwright/test'
import { storageStatePath, type Account } from './accounts'

/**
 * Tests never reach the internet: OpenStreetMap tiles, fonts or anything else outside
 * localhost gets an empty response.
 */
async function blockExternal(context: BrowserContext): Promise<void> {
  await context.route(
    (url) => !['localhost', '127.0.0.1'].includes(url.hostname),
    (route) => route.fulfill({ status: 204, body: '' }),
  )
}

export const test = base.extend<{
  /**
   * A page signed in as the account, in its own browser context (cookies apart). `options` adds
   * to the context (e.g. a phone's user agent, geolocation).
   */
  signedInAs: (account: Account, options?: BrowserContextOptions) => Promise<Page>
}>({
  context: async ({ context }, use) => {
    await blockExternal(context)
    await use(context)
  },

  signedInAs: async ({ browser, baseURL, timezoneId, locale }, use) => {
    const contexts: BrowserContext[] = []
    await use(async (account, options = {}) => {
      const context = await browser.newContext({
        storageState: storageStatePath(account),
        baseURL,
        timezoneId,
        locale,
        ...options,
      })
      await blockExternal(context)
      contexts.push(context)
      return context.newPage()
    })
    await Promise.all(contexts.map((c) => c.close()))
  },
})

export { expect }

/** Escapes text for use inside a RegExp. */
export const escapeRegExp = (text: string) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/** Today as the app's formatDate() writes it (e.g. "Dec 9, 2026"), in the browser's (Manila) time zone. */
export const todayLabel = (page: Page) =>
  page.evaluate(() =>
    new Intl.DateTimeFormat('en-PH', { day: 'numeric', month: 'short', year: 'numeric' }).format(
      new Date(),
    ),
  )

/**
 * On the student's DTR tab: logs a full day (08:00–12:00, 13:00–17:00) for the date labelled
 * `day` and waits until it is saved.
 */
export async function logFullDay(student: Page, day: string): Promise<void> {
  const times = { 'AM IN': '08:00', 'AM OUT': '12:00', 'PM IN': '13:00', 'PM OUT': '17:00' }
  for (const [field, time] of Object.entries(times)) {
    await student.getByLabel(`${field} on ${day}`, { exact: true }).fill(time)
  }
  await student.getByRole('button', { name: `Save ${day}`, exact: true }).click()
  await expect(student.getByRole('button', { name: `Clear ${day}`, exact: true })).toBeVisible()
}
