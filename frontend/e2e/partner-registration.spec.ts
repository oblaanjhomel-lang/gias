import type { Page } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { expect, test } from './support/fixtures'

const PARTNER = {
  company: 'Mabini Coastal Resort and Events',
  contact: 'Lourdes Tabañag',
  email: 'hr@mabinicoastal.test',
  password: 'Register2026',
}
const PERMIT = 'mabini-business-permit.pdf'
const REASON = 'The business permit has expired. Upload the 2026 permit'

// A small but valid PDF: the server checks the file's content type, not just its name.
const PDF = Buffer.from(
  '%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n' +
    '2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\n' +
    'trailer << /Root 1 0 R >>\n%%EOF\n',
)

async function chooseFile(page: Page, name: string, mimeType: string, buffer: Buffer) {
  const [chooser] = await Promise.all([
    page.waitForEvent('filechooser'),
    page.getByRole('button', { name: 'Add a PDF' }).click(),
  ])
  await chooser.setFiles({ name, mimeType, buffer })
}

async function signIn(page: Page): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('Email').fill(PARTNER.email)
  await page.getByLabel('Password', { exact: true }).fill(PARTNER.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
}

test('a partner registers with a document, the admin opens it, returns the registration and then approves it', async ({
  page,
  signedInAs,
}) => {
  // The partner fills in the form and attaches a business permit. A non-PDF is refused.
  await page.goto('/register/partner')
  await page.getByLabel('Company name').fill(PARTNER.company)
  await page.getByLabel('Contact person').fill(PARTNER.contact)
  await page.getByLabel('Email').fill(PARTNER.email)
  await page.getByLabel('Contact number').fill('09181234567')
  await page.getByLabel('Street / barangay').fill('Purok 5, Barangay Mabini')
  await page.getByLabel('City or municipality').fill('Mabini')
  await page.getByLabel('Province').selectOption('Davao de Oro')
  await page.getByLabel('Intern slots').fill('3')
  await page.getByLabel('Password', { exact: true }).fill(PARTNER.password)
  await page.getByLabel('Confirm password').fill(PARTNER.password)

  await chooseFile(page, 'permit.docx', 'application/msword', Buffer.from('not a pdf'))
  await expect(
    page.getByRole('alert').filter({ hasText: 'permit.docx is not a PDF.' }),
  ).toBeVisible()

  await chooseFile(page, PERMIT, 'application/pdf', PDF)
  await expect(page.getByRole('button', { name: `Remove ${PERMIT}` })).toBeVisible()

  // Submitting without the document's type is refused by the server.
  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByText('Choose the document type.')).toBeVisible()
  await expect(page.getByLabel(`Document type for ${PERMIT}`)).toBeFocused()

  await page.getByLabel(`Document type for ${PERMIT}`).selectOption({ label: 'Business permit' })
  await page.getByRole('button', { name: 'Submit registration' }).click()
  await expect(page.getByRole('heading', { name: 'Registration received.' })).toBeVisible()
  await expect(
    page.getByText(`We'll email ${PARTNER.email} once it has been reviewed.`),
  ).toBeVisible()

  // Until it is reviewed the partner cannot sign in.
  await signIn(page)
  await expect(page.getByText('Your account is awaiting approval.')).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // The admin is notified; the notification opens the approvals page.
  const admin = await signedInAs('admin')
  await admin.goto('/admin')
  await admin.getByRole('button', { name: /^Notifications, [1-9]\d* unread$/ }).click()
  await admin
    .getByRole('dialog', { name: 'Notifications' })
    .getByRole('button', {
      name: new RegExp(`${PARTNER.company} registered as an Industry Partner`),
    })
    .click()
  await expect(admin).toHaveURL(/\/admin\/approvals/)
  await expect(admin.getByRole('tab', { name: /^Industry Partners/ })).toHaveAttribute(
    'aria-selected',
    'true',
  )

  const card = admin.getByRole('article', { name: PARTNER.company })
  await expect(card).toContainText('3 intern slots · Mabini, Davao de Oro')
  await expect(card).toContainText(`${PARTNER.contact} · 09181234567`)
  await expect(card).toContainText(PARTNER.email)

  // The admin opens the uploaded document: it is the file the partner sent.
  const [download] = await Promise.all([
    admin.waitForEvent('download'),
    card.getByRole('button', { name: `Download Business permit: ${PERMIT}` }).click(),
  ])
  expect(download.suggestedFilename()).toBe(PERMIT)
  expect(await readFile(await download.path())).toEqual(PDF)

  // The admin returns it with a reason.
  await card.getByRole('button', { name: `Return ${PARTNER.company}` }).click()
  const dialog = admin.getByRole('alertdialog', {
    name: `Return ${PARTNER.company}’s registration?`,
  })
  await dialog.getByLabel('Reason (sent to the applicant)').fill(REASON)
  await dialog.getByRole('button', { name: 'Return registration' }).click()
  await expect(dialog).toBeHidden()
  await expect(
    admin.getByText(
      `Returned ${PARTNER.company}’s registration. They have been emailed your reason.`,
    ),
  ).toBeVisible()
  await expect(card.getByText('Returned', { exact: true })).toBeVisible()

  // The partner is refused with the reason.
  await signIn(page)
  await expect(
    page.getByText(
      `Your registration was returned: ${REASON}. Contact your OJT Coordinator or the System Development Office.`,
    ),
  ).toBeVisible()
  await expect(page).toHaveURL(/\/login$/)

  // The admin finds it under Returned, with the reason, and approves it.
  await admin.reload()
  await admin.getByRole('group', { name: 'Show' }).getByRole('button', { name: 'Returned' }).click()
  await expect(card).toContainText(REASON)
  await expect(card.getByRole('button', { name: `Return ${PARTNER.company}` })).toHaveCount(0)
  await card.getByRole('button', { name: `Approve ${PARTNER.company}` }).click()
  await expect(
    admin.getByText(`Approved ${PARTNER.company}. They have been emailed a sign-in link.`),
  ).toBeVisible()
  await expect(card.getByText('✓ Approved')).toBeVisible()

  // Now the partner signs in to their home.
  await signIn(page)
  await expect(page).toHaveURL(/\/partner$/)
})
