import { readFile } from 'node:fs/promises'
import type { Locator, Page } from '@playwright/test'
import { expect, test } from './support/fixtures'

/** Clicks a download button and returns the saved file's name and bytes. */
async function download(page: Page, button: Locator): Promise<{ name: string; body: Buffer }> {
  const [file] = await Promise.all([page.waitForEvent('download'), button.click()])
  const path = await file.path()
  return { name: file.suggestedFilename(), body: await readFile(path) }
}

function expectPdf({ name, body }: { name: string; body: Buffer }, filename: RegExp): void {
  expect(name).toMatch(filename)
  expect(body.subarray(0, 5).toString('latin1')).toBe('%PDF-')
  expect(body.length).toBeGreaterThan(1000)
}

/** Parses a GIAS CSV (UTF-8 with BOM, header row first) into header and data rows. */
function csvRows({ body }: { body: Buffer }): { header: string[]; rows: string[][] } {
  const text = body.toString('utf8').replace(/^﻿/, '')
  const lines = text.split(/\r?\n/).filter((line) => line !== '')
  // One cell per match: a quoted cell (may hold commas and "") or a plain one. Rows with a
  // line break inside a quoted cell aren't expected in these exports.
  const parse = (line: string) =>
    (line.match(/("([^"]|"")*"|[^,]*)(,|$)/g) ?? [])
      .map((cell) => cell.replace(/,$/, ''))
      .map((cell) => cell.replace(/^"(.*)"$/, '$1').replace(/""/g, '"'))
      .slice(0, -1)
  const [header = [], ...rows] = lines.map(parse)
  return { header, rows }
}

test('admin downloads every report and export', async ({ signedInAs }) => {
  const admin = await signedInAs('admin')

  // Analytics: four reports, each as PDF and CSV.
  await admin.goto('/admin/analytics')
  const reports = [
    { label: 'Deployment masterlist', type: 'deployments', firstColumn: 'student' },
    { label: 'Partner directory', type: 'partners', firstColumn: 'company' },
    { label: 'Program summary', type: 'programs', firstColumn: 'program' },
    { label: 'Algorithm comparison', type: 'algorithms', firstColumn: 'algorithm' },
  ]
  for (const report of reports) {
    const pdf = await download(
      admin,
      admin.getByRole('button', { name: `Download ${report.label} as PDF` }),
    )
    expectPdf(pdf, new RegExp(`^gias-${report.type}-.+\\.pdf$`))

    const csv = await download(
      admin,
      admin.getByRole('button', { name: `Download ${report.label} as CSV` }),
    )
    expect(csv.name).toMatch(new RegExp(`^gias-${report.type}-.+\\.csv$`))
    const { header, rows } = csvRows(csv)
    expect(header[0]).toBe(report.firstColumn)
    expect(rows.length).toBeGreaterThan(0)
  }

  // Matching settings: placements and recommendation feedback.
  await admin.goto('/admin/skills')
  const placements = csvRows(
    await download(admin, admin.getByRole('button', { name: 'Placements CSV' })),
  )
  expect(placements.header).toEqual([
    'student',
    'program',
    'partner',
    'algorithm_used',
    'rank_cos',
    'rank_wsm',
    'rank_fuzzy',
    'date',
    'status',
  ])
  expect(placements.rows.length).toBeGreaterThan(0)

  const feedback = await download(admin, admin.getByRole('button', { name: 'Feedback CSV' }))
  expect(feedback.name).toMatch(/^gias-recommendation-feedback-\d{8}\.csv$/)
  expect(csvRows(feedback).header).toEqual([
    'student',
    'program',
    'algorithm',
    'rating',
    'comment',
    'rated_by',
    'date',
  ])

  // Evaluations: the CSV for the selected type.
  await admin.goto('/admin/evaluations')
  const evaluations = await download(admin, admin.getByRole('button', { name: 'Export CSV' }))
  expect(evaluations.name).toMatch(/^gias-evaluations-final-\d{8}\.csv$/)
  const evaluationRows = csvRows(evaluations)
  expect(evaluationRows.header.slice(0, 5)).toEqual([
    'student',
    'student_number',
    'program',
    'partner',
    'type',
  ])
  expect(evaluationRows.rows.every((row) => row[4] === 'final')).toBe(true)
})

test('a coordinator’s report only covers their own program', async ({ signedInAs }) => {
  const coordinator = await signedInAs('coordinator')
  await coordinator.goto('/coordinator/analytics')
  const { header, rows } = csvRows(
    await download(
      coordinator,
      coordinator.getByRole('button', { name: 'Download Deployment masterlist as CSV' }),
    ),
  )
  const program = header.indexOf('program')
  expect(rows.length).toBeGreaterThan(0)
  expect(rows.every((row) => row[program] === 'BSEDENG')).toBe(true)
})

test('the student, partner and coordinator download the Daily Time Record PDF', async ({
  signedInAs,
}) => {
  // Harold Dela Cruz (student08), placed at partner02, in the coordinator's program.
  const studentFile = /^dtr-DEMO-2026-0008-\d{4}-\d{2}\.pdf$/

  const student = await signedInAs('student')
  // Hold the week back and open Month before it arrives: the default month must not need it.
  let releaseWeek = () => {}
  const weekHeld = new Promise<void>((resolve) => (releaseWeek = resolve))
  await student.route(/\/api\/student\/dtr\?week=/, async (route) => {
    await weekHeld
    await route.continue()
  })
  await student.goto('/student/deployment?tab=dtr')
  await student
    .getByRole('group', { name: 'DTR view' })
    .getByRole('button', { name: 'Month' })
    .click()
  releaseWeek()
  expectPdf(
    await download(student, student.getByRole('button', { name: 'Download DTR (PDF)' })),
    studentFile,
  )

  const coordinator = await signedInAs('coordinator')
  await coordinator.goto('/coordinator/monitoring')
  await coordinator.getByLabel('Search interns').fill('DEMO-2026-0008')
  await expect(coordinator.getByText(/Showing 1 of \d+ in your scope/)).toBeVisible()
  await coordinator.getByRole('button', { name: 'Open Harold Dela Cruz’s deployment' }).click()
  const panel = coordinator.getByRole('dialog')
  await panel.getByRole('tab', { name: 'DTR' }).click()
  expectPdf(
    await download(coordinator, panel.getByRole('button', { name: 'Download DTR (PDF)' })),
    studentFile,
  )

  // The partner downloads it from a countersigned weekly report.
  const partner = await signedInAs('partner')
  await partner.goto('/partner/interns')
  await partner.getByRole('tab', { name: 'Signed' }).click()
  await partner
    .getByRole('button', { name: /^View week \d+ from / })
    .first()
    .click()
  const report = partner.getByRole('dialog')
  expectPdf(
    await download(partner, report.getByRole('button', { name: /^Download DTR \(PDF\)/ }).first()),
    // The newest signed report may be a former intern's (student numbers DEMO-ALUM-…).
    /^dtr-DEMO-(2026|ALUM)-\d{4}-\d{4}-\d{2}\.pdf$/,
  )
})
