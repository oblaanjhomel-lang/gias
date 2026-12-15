import { expect, logFullDay, test, todayLabel } from './support/fixtures'

/** reportStudent's name, as the partner sees it (DemoSeeder's student09). */
const INTERN = 'Ivy Dela Cruz'

test('student submits a weekly report, the partner returns it, the student resubmits, the partner countersigns', async ({
  signedInAs,
}) => {
  const student = await signedInAs('reportStudent')
  const partner = await signedInAs('partner')

  // The student logs today; the current week number comes from the DTR heading ("Week 15 · …").
  await student.goto('/student/deployment?tab=dtr')
  const today = await todayLabel(student)
  await logFullDay(student, today)
  const heading = await student.getByRole('heading', { level: 3, name: /^Week \d+ ·/ }).innerText()
  const week = Number(/^Week (\d+)/.exec(heading)![1])

  // Logging the day created the week's draft report; the student writes it and submits it.
  const submitted = `Week ${week} was submitted for your supervisor’s signature.`
  const editReport = { name: `Edit week ${week}`, exact: true }
  await student.getByRole('tab', { name: 'Weekly reports' }).click()
  await student.getByRole('button', editReport).click()
  const form = student.getByRole('dialog', { name: `Week ${week} report` })
  await expect(form.getByText('Daily Time Record · 8 h')).toBeVisible()
  await form.getByLabel('Tasks').fill('Encoded barangay records and helped at the front desk.')
  await form.getByRole('button', { name: 'Submit for signature' }).click()
  await form.getByRole('button', { name: 'Yes, submit' }).click()
  await expect(student.getByText(submitted)).toBeVisible()

  // The partner returns it with a note.
  const note = 'Please list which records you encoded each day.'
  const review = { name: `Review week ${week} from ${INTERN}`, exact: true }
  await partner.goto('/partner/interns')
  await partner.getByRole('button', review).click()
  const dialog = partner.getByRole('dialog')
  await dialog.getByRole('button', { name: 'Return', exact: true }).click()
  await dialog.getByLabel('What should the intern fix?').fill(note)
  await dialog.getByRole('button', { name: 'Return to intern' }).click()
  await expect(partner.getByRole('button', review)).toBeHidden()

  // The student sees the note in the reports list, edits the report and submits it again.
  // (/student/deployment opens on "Weekly reports"; a reload would keep ?tab=dtr.)
  await student.goto('/student/deployment')
  await expect(student.getByText(note)).toBeVisible()
  await student.getByRole('button', editReport).click()
  const edit = student.getByRole('dialog', { name: `Week ${week} report` })
  await expect(edit.getByText(note)).toBeVisible()
  await edit
    .getByLabel('Tasks')
    .fill('Mon: encoded 120 barangay clearance records. Tue: front desk, filed 40 permits.')
  await edit.getByRole('button', { name: 'Submit for signature' }).click()
  await edit.getByRole('button', { name: 'Yes, submit' }).click()
  await expect(student.getByText(submitted)).toBeVisible()

  // The partner countersigns; the report moves to "Signed".
  await partner.reload()
  await partner.getByRole('button', review).click()
  await partner
    .getByRole('dialog')
    .getByRole('button', { name: 'Countersign', exact: true })
    .click()
  await expect(partner.getByRole('button', review)).toBeHidden()
  await partner.getByRole('tab', { name: 'Signed' }).click()
  await expect(
    partner.getByRole('button', { name: `View week ${week} from ${INTERN}`, exact: true }),
  ).toBeVisible()

  // For the student the report is view-only and the week's DTR is final.
  await student.goto('/student/deployment')
  await expect(
    student.getByRole('button', { name: `View week ${week}`, exact: true }),
  ).toBeVisible()
  await student.getByRole('tab', { name: 'Daily Time Record' }).click()
  await expect(student.getByText('This week is countersigned. Its DTR is final.')).toBeVisible()
  await expect(student.getByLabel(`AM IN on ${today}`, { exact: true })).toBeDisabled()
})
