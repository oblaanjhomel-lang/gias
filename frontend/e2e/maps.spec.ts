import { expect, test, todayLabel } from './support/fixtures'
import { MAP, centre, distance, drag } from './support/leaflet'

test('partner fixes their pin: a drag can be undone, then saved', async ({ signedInAs }) => {
  const COMPANY = 'Mati Coastal Resource Center'
  const partner = await signedInAs('mapPartner')
  await partner.goto('/partner/map')

  await expect(partner.getByRole('heading', { level: 1, name: COMPANY })).toBeVisible()
  await expect(partner.getByText('Pinned manually.')).toBeVisible()
  const coordinates = partner.getByText(/^-?\d+\.\d{5}, -?\d+\.\d{5}$/)
  await expect(coordinates).toHaveText('6.95500, 126.21670')

  const marker = partner.getByRole('region', { name: MAP }).getByTitle(COMPANY, { exact: true })
  await expect(marker).toBeVisible()
  const fix = partner.getByRole('button', { name: 'Fix my pin' })
  await expect(fix).toHaveAttribute('aria-pressed', 'false')

  // Before "Fix my pin" a drag only pans the map.
  await drag(partner, marker, 60, 40)
  await expect(partner.getByText(`Move ${COMPANY} here?`)).toBeHidden()
  await expect(coordinates).toHaveText('6.95500, 126.21670')

  // Drag, then Undo: the marker goes back and nothing is saved.
  await fix.click()
  const start = await centre(marker)
  await expect(fix).toHaveAttribute('aria-pressed', 'true')
  await expect(partner.getByText('Drag your marker to the right spot, then save.')).toBeVisible()
  await drag(partner, marker, 60, 40)
  const confirm = partner.getByRole('status').filter({ hasText: `Move ${COMPANY} here?` })
  await expect(confirm).toBeVisible()
  await confirm.getByRole('button', { name: 'Undo' }).click()
  await expect(confirm).toBeHidden()
  await expect.poll(() => distance(marker, start)).toBeLessThan(2)
  await expect(coordinates).toHaveText('6.95500, 126.21670')

  // Drag again and save: the new spot is south-east of the old one and survives a reload.
  await drag(partner, marker, 60, 40)
  await confirm.getByRole('button', { name: 'Save' }).click()
  await expect(confirm).toBeHidden()
  await expect(coordinates).not.toHaveText('6.95500, 126.21670')
  const [lat, lng] = (await coordinates.innerText()).split(', ').map(Number) as [number, number]
  expect(lat).toBeLessThan(6.955)
  expect(lng).toBeGreaterThan(126.2167)
  await partner.getByRole('button', { name: 'Show on map' }).click()
  await expect(partner.locator('.leaflet-popup-content')).toContainText(
    `${lat.toFixed(5)}, ${lng.toFixed(5)}`,
  )

  await partner.reload()
  await expect(coordinates).toHaveText(`${lat.toFixed(5)}, ${lng.toFixed(5)}`)
  await expect(partner.getByText('Pinned manually.')).toBeVisible()
})

test('a pin the admin moves must be confirmed again by the partner', async ({ signedInAs }) => {
  const COMPANY = 'Mati Coastal Resource Center'
  const partner = await signedInAs('mapPartner')
  const admin = await signedInAs('admin')
  const today = await todayLabel(partner)

  // Saved by the partner (previous test): confirmed.
  await partner.goto('/partner/map')
  const confirmed = partner.getByText(/You confirmed this pin as your site on /)
  await expect(confirmed).toHaveText(`You confirmed this pin as your site on ${today}.`)
  const confirmBox = partner.getByTestId('confirm-site')
  await expect(confirmBox).toBeHidden()

  // The admin moves it.
  await admin.goto('/admin/map')
  const map = admin.getByRole('region', { name: MAP })
  const marker = map.getByTitle(COMPANY, { exact: true })
  await expect(marker).toBeVisible()
  await admin.getByRole('button', { name: /^Edit pins/ }).click()
  await drag(admin, marker, -40, -30)
  const bar = admin.getByRole('status').filter({ hasText: `Move ${COMPANY} here?` })
  await expect(bar).toContainText('The partner will have to confirm the new spot as their site.')
  await bar.getByRole('button', { name: 'Save' }).click()
  await expect(bar).toBeHidden()
  await admin.getByRole('button', { name: /^Edit pins/ }).click()

  const popup = admin.locator('.leaflet-popup-content')
  const openPopup = () =>
    admin.getByRole('listitem').filter({ hasText: COMPANY }).getByRole('button').click()
  await openPopup()
  await expect(popup).toContainText('Not confirmed by the partner yet')

  // The partner is asked to confirm, and confirms it as is.
  await partner.reload()
  await expect(confirmed).toBeHidden()
  await expect(confirmBox).toContainText('Is this pin exactly where your interns work?')
  await confirmBox.getByRole('button', { name: 'Yes, this is my site' }).click()
  await expect(confirmBox).toBeHidden()
  await expect(confirmed).toHaveText(`You confirmed this pin as your site on ${today}.`)
  await partner.reload()
  await expect(confirmed).toBeVisible()

  await admin.reload()
  await openPopup()
  await expect(popup).toContainText('Confirmed by the partner')
})

