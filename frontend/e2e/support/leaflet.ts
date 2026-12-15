import type { Locator, Page } from '@playwright/test'

export const MAP = 'Map of Industry Partners in the Davao Region'

/** Drags a Leaflet marker by (dx, dy) pixels with the mouse. */
export async function drag(page: Page, marker: Locator, dx: number, dy: number): Promise<void> {
  const box = await marker.boundingBox()
  if (!box) throw new Error('marker is not visible')
  const x = box.x + box.width / 2
  const y = box.y + box.height / 2
  await page.mouse.move(x, y)
  await page.mouse.down()
  await page.mouse.move(x + dx, y + dy, { steps: 10 })
  await page.mouse.up()
}

export async function centre(marker: Locator): Promise<{ x: number; y: number }> {
  const box = await marker.boundingBox()
  if (!box) throw new Error('marker is not visible')
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 }
}

/** Pixels between a marker's centre and a point (Leaflet positions to sub-pixels). */
export async function distance(marker: Locator, to: { x: number; y: number }): Promise<number> {
  const at = await centre(marker)
  return Math.hypot(at.x - to.x, at.y - to.y)
}
