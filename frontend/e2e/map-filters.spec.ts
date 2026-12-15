import type { Page } from '@playwright/test'
import { expect, test } from './support/fixtures'
import { MAP } from './support/leaflet'

/**
 * The admin and coordinator map filters. Other tests place and withdraw interns, so these check
 * what each filter means (every listed partner matches it) rather than exact seeded counts,
 * except for facts no test changes: which province each demo partner is in, and that the
 * Mabini office is full and the two pending partners are pending.
 */

interface Row {
  company: string
  filled: number
  slots: number
  saturation: string
}

/** The panel's "Partners on the map" list, parsed. */
function partnerList(page: Page) {
  const heading = page.getByRole('heading', { name: /^Partners on the map \(\d+\)$/ })
  const section = page.locator('section').filter({ has: heading })
  return {
    heading,
    section,
    buttons: section.getByRole('listitem').getByRole('button'),
    async rows(): Promise<Row[]> {
      const names = await section.getByRole('listitem').getByRole('button').allInnerTexts()
      return names.map((text) => {
        const [first = ''] = text.split('\n')
        const match = /(\d+)\/(\d+)\s+interns, (.+)$/s.exec(text.replace(/\s+/g, ' ').trim())
        if (!match) throw new Error(`unexpected row: ${text}`)
        return {
          company: first.trim(),
          filled: Number(match[1]),
          slots: Number(match[2]),
          saturation: match[3]!.trim(),
        }
      })
    },
  }
}

/** Ticks exactly these saturation rows in the legend. */
async function showOnly(page: Page, labels: string[]): Promise<void> {
  const legend = page.getByRole('group', { name: 'Saturation' })
  for (const box of await legend.getByRole('checkbox').all()) {
    const label = (await box.locator('xpath=..').innerText()).trim()
    await box.setChecked(labels.includes(label))
  }
}

test('admin filters partners by saturation and province', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')
  const list = partnerList(admin)
  await expect(list.buttons.first()).toBeVisible()
  const all = (await list.rows()).length

  // The admin's legend includes pending partners; everything is ticked to start.
  const legend = admin.getByRole('group', { name: 'Saturation' })
  await expect(legend.getByRole('checkbox')).toHaveCount(4)
  for (const box of await legend.getByRole('checkbox').all()) await expect(box).toBeChecked()

  /** The saturation labels in the list, once it has caught up with the legend. */
  const saturations = async () => [...new Set((await list.rows()).map((r) => r.saturation))]

  // Full only: every slot taken. The Mabini office (3 of 3) is one of them.
  await showOnly(admin, ['Full'])
  await expect.poll(saturations).toEqual(['Full'])
  await expect(list.section).toContainText('Mabini Mining Community Relations Office')
  for (const row of await list.rows()) expect(row.filled).toBe(row.slots)

  // Nearly full only: one or two slots left.
  await showOnly(admin, ['Nearly full (1–2 slots)'])
  await expect.poll(saturations).toEqual(['Nearly full'])
  for (const row of await list.rows()) {
    expect(row.slots - row.filled).toBeGreaterThanOrEqual(1)
    expect(row.slots - row.filled).toBeLessThanOrEqual(2)
  }

  // Pending only: the two partners awaiting approval.
  await showOnly(admin, ['Pending approval'])
  await expect.poll(saturations).toEqual(['Pending'])
  await expect(list.section).toContainText('Digos Valley Food Corp.')
  await expect(list.section).toContainText('Malita Agro-Industrial Estate')

  // Nothing ticked: nothing shown.
  await showOnly(admin, [])
  await expect(list.heading).toHaveText('Partners on the map (0)')
  await expect(list.section.getByText('No partners match these filters.')).toBeVisible()

  // Everything again, then by province.
  await showOnly(admin, ['Open (3+ slots)', 'Nearly full (1–2 slots)', 'Full', 'Pending approval'])
  await expect(list.heading).toHaveText(`Partners on the map (${all})`)

  const province = admin.getByLabel('Province')
  await province.selectOption('Davao City')
  await expect
    .poll(async () => (await list.rows()).map((r) => r.company))
    .toEqual(['Davao City Digital Services Inc.', 'Southern Mindanao Medical Center'])
  for (const text of await list.buttons.allInnerTexts()) expect(text).toContain('Davao City')

  await province.selectOption('Davao Oriental')
  await expect
    .poll(async () => (await list.rows()).map((r) => r.company))
    .toEqual(['Mati Coastal Resource Center'])
  // The map shows the same: Mati's marker, not the others'.
  const map = admin.getByRole('region', { name: MAP })
  await expect(map.getByTitle('Mati Coastal Resource Center', { exact: true })).toBeVisible()
  await expect(
    map.getByTitle('Mabini Mining Community Relations Office', { exact: true }),
  ).toHaveCount(0)

  // Province and saturation combine: Davao del Sur has only a pending partner.
  await province.selectOption('Davao del Sur')
  await expect
    .poll(async () => (await list.rows()).map((r) => r.company))
    .toEqual(['Digos Valley Food Corp.'])
  await showOnly(admin, ['Open (3+ slots)', 'Nearly full (1–2 slots)', 'Full'])
  await expect(list.section.getByText('No partners match these filters.')).toBeVisible()

  await province.selectOption('All provinces')
  await expect(list.buttons.first()).toBeVisible()
  expect((await list.rows()).length).toBeLessThan(all)
})

