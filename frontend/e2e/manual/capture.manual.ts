import { expect, test as base, type BrowserContext, type Page } from '@playwright/test'
import { fileURLToPath } from 'node:url'
import { storageStatePath, type Account } from '../support/accounts'
import { logFullDay, todayLabel } from '../support/fixtures'
import { fillStudentRegistration } from '../support/registration'

/**
 * Screenshots for the user manuals in docs/manual (npm run manual:screenshots). Runs on the
 * freshly seeded e2e demo data and, like a real term, one role's work sets up the next one's
 * screen: Harold logs a day and submits his weekly report, his supervisor reviews it and
 * evaluates him, his coordinator sees the evaluation, and so on. Then
 * `node docs/manual/build.mjs` rebuilds the Word files.
 */

/** docs/manual/screenshots, from the repository root. */
const OUT = fileURLToPath(new URL('../../../docs/manual/screenshots/', import.meta.url))

/** What users really load besides the app: Google Fonts and the OpenStreetMap tiles. */
const ALLOWED_HOSTS = [
  'localhost',
  '127.0.0.1',
  'fonts.googleapis.com',
  'fonts.gstatic.com',
  'tile.openstreetmap.org',
]

const test = base.extend<{ as: (account: Account | null) => Promise<Page> }>({
  as: async ({ browser, baseURL, timezoneId, locale, viewport, deviceScaleFactor }, use) => {
    const contexts: BrowserContext[] = []
    await use(async (account) => {
      const context = await browser.newContext({
        storageState: account ? storageStatePath(account) : undefined,
        baseURL,
        timezoneId,
        locale,
        viewport,
        deviceScaleFactor,
      })
      await context.route(
        (url) => !ALLOWED_HOSTS.includes(url.hostname),
        (route) => route.fulfill({ status: 204, body: '' }),
      )
      // The Vue devtools button only exists in development.
      await context.addInitScript({
        content: `document.addEventListener('DOMContentLoaded', () => {
          const style = document.createElement('style')
          style.textContent = '#__vue-devtools-container__ { display: none !important; }'
          document.head.append(style)
        })`,
      })
      contexts.push(context)
      return context.newPage()
    })
    await Promise.all(contexts.map((c) => c.close()))
  },
})

/** Waits for the page to settle, then saves the viewport (or the whole page) as <file>.png. */
async function snap(page: Page, file: string, fullPage = false): Promise<void> {
  await page.waitForLoadState('networkidle')
  await page.waitForTimeout(700) // map tiles, charts and dialog transitions
  await page.screenshot({ path: `${OUT}${file}.png`, fullPage })
}

async function visit(page: Page, path: string, file: string): Promise<void> {
  await page.goto(path)
  await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible()
  await snap(page, file)
}

const HAROLD = 'Harold Dela Cruz'
const TAGUM_HUB = 'Tagum City IT Solutions Hub'
const CRITERIA = [
  'Quality of work',
  'Technical competence',
  'Attendance & punctuality',
  'Initiative',
  'Communication',
  'Teamwork & conduct',
]
const SCALE = ['', 'Poor', 'Fair', 'Satisfactory', 'Very satisfactory', 'Outstanding']

