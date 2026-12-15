import type { Page } from '@playwright/test'

export interface StudentRegistration {
  name: string
  email: string
  password: string
  studentNumber: string
  /** The program option's label, e.g. "BSIT — Bachelor of Science in Information Technology". */
  program: string
}

/** Opens /register/student and fills in every field (a 4th-year student in Tagum City). */
export async function fillStudentRegistration(
  page: Page,
  student: StudentRegistration,
): Promise<void> {
  await page.goto('/register/student')
  await page.getByLabel('Full name').fill(student.name)
  await page.getByLabel('Email').fill(student.email)
  await page.getByLabel('Password', { exact: true }).fill(student.password)
  await page.getByLabel('Confirm password').fill(student.password)
  await page.getByLabel('Student number').fill(student.studentNumber)
  await page.getByLabel('Program').selectOption({ label: student.program })
  await page.getByLabel('Year level').selectOption({ label: '4th year' })
  await page.getByLabel('Street / barangay').fill('Purok 3, Barangay Apokon')
  await page.getByLabel('City or municipality').fill('Tagum City')
  await page.getByLabel('Province').selectOption('Davao del Norte')
  await page.getByLabel('Contact number').fill('09171234567')
}
