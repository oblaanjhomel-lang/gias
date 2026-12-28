import type { Page } from '@playwright/test'
import type { Account } from './support/accounts'
import { expect, test } from './support/fixtures'

/**
 * Smoke test: every page opens for a role allowed to see it, shows its title and heading, and
 * loads without a browser error or a failed API call. The journeys test what the pages do.
 * Left out: the test-taking page (needs an attempt in progress; the assessment journey covers it).
 */
const PAGES: { account: Account; path: string; title: string }[] = [
  // Admin
  { account: 'admin', path: '/admin', title: 'Dashboard' },
  { account: 'admin', path: '/admin/accounts', title: 'User accounts' },
  { account: 'admin', path: '/admin/approvals', title: 'Approvals' },
  { account: 'admin', path: '/admin/map', title: 'GIS map' },
  { account: 'admin', path: '/admin/recommendations', title: 'Placement recommendations' },
  { account: 'admin', path: '/admin/skills', title: 'Matching settings' },
  { account: 'admin', path: '/admin/assessments', title: 'Assessments' },
  { account: 'admin', path: '/admin/monitoring', title: 'All deployments' },
  { account: 'admin', path: '/admin/evaluations', title: 'Evaluations' },
  { account: 'admin', path: '/admin/analytics', title: 'Analytics' },
  { account: 'admin', path: '/notifications', title: 'Notifications' },
  // Dean
  { account: 'dean', path: '/dean', title: 'Dashboard' },
  { account: 'dean', path: '/dean/accounts', title: 'User accounts' },
  { account: 'dean', path: '/dean/approvals', title: 'Approvals' },
  { account: 'dean', path: '/dean/map', title: 'GIS map' },
  { account: 'dean', path: '/dean/recommendations', title: 'Placement recommendations' },
  { account: 'dean', path: '/dean/skills', title: 'Matching settings' },
  { account: 'dean', path: '/dean/school-year', title: 'School year' },
  { account: 'dean', path: '/dean/assessments', title: 'Assessments' },
  { account: 'dean', path: '/dean/monitoring', title: 'All deployments' },
  { account: 'dean', path: '/dean/evaluations', title: 'Evaluations' },
  { account: 'dean', path: '/dean/analytics', title: 'Analytics' },
  { account: 'dean', path: '/notifications', title: 'Notifications' },
  // OJT Coordinator
  { account: 'coordinator', path: '/coordinator', title: 'Dashboard' },
  { account: 'coordinator', path: '/coordinator/approvals', title: 'Student approvals' },
  { account: 'coordinator', path: '/coordinator/map', title: 'GIS map' },
  {
    account: 'coordinator',
    path: '/coordinator/recommendations',
    title: 'Placement recommendations',
  },
  { account: 'coordinator', path: '/coordinator/assessments', title: 'Assessments' },
  { account: 'coordinator', path: '/coordinator/monitoring', title: 'Intern monitoring' },
  { account: 'coordinator', path: '/coordinator/evaluations', title: 'Evaluations' },
  { account: 'coordinator', path: '/coordinator/analytics', title: 'Analytics' },
  { account: 'coordinator', path: '/notifications', title: 'Notifications' },
  // Industry Partner
  { account: 'partner', path: '/partner', title: 'Dashboard' },
  { account: 'partner', path: '/partner/map', title: 'Our site on map' },
  { account: 'partner', path: '/partner/skills', title: 'Programs & skills' },
  { account: 'partner', path: '/partner/interns', title: 'Our interns' },
  { account: 'partner', path: '/partner/evaluations', title: 'Evaluate interns' },
  { account: 'partner', path: '/notifications', title: 'Notifications' },
  // Student (placed)
  { account: 'student', path: '/student', title: 'Dashboard' },
  { account: 'student', path: '/student/map', title: 'Find a partner' },
  { account: 'student', path: '/student/assessments', title: 'Assessments' },
  { account: 'student', path: '/student/assessments/results', title: 'My results' },
  { account: 'student', path: '/student/deployment', title: 'My deployment' },
  { account: 'student', path: '/student/evaluation', title: 'My evaluation' },
  { account: 'student', path: '/notifications', title: 'Notifications' },
]

const GUEST_PAGES: { path: string; heading: string }[] = [
  { path: '/login', heading: 'Sign in' },
  { path: '/register/student', heading: 'Register as a student' },
  { path: '/register/partner', heading: 'Register your company' },
  { path: '/reset-password?token=abc&email=someone%40example.test', heading: 'Set your password' },
]

/**
 * Collects browser errors and failed API calls while the page is used. For a guest, the app's
 * session check (GET /api/auth/me → 401) is expected, and so is the console line Chrome logs
 * for it.
 */
function watchProblems(page: Page, { guest = false } = {}): string[] {
  const problems: string[] = []
  page.on('pageerror', (error) => problems.push(`Uncaught: ${error.message}`))
  page.on('console', (message) => {
    if (message.type() !== 'error') return
    if (guest && message.text().includes('status of 401')) return
    problems.push(`Console: ${message.text()}`)
  })
  page.on('response', (response) => {
    if (!response.url().includes('/api/') || response.status() < 400) return
    if (guest && response.status() === 401 && response.url().endsWith('/api/auth/me')) return
    problems.push(`API ${response.status()}: ${response.request().method()} ${response.url()}`)
  })
  return problems
}

for (const { account, path, title } of PAGES) {
  test(`${account} opens ${path}`, async ({ signedInAs }) => {
    const page = await signedInAs(account)
    const problems = watchProblems(page)

    await page.goto(path)
    await expect(page).toHaveURL(new RegExp(`${path.replace(/\//g, '\\/')}$`))
    await expect(
      page.getByRole('navigation', { name: 'Breadcrumb' }).locator('[aria-current="page"]'),
    ).toHaveText(title)
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible()
    await page.waitForLoadState('networkidle')

    expect(problems).toEqual([])
  })
}

for (const { path, heading } of GUEST_PAGES) {
  test(`a guest opens ${path}`, async ({ page }) => {
    const problems = watchProblems(page, { guest: true })

    await page.goto(path)
    await expect(page.getByRole('heading', { level: 1, name: heading })).toBeVisible()
    await page.waitForLoadState('networkidle')

    expect(problems).toEqual([])
  })
}
