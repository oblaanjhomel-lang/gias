import type { Page } from '@playwright/test'
import type { Account } from './support/accounts'
import { expect, test, todayLabel } from './support/fixtures'

/**
 * Photo check-in for a DTR slot, on a phone at the partner site (Mindanao Food Processing,
 * Panabo; pinned at 7.3210, 125.6640 and confirmed by the seeder). The face reader is the dev
 * stand-in (src/lib/face.ts): same template as at enrolment, and it does any liveness prompt
 * unless \`live\` is false.
 */
const PHONE_UA =
  'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36'
/** About 25 m from the pin. */
const AT_SITE = { latitude: 7.3212, longitude: 125.6641, accuracy: 10 }
/** About 2 km away. */
const AWAY = { latitude: 7.339, longitude: 125.664, accuracy: 10 }

async function fakeFace(page: Page, face: { hint: string | null; live?: boolean }): Promise<void> {
  const script = `window.__GIAS_FAKE_FACE__ = ${JSON.stringify(face)}`
  await page.addInitScript({ content: script })
  await page.evaluate(script).catch(() => {}) // also on the page already open
}

/** The student on their phone, at `position`, with an approved selfie (approved by the admin). */
async function readyPhone(
  signedInAs: (account: Account, options?: object) => Promise<Page>,
  account: Account,
  name: string,
  position: typeof AT_SITE,
): Promise<Page> {
  const phone = await signedInAs(account, {
    userAgent: PHONE_UA,
    geolocation: position,
    permissions: ['geolocation'],
  })
  const admin = await signedInAs('admin')
  await fakeFace(phone, { hint: null })

  await phone.goto('/student/photo-check-in')
  await phone.getByRole('button', { name: 'Set up photo check-in' }).click()
  await phone.getByRole('checkbox', { name: /I agree to GIAS collecting/ }).check()
  await phone.getByRole('button', { name: 'Continue to camera' }).click()
  await phone.getByRole('button', { name: 'Take selfie' }).click()
  await phone.getByRole('button', { name: 'Send to my coordinator' }).click()
  await expect(phone.getByTestId('pending-selfie')).toBeVisible()

  await admin.goto('/admin/approvals')
  const item = admin
    .getByRole('region', { name: /Photo check-in selfies/ })
    .getByRole('listitem', { name: `Selfie of ${name}` })
  await item.getByRole('button', { name: `Approve selfie of ${name}` }).click()
  await expect(item.getByText('✓ Approved')).toBeVisible()
  await admin.close()

  await phone.reload()
  return phone
}

test('a student checks in at the partner site with a selfie and a liveness prompt', async ({
  signedInAs,
}) => {
  test.slow() // waits out one 10-second liveness prompt

  const phone = await readyPhone(signedInAs, 'checkInStudent', 'Andrea Santos', AT_SITE)

  // Today's slots, all empty; check in for AM in.
  const today = phone.getByTestId('check-in-today')
  await expect(today.getByTestId('check-in-slot-am_in')).toContainText('Not yet')
  await today.getByRole('button', { name: 'Check in for AM in' }).click()
  await expect(phone.getByTestId('liveness-prompt')).toHaveText(
    /Close both eyes|Turn your head to your (left|right)/,
  )
  const result = phone.getByTestId('check-in-result')
  await expect(result).toContainText(/AM in \d\d:\d\d · Verified/)
  const time = (await result.textContent())!.match(/AM in (\d\d:\d\d)/)![1]!
  await expect(today.getByTestId('check-in-slot-am_in')).toContainText(`${time} · Verified`)

  // A retry away from the site, without doing the prompt: logged and flagged, but the slot keeps
  // the first verified try.
  await phone.context().setGeolocation(AWAY)
  await fakeFace(phone, { hint: null, live: false })
  await today.getByRole('button', { name: 'Try again for AM in' }).click()
  await expect(result).toContainText('Prompt not done in time', { timeout: 15_000 })
  await expect(result).toContainText(`AM in ${time} · Verified`)
  await expect(result).toContainText('Prompt not done in time')
  await expect(result).toContainText(/Not within the partner site \(\d+ m away\)/)

  // On a computer, the same student can see today's check-ins but not check in.
  const desktop = await signedInAs('checkInStudent')
  await desktop.goto('/student/photo-check-in')
  await expect(desktop.getByText('Photo check-in works on phones only.')).toBeVisible()
  await expect(desktop.getByTestId('check-in-slot-am_in')).toContainText(`${time} · Verified`)
  await expect(desktop.getByRole('button', { name: 'Check in for AM out' })).toHaveCount(0)
})

test('the partner sees only the exceptions, with the photo of a flagged check-in', async ({
  signedInAs,
}) => {
  test.slow() // waits out one 10-second liveness prompt

  // Away from the site, without doing the prompt: the slot keeps a flagged check-in.
  const phone = await readyPhone(signedInAs, 'flaggedCheckInStudent', 'Bryan Santos', AWAY)
  await fakeFace(phone, { hint: null, live: false })
  await phone.getByRole('button', { name: 'Check in for AM in' }).click()
  const result = phone.getByTestId('check-in-result')
  await expect(result).toContainText(/AM in \d\d:\d\d · Flagged for your partner to check/, {
    timeout: 15_000,
  })
  const time = (await result.textContent())!.match(/AM in (\d\d:\d\d)/)![1]!

  // The partner's daily list shows the flagged time and its photo.
  const partner = await signedInAs('checkInPartner')
  await partner.goto('/partner/interns')
  const today = await todayLabel(partner)
  const times = partner.getByRole('list', { name: `Times on ${today} for Bryan Santos` })
  await expect(times).toContainText(`AM in${time}`)
  await expect(times).toContainText('Flagged: Prompt not done in time; Not within the partner site')
  await times.getByRole('button', { name: 'See photo' }).click()
  const photo = times.getByRole('img', { name: `AM in check-in photo of Bryan Santos, ${today}` })
  await expect(photo).toBeVisible()
  await expect
    .poll(() => photo.evaluate((img: { naturalWidth: number }) => img.naturalWidth))
    .toBeGreaterThan(0)
})
