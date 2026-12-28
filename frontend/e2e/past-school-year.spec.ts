import { expect, test } from './support/fixtures'

// Read-only: past school years can't be changed. The rules for which records belong to a year are
// covered by backend/tests/Feature/PastSchoolYearTest.php.
const PAST = 'AY 2025–2026'
const CURRENT = 'AY 2026–2027'

test('a dean opens a past school year on every student and OJT page, view only', async ({
  signedInAs,
}) => {
  const dean = await signedInAs('dean')
  await dean.goto('/dean')
  const nav = dean.getByRole('navigation', { name: 'Main' })
  const year = dean.getByLabel('Viewing school year')
  const back = dean.getByRole('button', { name: `Back to ${CURRENT}` })
  await expect(year.locator('option:checked')).toHaveText(`${CURRENT} (current)`)
  await expect(back).toBeHidden()

  await year.selectOption({ label: PAST })
  await expect(dean.getByText(`Viewing ${PAST}. Past school years are view only.`)).toBeVisible()
  await expect(dean.getByRole('heading', { level: 1, name: PAST })).toBeVisible()

  // The choice follows to other pages and survives a reload.
  await nav.getByRole('link', { name: 'Recommendations' }).click()
  await expect(dean.getByRole('heading', { name: `Placements in ${PAST}` })).toBeVisible()
  await expect(
    dean
      .getByRole('row')
      .filter({ hasText: /completed/i })
      .first(),
  ).toBeVisible()
  await dean.reload()
  await expect(dean.getByRole('heading', { name: `Placements in ${PAST}` })).toBeVisible()
  await expect(year.locator('option:checked')).toHaveText(PAST)

  await nav.getByRole('link', { name: 'Approvals' }).click()
  await expect(dean.getByText(`Students who registered for ${PAST}`)).toBeVisible()
  await expect(dean.getByRole('article').or(dean.getByText('DEMO-ALUM-')).first()).toBeVisible()
  await expect(dean.getByRole('button', { name: /^(Approve|Return)\b(?!ed)/ })).toHaveCount(0)

  await nav.getByRole('link', { name: 'GIS map' }).click()
  await expect(dean.getByText(`Partners that hosted interns in ${PAST}.`)).toBeVisible()

  // Accounts aren't tied to a school year.
  await nav.getByRole('link', { name: 'User accounts' }).click()
  await expect(dean.getByText('This page is the same for every school year.')).toBeVisible()

  await back.click()
  await expect(back).toBeHidden()
  await expect(year.locator('option:checked')).toHaveText(`${CURRENT} (current)`)
})

test('a coordinator reads a past intern’s record but gets no actions', async ({ signedInAs }) => {
  const coordinator = await signedInAs('coordinator')
  await coordinator.goto('/coordinator')
  const nav = coordinator.getByRole('navigation', { name: 'Main' })
  await coordinator.getByLabel('Viewing school year').selectOption({ label: PAST })

  await nav.getByRole('link', { name: 'Intern monitoring' }).click()
  await coordinator
    .getByRole('row')
    .filter({ hasText: /completed/i })
    .first()
    .getByRole('button', { name: /^Open / })
    .click()
  const record = coordinator.getByRole('dialog')
  await expect(record).toContainText('Closing conditions')
  await expect(
    record.getByRole('button', { name: /close now|reopen|withdraw|complete/i }),
  ).toHaveCount(0)
})

test('the photo check-in radius and selfie queue are hidden in a past school year', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  await admin.route('**/api/face-enrolments', (route) =>
    route.fulfill({
      json: {
        data: [
          {
            id: 1,
            status: 'pending',
            submitted_at: '2026-12-01T08:00:00+08:00',
            student: { id: 1, name: 'Selfie Student', program: 'BSIT', student_number: '2023-1' },
          },
        ],
      },
    }),
  )
  const selfies = admin.getByRole('heading', { name: /^Photo check-in selfies/ })
  const radius = admin.getByRole('heading', { name: 'Check-in radius' })
  const nav = admin.getByRole('navigation', { name: 'Main' })

  await admin.goto('/admin/approvals')
  await expect(selfies).toBeVisible()
  await nav.getByRole('link', { name: 'GIS map' }).click()
  await expect(radius).toBeVisible()

  await admin.getByLabel('Viewing school year').selectOption({ label: PAST })
  await expect(admin.getByText(`Partners that hosted interns in ${PAST}.`)).toBeVisible()
  await expect(radius).toHaveCount(0)
  await nav.getByRole('link', { name: 'Approvals' }).click()
  await expect(admin.getByText('DEMO-ALUM-').first()).toBeVisible()
  await expect(selfies).toHaveCount(0)

  await admin.getByRole('button', { name: `Back to ${CURRENT}` }).click()
  await expect(selfies).toBeVisible()
})

test('students and partners have no school year dropdown', async ({ signedInAs }) => {
  for (const role of ['student', 'partner'] as const) {
    const page = await signedInAs(role)
    await page.goto(`/${role}`)
    await expect(page.getByRole('navigation', { name: 'Main' })).toBeVisible()
    await expect(page.getByLabel('Viewing school year')).toHaveCount(0)
  }
})
