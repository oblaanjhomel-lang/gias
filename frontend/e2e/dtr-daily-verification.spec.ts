import { escapeRegExp, expect, logFullDay, test, todayLabel } from './support/fixtures'

test('partner flags a DTR day, the student fixes it from the notification, the partner verifies it', async ({
  signedInAs,
}) => {
  const student = await signedInAs('student')
  const partner = await signedInAs('partner')

  // The student logs today.
  await student.goto('/student/deployment?tab=dtr')
  const today = await todayLabel(student)
  await logFullDay(student, today)

  // The partner flags it with a note.
  const day = escapeRegExp(today)
  const note = 'You left at 3 pm that day, not 5 pm.'
  await partner.goto('/partner/interns')
  await partner.getByRole('button', { name: new RegExp(`^Flag ${day} for `) }).click()
  await partner.getByLabel(new RegExp(`fix on ${day}\\?`)).fill(note)
  await partner.getByRole('button', { name: 'Flag day' }).click()
  await expect(partner.getByText(`Your note: ${note}`)).toBeVisible()

  // The student is notified; the notification opens the DTR at that week, with the note.
  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await student
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', { name: /flagged your DTR/ })
    .first()
    .click()
  await expect(student).toHaveURL(/\/student\/deployment\?tab=dtr&week=\d+$/)
  await expect(student.getByText(`Your supervisor flagged ${today}:`)).toBeVisible()
  await expect(student.getByText(note)).toBeVisible()

  // The student fixes the day; saving clears the flag.
  await student.getByLabel(`PM OUT on ${today}`, { exact: true }).fill('15:00')
  await student.getByRole('button', { name: `Save ${today}`, exact: true }).click()
  await expect(student.getByText(`Your supervisor flagged ${today}:`)).toBeHidden()

  // The partner verifies the corrected day.
  await partner.reload()
  await partner.getByRole('button', { name: new RegExp(`^Verify ${day} for `) }).click()
  await expect(
    partner.getByRole('button', { name: new RegExp(`^Undo verification of ${day} for `) }),
  ).toBeVisible()

  // The verified day is locked for the student.
  await student.reload()
  await expect(student.getByLabel(`AM IN on ${today}`, { exact: true })).toBeDisabled()
  await expect(student.getByText('Verified: locked')).toBeVisible()
})
