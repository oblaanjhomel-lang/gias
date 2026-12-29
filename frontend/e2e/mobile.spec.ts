import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

const PHONE = { viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true }

/** The page can't be moved sideways: nothing sticks out past the header, which fills the screen. */
async function expectFitsScreen(page: Page): Promise<void> {
  await expect
    .poll(() =>
      page.evaluate<{ page: number; header: number }>(
        `({ page: document.documentElement.scrollWidth, header: document.querySelector('header').getBoundingClientRect().width })`,
      ),
    )
    .toEqual({ page: 360, header: 360 })
}

test('on a phone the menu opens over the page and closes again', async ({ signedInAs }) => {
  const page = await signedInAs('student', PHONE)
  await page.goto('/student')
  const menu = page.locator('#main-menu')
  const open = page.getByRole('button', { name: 'Open menu' })
  await expect(menu).toBeHidden()

  await open.click()
  await expect(menu.getByRole('button', { name: 'Close menu' })).toBeFocused()
  await expect(menu.getByRole('button', { name: 'Sign out' })).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(menu).toBeHidden()
  await expect(open).toBeFocused()

  await open.click()
  await page.getByTestId('menu-backdrop').click({ position: { x: 340, y: 400 } })
  await expect(menu).toBeHidden()

  await open.click()
  await menu.getByRole('link', { name: 'My deployment' }).click()
  await expect(page).toHaveURL(/\/student\/deployment$/)
  await expect(menu).toBeHidden()
})

test('student pages fit a phone screen', async ({ signedInAs }) => {
  const page = await signedInAs('student', PHONE)
  for (const [path, heading] of [
    ['/student', /^Good /],
    ['/student/assessments', 'Assessments'],
    ['/student/deployment', 'My deployment'],
    ['/student/evaluation', 'My evaluation'],
    ['/student/photo-check-in', 'Photo check-in'],
    ['/student/map', 'Find a partner'],
    ['/notifications', 'Notifications'],
  ] as const) {
    await page.goto(path)
    await expect(page.getByRole('heading', { name: heading }).first()).toBeVisible()
    await expectFitsScreen(page)
  }
})

test('the weekly reports list needs no sideways scrolling on a phone', async ({ signedInAs }) => {
  const page = await signedInAs('student', PHONE)
  await page.goto('/student/deployment')
  const table = page.getByRole('table', { name: 'Weekly reports' })
  await expect(table).toBeVisible()
  const hidden = await table.evaluate<
    number,
    { parentElement: { scrollWidth: number; clientWidth: number } }
  >((el) => el.parentElement.scrollWidth - el.parentElement.clientWidth)
  expect(hidden).toBe(0)
})

test('a phone shows the whole Daily Time Record day without sideways scrolling', async ({
  signedInAs,
}) => {
  const page = await signedInAs('student', PHONE)
  await page.goto('/student/deployment?tab=dtr')
  await page.getByRole('button', { name: '‹ Previous' }).click()
  for (const field of ['AM IN', 'AM OUT', 'PM IN', 'PM OUT', 'Remarks']) {
    const box = await page
      .getByLabel(new RegExp(`^${field} on `))
      .first()
      .boundingBox()
    expect(box!.x).toBeGreaterThanOrEqual(0)
    expect(box!.x + box!.width).toBeLessThanOrEqual(360)
  }
  await expectFitsScreen(page)
})

test('on a desktop the menu is always shown', async ({ signedInAs }) => {
  const page = await signedInAs('student')
  await page.goto('/student')
  await expect(page.locator('#main-menu')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Open menu' })).toBeHidden()
})
