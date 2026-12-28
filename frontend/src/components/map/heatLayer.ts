import L from 'leaflet'
import type { HeatPoint } from '@/types/map'

/** How far one partner's heat spreads, in screen pixels. */
const RADIUS = 48
/** One grid cell covers this many screen pixels; the browser smooths the scaled-up canvas. */
const CELL = 4

/** Colour stops from cooler to hotter: [position, red, green, blue, alpha 0–255]. */
const STOPS: [number, number, number, number, number][] = [
  [0, 244, 208, 111, 0],
  [0.12, 244, 208, 111, 120],
  [0.45, 232, 137, 46, 175],
  [0.75, 196, 58, 38, 200],
  [1, 122, 16, 24, 215],
]

/** The same colours for the legend in the side panel. */
export const HEAT_GRADIENT = `linear-gradient(to right, ${STOPS.slice(1)
  .map(([at, r, g, b]) => `rgb(${r} ${g} ${b}) ${Math.round(at * 100)}%`)
  .join(', ')})`

function colourAt(heat: number): [number, number, number, number] {
  const next = STOPS.findIndex(([at]) => at >= heat)
  const [toAt, ...to] = STOPS[next === -1 ? STOPS.length - 1 : next]!
  const [fromAt, ...from] = STOPS[Math.max(0, (next === -1 ? STOPS.length : next) - 1)]!
  const t = toAt === fromAt ? 1 : Math.min(1, (heat - fromAt) / (toAt - fromAt))
  return to.map((value, i) => from[i]! + (value - from[i]!) * t) as [number, number, number, number]
}

/** 1 at the partner, fading smoothly to 0 at RADIUS. */
function spread(distance: number): number {
  const t = distance / RADIUS
  return t >= 1 ? 0 : (1 - t * t) ** 2
}

/**
 * Heat map drawn on a canvas under the markers. Heat adds up where partners are close together
 * and is relative to the hottest partner on the whole map, so panning never changes a colour.
 */
export class HeatLayer extends L.Layer {
  private points: HeatPoint[] = []
  private canvas: HTMLCanvasElement | null = null

  setPoints(points: HeatPoint[]): this {
    this.points = points.filter((p) => p.weight > 0)
    this.draw()
    return this
  }

  override onAdd(map: L.Map): this {
    this.canvas = L.DomUtil.create('canvas', 'gias-heat', map.getPane('overlayPane'))
    this.canvas.setAttribute('aria-hidden', 'true')
    this.draw()
    return this
  }

  override onRemove(): this {
    this.canvas?.remove()
    this.canvas = null
    return this
  }

  override getEvents(): Record<string, L.LeafletEventHandlerFn> {
    return {
      // The old picture doesn't fit the new zoom: hide it until the map settles.
      zoomstart: () => {
        if (this.canvas) this.canvas.style.visibility = 'hidden'
      },
      moveend: () => this.draw(),
      resize: () => this.draw(),
    }
  }

  private draw(): void {
    // Leaflet's own types leave `_map` out of the public API.
    const map = (this as unknown as { _map?: L.Map })._map
    const canvas = this.canvas
    const context = canvas?.getContext('2d')
    if (!map || !canvas || !context) return

    // Cover half a screen more on every side, so dragging the map doesn't show an edge.
    const size = map.getSize()
    const origin = L.point(-size.x / 2, -size.y / 2)
    const columns = Math.max(1, Math.ceil((size.x * 2) / CELL))
    const rows = Math.max(1, Math.ceil((size.y * 2) / CELL))

    canvas.width = columns
    canvas.height = rows
    canvas.style.width = `${columns * CELL}px`
    canvas.style.height = `${rows * CELL}px`
    canvas.style.visibility = 'visible'
    L.DomUtil.setPosition(canvas, map.containerPointToLayerPoint(origin))

    const spots = this.points.map((p) => {
      const at = map.latLngToContainerPoint([p.lat, p.lng]).subtract(origin)
      return { x: at.x, y: at.y, weight: p.weight }
    })
    const hottest = Math.max(
      0,
      ...spots.map((a) =>
        spots.reduce((sum, b) => sum + b.weight * spread(Math.hypot(a.x - b.x, a.y - b.y)), 0),
      ),
    )
    if (hottest === 0) return

    const grid = new Float32Array(columns * rows)
    for (const { x, y, weight } of spots) {
      const lastRow = Math.min(rows - 1, Math.ceil((y + RADIUS) / CELL))
      const lastColumn = Math.min(columns - 1, Math.ceil((x + RADIUS) / CELL))
      for (let row = Math.max(0, Math.floor((y - RADIUS) / CELL)); row <= lastRow; row++) {
        for (let col = Math.max(0, Math.floor((x - RADIUS) / CELL)); col <= lastColumn; col++) {
          const distance = Math.hypot((col + 0.5) * CELL - x, (row + 0.5) * CELL - y)
          grid[row * columns + col]! += weight * spread(distance)
        }
      }
    }

    const image = context.createImageData(columns, rows)
    grid.forEach((heat, i) => {
      if (heat > 0) image.data.set(colourAt(Math.min(1, heat / hottest)), i * 4)
    })
    context.putImageData(image, 0, 0)
  }
}