test('admin sets the photo check-in radius', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')

  const section = admin.getByRole('region', { name: 'Check-in radius' })
  const radius = section.getByLabel('Check-in radius in metres')
  const save = section.getByRole('button', { name: 'Save' })
  await expect(radius).toHaveValue('150')
  await expect(section).toContainText('100–200 m.')
  await expect(save).toBeDisabled()

  // Outside 100–200 m: the browser refuses the form and nothing is saved.
  await radius.fill('250')
  await save.click()
  expect(
    await radius.evaluate((input: { validity: { valid: boolean } }) => input.validity.valid),
  ).toBe(false)

  try {
    await radius.fill('120')
    await save.click()
    await expect(section).toContainText(/Last changed by .+ on /)
    await expect(save).toBeDisabled()
    await admin.reload()
    await expect(radius).toHaveValue('120')
  } finally {
    // Other runs start from the default.
    await radius.fill('150')
    await save.click()
    await expect(save).toBeDisabled()
  }
})

test('admin places a partner that has no location', async ({ signedInAs }) => {
  const COMPANY = 'Pantukan Coastal Enterprises'
  const admin = await signedInAs('admin')
  await admin.goto('/admin/map')

  // Listed under "Needs location", not on the map.
  const place = admin.getByRole('button', { name: `Place ${COMPANY} on map` })
  const onMap = admin.getByRole('heading', { name: /^Partners on the map \(\d+\)$/ })
  const partnerList = admin.locator('section').filter({ has: onMap }).getByRole('listitem')
  await expect(place).toBeVisible()
  await expect(partnerList.first()).toBeVisible()
  const before = Number((await onMap.innerText()).match(/\((\d+)\)/)![1])
  await expect(partnerList.filter({ hasText: COMPANY })).toHaveCount(0)

  await place.click()
  const bar = admin.getByRole('status').filter({ hasText: /Click the map where|Drag the marker/ })
  await expect(bar).toContainText(`Click the map where ${COMPANY} is.`)
  await expect(bar.getByRole('button', { name: 'Save' })).toBeDisabled()

  // Cancel leaves it unplaced.
  await bar.getByRole('button', { name: 'Cancel' }).click()
  await expect(bar).toBeHidden()
  await expect(place).toBeVisible()

  // A spot off the south-west corner (out at sea) is outside the Davao Region and refused.
  await place.click()
  const map = admin.getByRole('region', { name: MAP })
  const box = (await map.boundingBox())!
  await map.click({ position: { x: 80, y: box.height - 80 } })
  await expect(bar).toContainText('Drag the marker to adjust, then save.')
  const draft = map.getByTitle('New location (drag to adjust)')
  await expect(draft).toBeVisible()
  await bar.getByRole('button', { name: 'Save' }).click()
  await expect(bar).toContainText('The pin must be inside the Davao Region.')
  await expect(place).toBeVisible()

  // Clicking again moves the draft: just south-east of Mabini, where Pantukan is. Save.
  const mabini = await centre(map.getByTitle('Mabini Mining Community Relations Office'))
  await admin.mouse.click(mabini.x + 30, mabini.y + 40)
  await expect.poll(() => distance(draft, { x: mabini.x + 30, y: mabini.y + 40 })).toBeLessThan(2)
  await bar.getByRole('button', { name: 'Save' }).click()
  await expect(bar).toBeHidden()

  await expect(place).toBeHidden()
  await expect(onMap).toHaveText(`Partners on the map (${before + 1})`)
  await expect(map.getByTitle(COMPANY, { exact: true })).toBeVisible()

  // Survives a reload; the list entry opens the marker's popup.
  await admin.reload()
  await expect(onMap).toHaveText(`Partners on the map (${before + 1})`)
  await expect(place).toBeHidden()
  await partnerList.filter({ hasText: COMPANY }).getByRole('button').click()
  await expect(admin.locator('.leaflet-popup-content')).toContainText(COMPANY)
})

test('student sees the nearest partners with open slots, closest first', async ({ signedInAs }) => {
  const student = await signedInAs('mapStudent')
  await student.goto('/student/map')

  await expect(student.getByRole('heading', { name: 'Nearest with open slots' })).toBeVisible()
  const entries = student
    .locator('section')
    .filter({ has: student.getByRole('heading', { name: 'Nearest with open slots' }) })
    .getByRole('listitem')
  await expect(entries).toHaveCount(10)
  await expect(student.getByRole('region', { name: MAP }).getByTitle('Your home')).toBeVisible()

  const texts = await entries.allInnerTexts()
  const distances = texts.map((t) => Number(t.match(/([\d.]+) km\s*$/)![1]))
  expect(distances).toEqual([...distances].sort((a, b) => a - b))
  for (const text of texts) expect(text).toMatch(/· [1-9]\d* open slots?/)

  // Choosing one opens its popup on the map.
  const first = entries.first()
  const company = (await first.locator('span.truncate').innerText()).trim()
  await first.getByRole('button').click()
  await expect(student.locator('.leaflet-popup-content')).toContainText(company)
})

test('student without a located home is told to ask their coordinator', async ({ signedInAs }) => {
  const student = await signedInAs('noHomeStudent')
  await student.goto('/student/map')

  await expect(
    student.getByRole('status').filter({ hasText: /couldn.t locate your home address/ }),
  ).toContainText('Ask your OJT Coordinator to update it.')
  await expect(student.getByRole('heading', { name: 'Nearest with open slots' })).toBeHidden()
  await expect(student.getByRole('region', { name: MAP }).getByTitle('Your home')).toBeHidden()
})
