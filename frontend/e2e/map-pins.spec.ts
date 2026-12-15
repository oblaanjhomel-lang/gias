import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'
import { MAP, centre, distance, drag } from './support/leaflet'

/**
 * The admin's "Edit pins" tool. Uses two demo partners no other test refers to, whose seeded
 * pins are Carmen 7.34500, 125.70600 and Nabunturan 7.60470, 125.96450.
 */

const CARMEN = 'Carmen Municipal Agriculture Office'
const NABUNTURAN = 'Nabunturan Rural Development Office'

/** Opens a partner's popup from the panel list and reads its coordinates. */
async function pinOf(page: Page, company: string): Promise<[number, number]> {
  const onMap = page.getByRole('heading', { name: /^Partners on the map \(\d+\)$/ })
  await page
    .locator('section')
    .filter({ has: onMap })
    .getByRole('listitem')
    .filter({ hasText: company })
    .getByRole('button')
    .click()
  const popup = page.locator('.leaflet-popup-content').filter({ hasText: company })
  await expect(popup).toContainText(/-?\d+\.\d{5}, -?\d+\.\d{5}/)
  const [, lat, lng] = (await popup.innerText()).match(/(-?\d+\.\d{5}), (-?\d+\.\d{5})/)!
  return [Number(lat), Number(lng)]
}

test('admin edits pins: one unsaved move at a time, undone by turning it off, then saved', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')

  const map = admin.getByRole('region', { name: MAP })
  const carmen = map.getByTitle(CARMEN, { exact: true })
  const nabunturan = map.getByTitle(NABUNTURAN, { exact: true })
  await expect(carmen).toBeVisible()
  await expect(nabunturan).toBeVisible()

  const editPins = admin.getByRole('button', { name: /^Edit pins/ })
  const confirm = admin.getByRole('status').filter({ hasText: /Move .+ here\?/ })
  await expect(editPins).toHaveAttribute('aria-pressed', 'false')
  await expect(editPins).toContainText('OFF')

  // While off, a drag only pans the map.
  await drag(admin, carmen, 60, 40)
  await expect(confirm).toBeHidden()

  await editPins.click()
  await expect(editPins).toHaveAttribute('aria-pressed', 'true')
  await expect(editPins).toContainText('ON — drag a marker')
  const carmenStart = await centre(carmen)
  const nabunturanStart = await centre(nabunturan)

  // Dragging a second marker before saving puts the first one back.
  await drag(admin, carmen, 60, 40)
  await expect(confirm).toContainText(`Move ${CARMEN} here?`)
  expect(await distance(carmen, carmenStart)).toBeGreaterThan(50)
  await drag(admin, nabunturan, 60, 40)
  await expect(confirm).toContainText(`Move ${NABUNTURAN} here?`)
  await expect(confirm).not.toContainText(CARMEN)
  await expect.poll(() => distance(carmen, carmenStart)).toBeLessThan(2)

  // Turning Edit pins off discards the unsaved move.
  await editPins.click()
  await expect(editPins).toHaveAttribute('aria-pressed', 'false')
  await expect(confirm).toBeHidden()
  await expect.poll(() => distance(nabunturan, nabunturanStart)).toBeLessThan(2)

  // Back on: drag and save. The marker stays where it was dropped.
  await editPins.click()
  await drag(admin, nabunturan, 60, 40)
  await expect(confirm).toContainText(`Move ${NABUNTURAN} here?`)
  await confirm.getByRole('button', { name: 'Save' }).click()
  await expect(confirm).toBeHidden()
  const dropped = { x: nabunturanStart.x + 60, y: nabunturanStart.y + 40 }
  await expect.poll(() => distance(nabunturan, dropped)).toBeLessThan(2)

  // Only Nabunturan moved, south-east of its old pin; Carmen kept its seeded one.
  const [lat, lng] = await pinOf(admin, NABUNTURAN)
  expect(lat).toBeLessThan(7.6047)
  expect(lng).toBeGreaterThan(125.9645)
  expect(await pinOf(admin, CARMEN)).toEqual([7.345, 125.706])

  // The new pin survives a reload.
  await admin.reload()
  await expect(nabunturan).toBeVisible()
  expect(await pinOf(admin, NABUNTURAN)).toEqual([lat, lng])
})
