import type { Locator, Page } from '@playwright/test'
import { clearCache, setDeploymentStatus } from './support/artisan'
import { expect, test } from './support/fixtures'

/** The parts of GET /api/analytics/overview the page shows (src/types/analytics.ts). */
interface AnalyticsOverview {
  scope: { term: { key: string }; program_id: number | null; province: string | null }
  kpis: {
    placement_rate: { rate: number | null; numerator: number; denominator: number }
    active_partners: number
    partner_utilization: { rate: number | null; filled: number; slots: number }
    avg_distance_km: number | null
    completion_rate: { rate: number | null; completed: number; active_past_required: number }
    avg_final_rating: { value: number | null; descriptor: string | null }
    placements: number
  }
  by_province: { province: string; interns: number; partners: number; underserved: boolean }[]
  placements_trend: { key: string; label: string; placements: number }[]
  hours_distribution: { bucket: string; interns: number }[]
  workload:
    | {
        program: { code: string }
        coordinator: string | null
        interns: number
        partners_used: number
        load: 'heavy' | 'balanced' | 'light' | 'no_coordinator'
      }[]
    | null
  top_partners: {
    company: string
    city: string
    interns: number
    avg_final_rating: number | null
  }[]
  skills_gap: {
    program: string
    skill: string
    partners_need: number
    students_have: number
    gap: number
  }[]
  evaluation: {
    evaluated: number
    criteria: { label: string; average: number | null }[]
    lowest_criterion: { label: string } | null
  }
  algorithm_comparison: {
    algorithms: {
      label: string
      placements_using: number
      top1_agreement: number | null
      top3_agreement: number | null
      mean_rank_of_chosen: number | null
      avg_feedback_rating: number | null
      feedback_n: number
    }[]
    total_with_rank_data: number
    manual_placements: number
  }
}

// The figures themselves are checked on known data by backend/tests/Feature/AnalyticsTest.php.
// Here the server's reply is the expected value: the page must show exactly that, so the tests
// hold whatever the other specs placed, withdrew or evaluated.

/** Mae Reyes (student28): a BSEdEng intern at Samal Island that no other test uses. */
const WITHDRAWN_STUDENT = 'student28@demo.gias.test'

const isOverview = (url: URL) => url.pathname === '/api/analytics/overview'

/** Waits for the next analytics request that passes `check` and returns the server's reply. */
async function nextOverview(
  page: Page,
  check: (params: URLSearchParams) => boolean = () => true,
): Promise<{ data: AnalyticsOverview; params: URLSearchParams }> {
  const response = await page.waitForResponse((r) => {
    const url = new URL(r.url())
    return isOverview(url) && check(url.searchParams)
  })
  expect(response.ok()).toBe(true)
  const body = (await response.json()) as { data: AnalyticsOverview }
  return { data: body.data, params: new URL(response.url()).searchParams }
}

/** Opens the analytics page and returns the overview it loaded. */
async function open(page: Page, path: string): Promise<AnalyticsOverview> {
  const loaded = nextOverview(page)
  await page.goto(path)
  const { data } = await loaded
  await expect(page.getByRole('heading', { level: 1, name: 'Analytics & reporting' })).toBeVisible()
  return data
}

// The page's own formatting.
const pct = (v: number | null) => (v == null ? '—' : `${v}%`)
const num = (v: number | null) => (v == null ? '—' : v.toFixed(2))
const plural = (n: number, word: string) => `${n} ${n === 1 ? word : `${word}s`}`
const LOAD = {
  heavy: 'Heavy',
  balanced: 'Balanced',
  light: 'Light',
  no_coordinator: 'No coordinator',
}

/** Checks each row's cells (th and td) against `expected`, row by row. */
async function expectRows(rows: Locator, expected: string[][]): Promise<void> {
  await expect(rows).toHaveCount(expected.length)
  for (const [i, cells] of expected.entries()) {
    await expect(rows.nth(i).locator('th, td')).toHaveText(cells)
  }
}

/** A chart's figures, read from its "View as table" view. */
async function expectChartTable(chart: Locator, expected: string[][]): Promise<void> {
  await chart.getByRole('button', { name: 'View as table' }).click()
  await expectRows(chart.locator('tbody tr'), expected)
  await chart.getByRole('button', { name: 'View as chart' }).click()
}

