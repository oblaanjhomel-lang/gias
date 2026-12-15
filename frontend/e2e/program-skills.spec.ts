import type { Locator, Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

// The admin manages BSMB's skills; Samal Island Resort (BSTM, BSENTREP) starts taking BSMB
// interns. No other test uses BSMB skills or this partner.
const PROGRAM = 'BSMB · Bachelor of Science in Marine Biology'
const SKILL = 'Mangrove rehabilitation'
const RENAMED = 'Mangrove restoration'

async function openProgramSkills(admin: Page) {
  await admin.goto('/admin/assessments')
  await admin.getByLabel('Program').selectOption({ label: PROGRAM })
  await admin.getByRole('tab', { name: 'Program skills' }).click()
  const table = admin.getByRole('table', { name: 'Program skills' })
  await expect(table.getByRole('row').nth(1)).toBeVisible()
  return table
}

/** Counts for a skill's row: [items, partners need, students have]. */
async function expectCounts(table: Locator, name: string, counts: number[]) {
  const cells = table.getByRole('row').filter({ hasText: name }).getByRole('cell')
  for (const [i, count] of counts.entries()) {
    await expect(cells.nth(i + 1)).toHaveText(String(count))
  }
}

async function openPartnerProgram(partner: Page) {
  await partner.goto('/partner/skills')
  await partner.getByRole('tab', { name: 'BSMB' }).click()
  return partner.getByRole('list', { name: 'Skills we need from this program' })
}

test('the admin adds, renames, switches off and deletes a program skill; a partner needs it', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  let table = await openProgramSkills(admin)

  // Add a skill. The same name twice in one program is refused.
  await admin.getByLabel('New skill').fill(SKILL)
  await admin.getByRole('button', { name: 'Add skill' }).click()
  await expect(
    admin.getByText(`Added “${SKILL}”. Add at least 2 skills-test questions for it.`),
  ).toBeVisible()
  await admin.getByLabel('New skill').fill(SKILL)
  await admin.getByRole('button', { name: 'Add skill' }).click()
  await expect(admin.getByText('This program already has a skill with this name.')).toBeVisible()
  await admin.getByLabel('New skill').clear()

  // Rename it. Nothing uses it yet, so it can be deleted.
  await table.getByRole('button', { name: `Rename ${SKILL}` }).click()
  await expect(table.getByLabel(`New name for ${SKILL}`)).toBeFocused()
  await table.getByLabel(`New name for ${SKILL}`).fill(RENAMED)
  await table.getByRole('button', { name: 'Save' }).click()
  await expect(admin.getByText(`Renamed to “${RENAMED}”.`)).toBeVisible()
  await expectCounts(table, RENAMED, [0, 0, 0])
  await expect(table.getByRole('button', { name: `Delete ${RENAMED}` })).toBeVisible()

  // The partner starts taking BSMB interns and marks the new skill as required.
  const partner = await signedInAs('skillsPartner')
  await partner.goto('/partner/skills')
  await expect(partner.getByRole('tab', { name: 'BSMB' })).toHaveCount(0)
  await partner.getByRole('checkbox', { name: /^BSMB / }).check()
  await expect(partner.getByText('Unsaved changes.', { exact: false })).toBeVisible()
  await partner.getByRole('button', { name: 'Save programs' }).click()
  await expect(
    partner.getByText('Programs saved. Skills for a removed program were cleared.'),
  ).toBeVisible()

  let chips = await openPartnerProgram(partner)
  await chips.getByRole('button', { name: `${RENAMED}: Not needed. Activate to change.` }).click()
  await chips.getByRole('button', { name: `${RENAMED}: Preferred. Activate to change.` }).click()
  await expect(
    chips.getByRole('button', { name: `${RENAMED}: Required. Activate to change.` }),
  ).toBeVisible()
  await partner.getByRole('button', { name: 'Save skills' }).click()
  await expect(
    partner.getByText('Saved. Recommendations for BSMB students now use these needs.'),
  ).toBeVisible()

  // A partner needs it now, so the admin can't delete it; she switches it off instead.
  table = await openProgramSkills(admin)
  await expectCounts(table, RENAMED, [0, 1, 0])
  await expect(table.getByRole('button', { name: `Delete ${RENAMED}` })).toHaveCount(0)
  await table.getByRole('button', { name: `${RENAMED} active` }).click()
  await expect(admin.getByText(`“${RENAMED}” is now inactive.`)).toBeVisible()
  await expect(table.getByRole('button', { name: `${RENAMED} active` })).toHaveAttribute(
    'aria-pressed',
    'false',
  )

  // An inactive skill is hidden from partners; the program's other skills are still there.
  chips = await openPartnerProgram(partner)
  await expect(chips.getByRole('button', { name: /^Water quality testing: / })).toBeVisible()
  await expect(chips.getByRole('button', { name: new RegExp(`^${RENAMED}: `) })).toHaveCount(0)

  // The partner drops BSMB, which clears the skills it needed from it.
  await partner.getByRole('checkbox', { name: /^BSMB / }).uncheck()
  await partner.getByRole('button', { name: 'Save programs' }).click()
  await expect(
    partner.getByText('Programs saved. Skills for a removed program were cleared.'),
  ).toBeVisible()
  await expect(partner.getByRole('tab', { name: 'BSMB' })).toHaveCount(0)

  // Unused again, the skill can be deleted.
  table = await openProgramSkills(admin)
  await expectCounts(table, RENAMED, [0, 0, 0])
  await table.getByRole('button', { name: `Delete ${RENAMED}` }).click()
  await expect(admin.getByText(`Deleted “${RENAMED}”.`)).toBeVisible()
  await expect(table.getByRole('row').filter({ hasText: RENAMED })).toHaveCount(0)
})