test('admin filters partners by program', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')
  const list = partnerList(admin)
  await expect(list.buttons.first()).toBeVisible()
  const all = (await list.rows()).length

  const programs = admin.getByRole('group', { name: 'Filter by program' })
  await expect(programs.getByRole('button', { name: 'All', exact: true })).toHaveAttribute(
    'aria-pressed',
    'true',
  )

  // BSIT: only partners hosting BSIT interns now; each one's popup lists BSIT interns.
  const bsit = programs.getByRole('button', { name: 'BSIT', exact: true })
  await bsit.click()
  await expect(bsit).toHaveAttribute('aria-pressed', 'true')
  await expect.poll(async () => (await list.rows()).length).toBeLessThan(all)
  const rows = await list.rows()
  expect(rows.length).toBeGreaterThan(0)

  for (const row of rows) {
    expect(row.filled).toBeGreaterThan(0)
    await list.buttons.filter({ hasText: row.company }).click()
    // (The previous popup may still be fading out.)
    const popup = admin.locator('.leaflet-popup-content').filter({ hasText: row.company })
    await expect(popup).toContainText(/Interns by program.*BSIT \d+/s)
  }

  // Back to all.
  await programs.getByRole('button', { name: 'All', exact: true }).click()
  await expect(list.heading).toHaveText(`Partners on the map (${all})`)
})

test('admin shows the service radius and compares coverage at each radius', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')
  const summary = admin.getByRole('region', { name: 'Summary' })
  const coverageText = summary.getByText(/unplaced students live within/)
  await expect(coverageText).toContainText('within 25 km') // the configured default

  // Circles around partners with open slots appear only when asked for.
  const map = admin.getByRole('region', { name: MAP })
  const circles = map.locator('path[stroke="#006B2B"]')
  await expect(circles).toHaveCount(0)
  await admin.getByLabel('Show service radius').check()
  await expect.poll(() => circles.count()).toBeGreaterThan(0)
  await admin.getByLabel('Show service radius').uncheck()
  await expect(circles).toHaveCount(0)

  // A wider radius reaches at least as many unplaced students; the total stays the same.
  const radius = admin.getByLabel('Radius', { exact: true })
  const reached: number[] = []
  let unplaced: number | null = null
  for (const km of ['10', '25', '50']) {
    await radius.selectOption(km)
    await expect(coverageText).toContainText(`within ${km} km`)
    const [, within, total] = /(\d+) of (\d+) unplaced/.exec(await coverageText.innerText())!
    reached.push(Number(within))
    unplaced ??= Number(total)
    expect(Number(total)).toBe(unplaced)

    // The Coverage tile is the same share, rounded to one decimal.
    const percent = Math.round((Number(within) / Number(total)) * 1000) / 10
    await expect(summary.getByRole('definition').nth(3)).toHaveText(`${percent}%`)
  }
  expect(reached[0]).toBeLessThanOrEqual(reached[1]!)
  expect(reached[1]).toBeLessThanOrEqual(reached[2]!)
})

test('a coordinator starts on their own program and never sees pending partners', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('coordinator') // BSEd English
  await coordinator.goto('/coordinator/map')
  const list = partnerList(coordinator)

  const programs = coordinator.getByRole('group', { name: 'Filter by program' })
  await expect(programs.getByRole('button', { name: 'BSEDENG', exact: true })).toHaveAttribute(
    'aria-pressed',
    'true',
  )
  await expect(programs.getByRole('button', { name: 'All', exact: true })).toHaveAttribute(
    'aria-pressed',
    'false',
  )

  // Their program's host partners, each with BSEd English interns.
  await expect(list.buttons.first()).toBeVisible()
  const popup = coordinator.locator('.leaflet-popup-content')
  await list.buttons.first().click()
  await expect(popup).toContainText(/Interns by program.*BSEDENG \d+/s)

  // No "Pending approval" in the legend, and pending partners stay hidden under All.
  const legend = coordinator.getByRole('group', { name: 'Saturation' })
  await expect(legend.getByRole('checkbox')).toHaveCount(3)
  await expect(legend.getByLabel('Pending approval')).toHaveCount(0)

  await programs.getByRole('button', { name: 'All', exact: true }).click()
  await expect(list.section).toContainText('Mabini Mining Community Relations Office')
  await expect(list.section).not.toContainText('Digos Valley Food Corp.')
  await expect(list.section).not.toContainText('Malita Agro-Industrial Estate')
  for (const row of await list.rows()) expect(row.saturation).not.toBe('Pending')

  await coordinator.getByLabel('Province').selectOption('Davao del Sur')
  await expect(list.section.getByText('No partners match these filters.')).toBeVisible()
})