/** Everything the page shows from the overview, for the admin or for a coordinator. */
async function expectPageShows(page: Page, data: AnalyticsOverview): Promise<void> {
  const { kpis } = data

  // Figure cards: label, value, note.
  const cards: [string, string, string][] = [
    [
      'Placement rate',
      pct(kpis.placement_rate.rate),
      `${kpis.placement_rate.numerator} of ${plural(kpis.placement_rate.denominator, 'student')}`,
    ],
    ['Active partners', String(kpis.active_partners), 'Approved Industry Partners'],
    [
      'Partner utilization',
      pct(kpis.partner_utilization.rate),
      `${kpis.partner_utilization.filled} of ${plural(kpis.partner_utilization.slots, 'slot')}`,
    ],
    [
      'Avg distance to site',
      kpis.avg_distance_km == null ? '—' : `${kpis.avg_distance_km} km`,
      'Home to host, straight line',
    ],
    [
      'Completion rate',
      pct(kpis.completion_rate.rate),
      `${kpis.completion_rate.completed} completed`,
    ],
    [
      'Avg final rating',
      num(kpis.avg_final_rating.value),
      kpis.avg_final_rating.descriptor ?? 'No reviewed finals yet',
    ],
  ]
  for (const card of cards) {
    const label = page.getByText(card[0], { exact: true }).and(page.locator('p'))
    await expect(label.locator('xpath=..').locator('p')).toHaveText(card)
  }

  // Interns by province: all six, underserved ones in gold.
  const provinces = page.getByRole('region', { name: 'Interns deployed by province' })
  const bars = provinces.locator('li [aria-hidden="true"] > div')
  await expect(bars).toHaveCount(data.by_province.length)
  for (const [i, p] of data.by_province.entries()) {
    await expect(bars.nth(i)).toHaveClass(p.underserved ? /bg-accent/ : /bg-brand/)
  }
  await expectChartTable(
    provinces,
    data.by_province.map((p) => [
      p.province,
      `${plural(p.interns, 'intern')} · ${plural(p.partners, 'partner')}`,
    ]),
  )

  // Placements per term (five terms, oldest first) and the one-line takeaway.
  const trend = page.getByRole('region', { name: 'Placements per term' })
  await expectChartTable(
    trend,
    data.placements_trend.map((t) => [t.label, String(t.placements)]),
  )
  const first = data.placements_trend[0]!
  const last = data.placements_trend[data.placements_trend.length - 1]!
  const change = Math.round(((last.placements - first.placements) / first.placements) * 100)
  const takeaway =
    first.placements === 0
      ? `${plural(last.placements, 'placement')} in ${last.label}.`
      : change === 0
        ? `Level with ${first.label}.`
        : `${change > 0 ? 'Up' : 'Down'} ${Math.abs(change)}% from ${first.label}.`
  await expect(trend.getByText(takeaway, { exact: true })).toBeVisible()

  // Progress of active interns.
  await expectChartTable(
    page.getByRole('region', { name: 'Progress of active interns' }),
    data.hours_distribution.map((b) => [b.bucket, String(b.interns)]),
  )

  // Final ratings by criterion; the subtitle names the lowest.
  const { evaluation } = data
  const criteria = page.getByRole('region', { name: 'Average final rating by criterion' })
  await expect(criteria).toContainText(
    evaluation.lowest_criterion
      ? `Lowest: ${evaluation.lowest_criterion.label} (${evaluation.evaluated} evaluated)`
      : 'Industry Partner ratings, 1–5',
  )
  await expectChartTable(
    criteria,
    evaluation.criteria
      .filter((c) => c.average !== null)
      .map((c) => [c.label, c.average!.toFixed(2)]),
  )

  // Admin: coordinator workload. Coordinator: top host partners.
  const workload = page.getByRole('region', { name: 'Coordinator workload' })
  const topPartners = page.getByRole('region', { name: 'Top host partners' })
  if (data.workload) {
    await expect(topPartners).toHaveCount(0)
    await expectRows(
      workload.locator('tbody tr'),
      data.workload.map((w) => [
        w.program.code,
        w.coordinator ?? '—',
        String(w.interns),
        String(w.partners_used),
        LOAD[w.load],
      ]),
    )
  } else {
    await expect(workload).toHaveCount(0)
    if (data.top_partners.length === 0) {
      await expect(topPartners.getByText('No placements in this term.')).toBeVisible()
    } else {
      const rows = topPartners.locator('tbody tr')
      await expect(rows).toHaveCount(data.top_partners.length)
      for (const [i, p] of data.top_partners.entries()) {
        await expect(rows.nth(i).locator('th span')).toHaveText([p.company, p.city])
        await expect(rows.nth(i).locator('td')).toHaveText([
          String(p.interns),
          num(p.avg_final_rating),
        ])
      }
    }
  }

  // Skills gap: the eight largest gaps, positive ones as "+n".
  await expectRows(
    page.getByRole('region', { name: 'Skills gap' }).locator('tbody tr'),
    data.skills_gap
      .slice(0, 8)
      .map((s) => [
        `${s.skill} ${s.program}`,
        String(s.partners_need),
        String(s.students_have),
        s.gap > 0 ? `+${s.gap}` : String(s.gap),
      ]),
  )

  // Algorithm comparison and its note.
  const comparison = data.algorithm_comparison
  const algorithms = page.getByRole('region', { name: 'Recommendation algorithm comparison' })
  await expectRows(
    algorithms.locator('tbody tr'),
    comparison.algorithms.map((a) => [
      a.label,
      String(a.placements_using),
      pct(a.top1_agreement),
      pct(a.top3_agreement),
      num(a.mean_rank_of_chosen),
      `${num(a.avg_feedback_rating)} (${a.feedback_n})`,
    ]),
  )
  await expect(algorithms).toContainText(
    `Based on ${plural(comparison.total_with_rank_data, 'placement')} with recommendation data; ` +
      `${plural(comparison.manual_placements, 'manual placement')} excluded.`,
  )
}