test('user manual screenshots', async ({ as }) => {
  // ---- Before signing in ---------------------------------------------------------------------
  const visitor = await as(null)
  await visitor.goto('/login')
  await snap(visitor, 'common/sign-in')

  await fillStudentRegistration(visitor, {
    name: 'Rhea Mae Labrador',
    email: 'rhea.labrador@student.test',
    password: 'Register2026',
    studentNumber: 'DNSC-2026-0101',
    program: 'BSEDENG — Bachelor of Secondary Education Major in English',
  })
  await snap(visitor, 'student/01-register', true)
  await visitor.getByRole('button', { name: 'Submit registration' }).click()
  await expect(visitor.getByRole('heading', { name: 'Registration received.' })).toBeVisible({
    timeout: 60_000,
  })
  await snap(visitor, 'student/02-registration-received')

  await visitor.goto('/register/partner')
  await visitor.getByLabel('Company name').fill('Panabo Coastal Logistics')
  await visitor.getByLabel('Contact person').fill('Ramon Villareal')
  await visitor.getByLabel('Email').fill('hr@panabo-logistics.test')
  await visitor.getByLabel('Contact number').fill('09181234567')
  await visitor.getByLabel('Street / barangay').fill('Purok 5, Barangay Gredu')
  await visitor.getByLabel('City or municipality').fill('Panabo City')
  await visitor.getByLabel('Province').selectOption('Davao del Norte')
  await visitor.getByLabel('Intern slots').fill('4')
  await snap(visitor, 'partner/01-register', true)

  // ---- Student, part 1: assessment, deployment, DTR, weekly report ---------------------------
  const newStudent = await as('firstAttemptStudent')
  await visit(newStudent, '/student/assessments', 'student/04-assessments')
  await newStudent.getByRole('button', { name: 'Start' }).click()
  await expect(newStudent.getByText('One attempt only.')).toBeVisible()
  await snap(newStudent, 'student/05-assessment-rules')
  await newStudent.getByRole('button', { name: 'Start' }).click()
  await expect(newStudent.getByText('Question 1 of 24')).toBeVisible()
  const prompt = await newStudent.locator('legend').innerText()
  await newStudent
    .getByRole('group', { name: prompt, exact: true })
    .getByRole('radio')
    .nth(1)
    .check()
  await expect(newStudent.getByText('✓ Saved')).toBeVisible()
  await snap(newStudent, 'student/06-assessment-question')

  const student = await as('student')
  await visit(student, '/student', 'student/03-dashboard')
  await visit(student, '/student/assessments/results', 'student/07-assessment-results')
  await visit(student, '/student/map', 'student/08-find-a-partner')
  await visit(student, '/student/deployment', 'student/09-deployment')

  await student.goto('/student/deployment?tab=dtr')
  const today = await todayLabel(student)
  await logFullDay(student, today)
  const week = Number(
    /^Week (\d+)/.exec(
      await student.getByRole('heading', { level: 3, name: /^Week \d+ ·/ }).innerText(),
    )![1],
  )
  await snap(student, 'student/10-dtr')

  await student.getByRole('tab', { name: 'Weekly reports' }).click()
  await student.getByRole('button', { name: `Edit week ${week}`, exact: true }).click()
  const report = student.getByRole('dialog', { name: `Week ${week} report` })
  await report
    .getByLabel('Tasks')
    .fill('Set up the computer laboratory network and helped the IT staff with help-desk tickets.')
  await report
    .getByLabel(/learn/i)
    .fill('How a small office network is documented and how tickets are prioritised.')
  await snap(student, 'student/11-weekly-report')
  await report.getByRole('button', { name: 'Submit for signature' }).click()
  await report.getByRole('button', { name: 'Yes, submit' }).click()
  await expect(
    student.getByText(`Week ${week} was submitted for your supervisor’s signature.`),
  ).toBeVisible()

  // ---- Partner (Harold's supervisor) --------------------------------------------------------
  const partner = await as('partner')
  await visit(partner, '/partner', 'partner/02-dashboard')
  await visit(partner, '/partner/map', 'partner/03-site-on-map')
  await visit(partner, '/partner/skills', 'partner/04-programs')
  await partner.getByRole('heading', { name: 'Skills we need' }).scrollIntoViewIfNeeded()
  await snap(partner, 'partner/05-skills')

  await visit(partner, '/partner/interns', 'partner/06-interns')
  await partner
    .getByRole('button', { name: `Review week ${week} from ${HAROLD}`, exact: true })
    .click()
  await snap(partner, 'partner/07-review-report')
  await partner
    .getByRole('dialog')
    .getByRole('button', { name: 'Countersign', exact: true })
    .click()
  await expect(
    partner.getByRole('button', { name: `Review week ${week} from ${HAROLD}`, exact: true }),
  ).toBeHidden()
  await partner.getByRole('heading', { name: 'Daily time records' }).scrollIntoViewIfNeeded()
  await snap(partner, 'partner/08-daily-time-records')

  // Wait for each load before the next click: overlapping loads can wipe ratings (app bug).
  await partner.goto('/partner/evaluations')
  await partner.waitForLoadState('networkidle')
  await partner
    .getByRole('navigation', { name: 'Interns' })
    .getByRole('button', { name: new RegExp(`^${HAROLD} `) })
    .click()
  await expect(partner.getByRole('heading', { level: 2, name: HAROLD })).toBeVisible()
  await partner.waitForLoadState('networkidle')
  const finalTab = partner.getByRole('tab', { name: 'Final' })
  if ((await finalTab.getAttribute('aria-selected')) !== 'true') {
    await finalTab.click()
    await partner.waitForLoadState('networkidle')
  }
  for (const [i, criterion] of CRITERIA.entries()) {
    const n = [5, 4, 4, 5, 4, 5][i]!
    await partner
      .getByRole('radio', { name: `${criterion}: ${n} — ${SCALE[n]}`, exact: true })
      .check()
  }
  await partner
    .getByLabel('Comments for the intern and coordinator')
    .fill('Dependable and quick to learn. Took the lead on the lab network set-up.')
  await snap(partner, 'partner/09-evaluate')
  await partner.getByRole('button', { name: 'Submit evaluation' }).click()
  await partner
    .getByRole('alertdialog', { name: `Submit ${HAROLD}’s final evaluation?` })
    .getByRole('button', { name: 'Submit evaluation' })
    .click()
  await expect(
    partner.getByText('Submitted. Waiting for the OJT Coordinator to review it.'),
  ).toBeVisible()

  // ---- Coordinator (BSEd English) -----------------------------------------------------------
  const coordinator = await as('coordinator')
  await visit(coordinator, '/coordinator', 'coordinator/01-dashboard')
  await visit(coordinator, '/coordinator/approvals', 'coordinator/02-student-approvals')
  await visit(coordinator, '/coordinator/map', 'coordinator/03-map')
  await visit(coordinator, '/coordinator/recommendations', 'coordinator/04-recommendations')
  await coordinator.getByRole('button', { name: 'Compare all three' }).click()
  await snap(coordinator, 'coordinator/05-compare')
  await coordinator.getByRole('button', { name: 'Weighted sum (WSM)' }).click()
  await coordinator
    .getByRole('button', { name: /^Place here: / })
    .first()
    .click()
  await expect(coordinator.getByRole('dialog', { name: /^Place .+\?$/ })).toBeVisible()
  await snap(coordinator, 'coordinator/06-place')
  await coordinator.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()

  await visit(coordinator, '/coordinator/assessments', 'coordinator/07-assessments')
  await coordinator.getByRole('tab', { name: 'Results' }).click()
  await snap(coordinator, 'coordinator/08-assessment-results')

  await visit(coordinator, '/coordinator/monitoring', 'coordinator/09-monitoring')
  await coordinator
    .getByRole('row')
    .filter({ hasText: TAGUM_HUB })
    .getByRole('button', { name: `Open ${HAROLD}’s deployment` })
    .click()
  const panel = coordinator.getByRole('dialog')
  await expect(panel.getByRole('heading', { level: 2, name: HAROLD })).toBeVisible()
  await snap(coordinator, 'coordinator/10-deployment')
  await panel.getByRole('tab', { name: 'DTR' }).click()
  await snap(coordinator, 'coordinator/11-deployment-dtr')

  await coordinator.goto('/coordinator/evaluations')
  await coordinator
    .getByRole('navigation', { name: 'Interns' })
    .getByRole('button', { name: new RegExp(`^${HAROLD} `) })
    .filter({ hasText: TAGUM_HUB })
    .click()
  await expect(coordinator.getByText('Took the lead on the lab network set-up.')).toBeVisible()
  await coordinator
    .getByRole('radio', {
      name: 'OJT requirements, weekly reports and documentation: 4 — Very satisfactory',
      exact: true,
    })
    .check()
  await snap(coordinator, 'coordinator/12-review-evaluation')
  await visit(coordinator, '/coordinator/analytics', 'coordinator/13-analytics')

  // ---- Student, part 2: notifications, evaluation, assistant --------------------------------
  await student.goto('/student')
  await student.getByRole('button', { name: /^Notifications, \d+ unread$/ }).click()
  await expect(student.getByRole('dialog', { name: 'Notifications' })).toBeVisible()
  await snap(student, 'student/12-notifications')
  await student.keyboard.press('Escape')
  await visit(student, '/student/evaluation', 'student/13-evaluation')

  await student.getByRole('button', { name: 'Open GIAS Assistant' }).click()
  const assistant = student.getByRole('dialog', { name: 'GIAS Assistant' })
  await assistant.getByLabel('Message GIAS Assistant').fill('How many hours have I signed so far?')
  await assistant.getByRole('button', { name: 'Send' }).click()
  await expect(assistant.getByRole('log')).toContainText('hours')
  await expect(assistant.getByLabel('The assistant is typing')).toBeHidden()
  await snap(student, 'student/14-assistant')

  // ---- Admin ----------------------------------------------------------------------------------
  const admin = await as('admin')
  await visit(admin, '/admin', 'admin/01-dashboard')
  await visit(admin, '/admin/accounts', 'admin/02-accounts')
  await admin.getByRole('button', { name: 'Add coordinator' }).click()
  await expect(admin.getByRole('dialog', { name: 'Add OJT Coordinator' })).toBeVisible()
  await snap(admin, 'admin/03-add-coordinator')
  await admin.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await visit(admin, '/admin/approvals', 'admin/04-partner-approvals')
  await admin.getByRole('tab', { name: /^Students/ }).click()
  await snap(admin, 'admin/05-student-approvals')
  await visit(admin, '/admin/map', 'admin/06-map')
  await admin.getByRole('button', { name: /^Edit pins/ }).click()
  await snap(admin, 'admin/07-map-edit-pins')
  await visit(admin, '/admin/recommendations', 'admin/08-recommendations')
  await admin.goto('/admin/assessments')
  const program = admin.getByLabel('Program')
  const bsedeng = await program
    .locator('option', { hasText: 'BSEDENG' })
    .first()
    .getAttribute('value')
  await program.selectOption(bsedeng!)
  await expect(admin.getByRole('tab', { name: 'Skills test' })).toBeVisible()
  await snap(admin, 'admin/09-assessments')
  await visit(admin, '/admin/skills', 'admin/10-matching-settings')
  await visit(admin, '/admin/monitoring', 'admin/11-deployments')
  const hours = admin.getByRole('table', { name: 'Required OJT hours' })
  await hours.scrollIntoViewIfNeeded()
  await snap(admin, 'admin/12-required-hours')
  await visit(admin, '/admin/evaluations', 'admin/13-evaluations')
  await visit(admin, '/admin/analytics', 'admin/14-analytics')
})
