import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'
import { MAP, centre } from './support/leaflet'

/** How strongly the heat map is coloured at a partner's dot (0 = no heat, 255 = solid). */
async function heatAt(page: Page, company: string): Promise<number> {
  const map = page.getByRole('region', { name: MAP })
  const dot = await centre(map.getByTitle(company, { exact: true }))
  return map.locator('canvas.gias-heat').evaluate((element, at) => {
    // The e2e project has no DOM types.
    const canvas = element as unknown as {
      width: number
      height: number
      getBoundingClientRect(): { x: number; y: number; width: number; height: number }
      getContext(type: '2d'): {
        getImageData(x: number, y: number, w: number, h: number): { data: number[] }
      }
    }
    const area = canvas.getBoundingClientRect()
    const x = Math.floor(((at.x - area.x) / area.width) * canvas.width)
    const y = Math.floor(((at.y - area.y) / area.height) * canvas.height)
    return canvas.getContext('2d').getImageData(x, y, 1, 1).data[3]!
  }, dot)
}

test('admin switches the map to a heat map and chooses what it shows', async ({ signedInAs }) => {
  const FULL = 'Mabini Mining Community Relations Office' // 3 of 3 slots taken
  const PENDING = 'Malita Agro-Industrial Estate'
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')
  const map = admin.getByRole('region', { name: MAP })
  await expect(map.getByTitle(FULL, { exact: true })).toBeVisible()

  const heat = map.locator('canvas.gias-heat')
  await expect(heat).toHaveCount(0)
  await admin.getByRole('button', { name: 'Heat map' }).click()
  await expect(heat).toHaveCount(1)

  // Every approved partner is warm; a pending one is not counted.
  const metric = admin.getByLabel('Heat shows')
  await expect(metric).toHaveValue('partners')
  await expect.poll(() => heatAt(admin, FULL)).toBeGreaterThan(0)
  expect(await heatAt(admin, PENDING)).toBe(0)

  // The full partner has interns but no open slots.
  await metric.selectOption('Interns deployed')
  await expect.poll(() => heatAt(admin, FULL)).toBeGreaterThan(0)
  await admin.getByLabel('Province').selectOption('Davao de Oro')
  await admin.getByRole('group', { name: 'Saturation' }).getByLabel('Open (3+ slots)').uncheck()
  await admin
    .getByRole('group', { name: 'Saturation' })
    .getByLabel('Nearly full (1–2 slots)')
    .uncheck()
  await expect(admin.getByRole('heading', { name: /^Partners on the map/ })).toHaveText(
    'Partners on the map (1)',
  )
  await metric.selectOption('Open slots')
  await expect(admin.getByText('No open slots match these filters.')).toBeVisible()
  await expect.poll(() => heatAt(admin, FULL)).toBe(0)

  // The dots still open the partner's details, and Pins brings the normal map back.
  await map.getByTitle(FULL, { exact: true }).click()
  await expect(map.locator('.leaflet-popup-content')).toContainText(FULL)
  await admin.getByRole('button', { name: 'Pins', exact: true }).click()
  await expect(heat).toHaveCount(0)
  await expect(map.locator('.leaflet-popup-content')).toContainText(FULL)
})

test('the company name in the popup opens the partner page, on pins and heat map', async ({
  signedInAs,
}) => {
  const COMPANY = 'Davao City Digital Services Inc.'
  const admin = await signedInAs('admin')
  const popup = admin.locator('.leaflet-popup-content').filter({ hasText: COMPANY })

  await admin.goto('/admin/map')
  for (const view of ['Pins', 'Heat map']) {
    await admin.getByRole('button', { name: view, exact: true }).click()
    await admin.getByRole('listitem').getByRole('button', { name: COMPANY }).click()
    await popup.getByRole('link', { name: COMPANY }).click()

    await expect(admin).toHaveURL(/\/admin\/partners\/\d+$/)
    await expect(admin.getByRole('heading', { level: 1, name: COMPANY })).toBeVisible()
    await expect(admin.getByRole('region', { name: 'Contact' })).toContainText('Ronaldo Pacquing')
    await expect(admin.getByRole('region', { name: 'Programs accepted' })).toContainText('BSIT')
    await expect(admin.getByRole('region', { name: 'Current interns' })).toBeVisible()

    // Back to the map, on the same partner.
    await admin.getByRole('link', { name: 'Back to map' }).click()
    await expect(popup).toBeVisible()
  }
})

test('a student opens a partner page from the map without contacts or interns', async ({
  signedInAs,
}) => {
  const student = await signedInAs('mapStudent')
  await student.goto('/student/map')
  await student.getByRole('complementary').getByRole('listitem').getByRole('button').first().click()
  await student.locator('.gias-popup__link').click()

  await expect(student).toHaveURL(/\/student\/partners\/\d+$/)
  await expect(student.getByRole('region', { name: 'Intern slots' })).toBeVisible()
  await expect(student.getByRole('region', { name: 'Programs accepted' })).toBeVisible()
  await expect(student.getByRole('region', { name: 'Contact' })).toHaveCount(0)
  await expect(student.getByRole('region', { name: 'Current interns' })).toHaveCount(0)
})

test('a dean and a coordinator have the heat map; a partner does not', async ({ signedInAs }) => {
  for (const role of ['dean', 'coordinator'] as const) {
    const page = await signedInAs(role)
    await page.goto(`/${role}/map`)
    await page.getByRole('button', { name: 'Heat map' }).click()
    await expect(page.locator('canvas.gias-heat')).toHaveCount(1)
  }

  const partner = await signedInAs('mapPartner')
  await partner.goto('/partner/map')
  await expect(partner.getByRole('button', { name: 'Fix my pin' })).toBeVisible()
  await expect(partner.getByRole('button', { name: 'Heat map' })).toHaveCount(0)
})

test('"View on map" in User accounts opens the map on that partner', async ({ signedInAs }) => {
  const COMPANY = 'Mati Coastal Resource Center'
  for (const role of ['admin', 'dean'] as const) {
    const page = await signedInAs(role)
    await page.goto(`/${role}/accounts`)
    await page.getByRole('tab', { name: /^Industry Partners/ }).click()
    await page.getByRole('link', { name: `View ${COMPANY} on map` }).click()

    await expect(page).toHaveURL(new RegExp(`/${role}/map\\?partner=\\d+$`))
    const map = page.getByRole('region', { name: MAP })
    await expect(map.locator('.leaflet-popup-content')).toContainText(COMPANY)
    await expect(map.getByTitle(COMPANY, { exact: true })).toBeInViewport()
  }
})