test.beforeEach(() => clearCache())

test('the admin’s analytics show exactly what the server computed', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')
  const data = await open(admin, '/admin/analytics')

  // All programs, all provinces, the current term.
  expect(data.scope.program_id).toBeNull()
  expect(data.scope.province).toBeNull()
  await expect(admin.getByLabel('Term', { exact: true })).toHaveValue(data.scope.term.key)
  await expect(admin.getByLabel('Program', { exact: true })).toHaveValue('')
  await expect(admin.getByLabel('Province', { exact: true })).toHaveValue('')
  await expect(admin.getByRole('button', { name: 'Reset' })).toBeDisabled()

  // Every program has a workload row; the demo data has placements to show.
  expect(data.workload).not.toBeNull()
  expect(data.kpis.placements).toBeGreaterThan(0)
  await expectPageShows(admin, data)

  // The admin can also download the partner directory.
  await expect(
    admin.getByRole('button', { name: 'Download Partner directory as CSV' }),
  ).toBeVisible()
})

test('the term, program and province filters reload the figures; Reset clears them', async ({
  signedInAs,
}) => {
  const admin = await signedInAs('admin')
  const all = await open(admin, '/admin/analytics')

  // Program: BSEdEng only. The workload table narrows to that program.
  const program = admin.getByLabel('Program', { exact: true })
  let next = nextOverview(admin, (p) => p.has('program_id'))
  await program.selectOption({ label: 'BSEDENG' })
  const programId = await program.inputValue()
  let { data, params } = await next
  expect(params.get('program_id')).toBe(programId)
  expect(data.scope.program_id).toBe(Number(programId))
  expect(data.workload?.map((w) => w.program.code)).toEqual(['BSEDENG'])
  await expect(admin.getByRole('button', { name: 'Reset' })).toBeEnabled()
  await expectPageShows(admin, data)

  // Province: one where the demo data has interns, on top of the program.
  const province = all.by_province.find((p) => p.interns > 0)!.province
  next = nextOverview(admin, (p) => p.has('province'))
  await admin.getByLabel('Province', { exact: true }).selectOption(province)
  ;({ data, params } = await next)
  expect(params.get('province')).toBe(province)
  expect(params.get('program_id')).toBe(programId)
  expect(data.scope.province).toBe(province)
  await expectPageShows(admin, data)

  // Term: the one before the current term. The trend then ends at that term.
  const term = admin.getByLabel('Term', { exact: true })
  const keys = await term
    .locator('option')
    .evaluateAll((options) => options.map((o) => (o as unknown as { value: string }).value))
  const previous = keys[keys.indexOf(all.scope.term.key) + 1]!
  next = nextOverview(admin, (p) => p.has('term'))
  await term.selectOption(previous)
  ;({ data, params } = await next)
  expect(params.get('term')).toBe(previous)
  expect(data.scope.term.key).toBe(previous)
  expect(data.placements_trend.at(-1)?.key).toBe(previous)
  await expectPageShows(admin, data)

  // Reset: no filters sent, back to the first figures.
  next = nextOverview(admin, (p) => p.size === 0)
  await admin.getByRole('button', { name: 'Reset' }).click()
  ;({ data } = await next)
  await expect(term).toHaveValue(all.scope.term.key)
  await expect(program).toHaveValue('')
  await expect(admin.getByLabel('Province', { exact: true })).toHaveValue('')
  await expect(admin.getByRole('button', { name: 'Reset' })).toBeDisabled()
  expect(data.kpis).toEqual(all.kpis)
  await expectPageShows(admin, data)
})

test('a coordinator sees only their program, with the same figures as the admin filtered to it', async ({
  signedInAs,
}) => {
  const coordinator = await signedInAs('coordinator')
  const mine = await open(coordinator, '/coordinator/analytics')

  // No program filter, no workload, no partner directory: top host partners instead.
  await expect(coordinator.getByLabel('Program', { exact: true })).toHaveCount(0)
  expect(mine.workload).toBeNull()
  expect(mine.scope.program_id).not.toBeNull()
  await expect(
    coordinator.getByRole('button', { name: 'Download Partner directory as CSV' }),
  ).toHaveCount(0)
  await expect(
    coordinator.getByRole('button', { name: 'Download Deployment masterlist as CSV' }),
  ).toBeVisible()
  expect(mine.skills_gap.every((s) => s.program === 'BSEDENG')).toBe(true)
  await expectPageShows(coordinator, mine)

  // The admin, filtered to BSEdEng, gets the same figures.
  const admin = await signedInAs('admin')
  await open(admin, '/admin/analytics')
  const next = nextOverview(admin, (p) => p.has('program_id'))
  await admin.getByLabel('Program', { exact: true }).selectOption({ label: 'BSEDENG' })
  const { data: admins } = await next
  expect(admins.scope.program_id).toBe(mine.scope.program_id)
  const { workload: _workload, ...adminRest } = admins
  const { workload: _none, ...coordinatorRest } = mine
  expect(coordinatorRest).toEqual(adminRest)
})

test('analytics follow the data once the five-minute cache runs out', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')
  const coordinator = await signedInAs('coordinator')
  const before = await open(admin, '/admin/analytics')
  const coordinatorBefore = await open(coordinator, '/coordinator/analytics')

  setDeploymentStatus(WITHDRAWN_STUDENT, 'active', 'withdrawn')
  try {
    // Within five minutes the cached figures are served unchanged.
    let reloaded = nextOverview(admin)
    await admin.reload()
    expect((await reloaded).data.kpis).toEqual(before.kpis)

    // Once the cache is gone: one placement fewer for the admin and for the BSEdEng coordinator.
    clearCache()
    reloaded = nextOverview(admin)
    await admin.reload()
    const after = (await reloaded).data
    expect(after.kpis.placements).toBe(before.kpis.placements - 1)
    expect(after.kpis.placement_rate.numerator).toBe(before.kpis.placement_rate.numerator - 1)
    expect(after.kpis.placement_rate.denominator).toBe(before.kpis.placement_rate.denominator)
    expect(after.kpis.partner_utilization.filled).toBe(before.kpis.partner_utilization.filled - 1)
    await expectPageShows(admin, after)

    reloaded = nextOverview(coordinator)
    await coordinator.reload()
    const coordinatorAfter = (await reloaded).data
    expect(coordinatorAfter.kpis.placements).toBe(coordinatorBefore.kpis.placements - 1)
    await expectPageShows(coordinator, coordinatorAfter)
  } finally {
    setDeploymentStatus(WITHDRAWN_STUDENT, 'withdrawn', 'active')
    clearCache()
  }
})
