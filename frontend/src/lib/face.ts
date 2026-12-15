/**
 * Face reading for photo check-in, in the browser (@vladmandic/human). The library (~2 MB) and
 * its models (~10 MB, served from /models/human/, see vite.config.ts) load only when a camera
 * step opens. Only the selfie and the face template (1024 numbers) leave the phone.
 */
import type { FaceCapture } from '@/types/face'

/** Length of the face template (backend config gias.face.embedding_length). */
export const EMBEDDING_LENGTH = 1024

/** One look at a frame: is it a usable selfie, and if not, what should the user do? */
export interface FaceReading {
  ok: boolean
  /** Shown to the user while `ok` is false. */
  hint: string | null
  /** Present when `ok`. */
  embedding?: number[]
  /** Head turn and eye opening of the one face in view (for the liveness prompt), else null. */
  pose: FacePose | null
}

/**
 * turn: depth difference of the outer eye corners over their width; negative = turned to the
 * person's own left, positive = to their right, about 0 = straight (Human's "facing" gesture).
 * eyesOpen: the more closed eye's lid gap over the eye height; under ~0.2 = closed.
 */
export interface FacePose {
  turn: number
  eyesOpen: number
}

export interface FaceEngine {
  read(input: HTMLVideoElement | HTMLCanvasElement): Promise<FaceReading>
}

// Quality gates for an enrolment selfie.
const MIN_SCORE = 0.7
/** Face width as a share of the frame width. */
const MIN_FACE_SHARE = 0.25
const MAX_FACE_SHARE = 0.85
/** Radians (~17°). */
const MAX_TURN = 0.3

let engine: Promise<FaceEngine> | null = null

/** Loads once per page; later calls reuse it. */
export function loadFaceEngine(): Promise<FaceEngine> {
  engine ??= createEngine().catch((e: unknown) => {
    engine = null // allow a retry
    throw e
  })
  return engine
}

async function createEngine(): Promise<FaceEngine> {
  // End-to-end tests only (dev server): a camera stand-in can't show a real face.
  if (import.meta.env.DEV && window.__GIAS_FAKE_FACE__) return fakeEngine()

  const { Human } = await import('@vladmandic/human')
  const human = new Human({
    modelBasePath: '/models/human/',
    backend: 'webgl',
    debug: false,
    cacheSensitivity: 0,
    filter: { enabled: true },
    face: {
      enabled: true,
      detector: { rotation: true, maxDetected: 2, minConfidence: 0.5 },
      mesh: { enabled: true },
      iris: { enabled: false },
      description: { enabled: true },
      emotion: { enabled: false },
      antispoof: { enabled: false },
      liveness: { enabled: false },
    },
    body: { enabled: false },
    hand: { enabled: false },
    object: { enabled: false },
    gesture: { enabled: false },
    segmentation: { enabled: false },
  })
  await human.load()
  await human.warmup()

  return {
    async read(input) {
      const width = input instanceof HTMLVideoElement ? input.videoWidth : input.width
      const { face: faces } = await human.detect(input)
      return { ...judge(faces, width), pose: faces.length === 1 ? poseOf(faces[0]!) : null }
    },
  }
}

interface DetectedFace {
  score: number
  box: [number, number, number, number]
  embedding?: number[]
  rotation?: { angle: { yaw: number; pitch: number } } | null
  mesh?: (number | undefined)[][]
}

/** From the face mesh, with the landmarks Human's own gesture module uses. */
function poseOf(face: DetectedFace): FacePose | null {
  const m = face.mesh
  if (!m || m.length < 468) return null
  const p = (i: number) => m[i]!
  const width = Math.abs(p(33)[0]! - p(263)[0]!)
  if (width === 0) return null
  const turn = ((p(33)[2] ?? 0) - (p(263)[2] ?? 0)) / width
  const openLeft = Math.abs(p(374)[1]! - p(386)[1]!) / Math.abs(p(443)[1]! - p(450)[1]!)
  const openRight = Math.abs(p(145)[1]! - p(159)[1]!) / Math.abs(p(223)[1]! - p(230)[1]!)
  return { turn, eyesOpen: Math.min(openLeft, openRight) }
}

type Judgement = Omit<FaceReading, 'pose'>

function judge(faces: DetectedFace[], frameWidth: number): Judgement {
  if (faces.length === 0) return { ok: false, hint: 'No face found. Look at the camera.' }
  if (faces.length > 1) return { ok: false, hint: 'Only your face should be in the picture.' }

  const face = faces[0]!
  const [x, , w] = face.box
  const share = w / frameWidth
  const centre = (x + w / 2) / frameWidth

  if (face.score < MIN_SCORE) return { ok: false, hint: 'Find better light and hold still.' }
  if (share < MIN_FACE_SHARE) return { ok: false, hint: 'Move closer to the camera.' }
  if (share > MAX_FACE_SHARE) return { ok: false, hint: 'Move back a little.' }
  if (centre < 0.3 || centre > 0.7) return { ok: false, hint: 'Center your face in the oval.' }

  const angle = face.rotation?.angle
  if (angle && (Math.abs(angle.yaw) > MAX_TURN || Math.abs(angle.pitch) > MAX_TURN)) {
    return { ok: false, hint: 'Look straight at the camera.' }
  }

  if (face.embedding?.length !== EMBEDDING_LENGTH) {
    return { ok: false, hint: 'Hold still for a moment.' }
  }

  return { ok: true, hint: null, embedding: [...face.embedding] }
}

// Liveness

export type LivenessPrompt = 'blink' | 'turn_left' | 'turn_right'

export const LIVENESS_INSTRUCTIONS: Record<LivenessPrompt, string> = {
  blink: 'Close both eyes for a second, then open them.',
  turn_left: 'Turn your head to your left, then look back at the camera.',
  turn_right: 'Turn your head to your right, then look back at the camera.',
}

/** Seconds to do the prompt once it is shown. */
export const LIVENESS_SECONDS = 10

const EYES_CLOSED = 0.2
const EYES_OPEN = 0.3
const TURNED = 0.35

/**
 * Watches the poses of successive frames for the prompted action: eyes closed then open again,
 * or a clear head turn the asked way. Feed it every reading; it reports true once done.
 */
export function livenessTracker(prompt: LivenessPrompt): (pose: FacePose | null) => boolean {
  let closed = false
  let done = false
  return (pose) => {
    if (done || !pose) return done
    if (prompt === 'blink') {
      if (pose.eyesOpen < EYES_CLOSED) closed = true
      else if (closed && pose.eyesOpen > EYES_OPEN) done = true
    } else {
      done = prompt === 'turn_left' ? pose.turn < -TURNED : pose.turn > TURNED
    }
    return done
  }
}

/**
 * E2E stand-in. The test sets `window.__GIAS_FAKE_FACE__ = { hint: null }` (a good face) or a
 * hint to show; the template is always the same. Unless `live` is false, after about a second the
 * poses cycle through a blink and both head turns, so any liveness prompt is done.
 */
const FAKE_POSES: FacePose[] = [
  { turn: 0, eyesOpen: 0.4 },
  { turn: 0, eyesOpen: 0.05 },
  { turn: 0, eyesOpen: 0.4 },
  { turn: -0.6, eyesOpen: 0.4 },
  { turn: 0.6, eyesOpen: 0.4 },
]

function fakeEngine(): FaceEngine {
  let frame = 0
  return {
    async read() {
      const fake = window.__GIAS_FAKE_FACE__
      const hint = fake?.hint ?? null
      // Like a real camera: ~10 frames a second, and a second before the person acts.
      await new Promise((resolve) => setTimeout(resolve, 100))
      frame++
      const acting = fake?.live !== false && frame > 10
      const pose = acting ? FAKE_POSES[frame % FAKE_POSES.length]! : FAKE_POSES[0]!
      if (hint) return { ok: false, hint, pose: null }
      return {
        ok: true,
        hint: null,
        pose,
        embedding: Array.from(
          { length: EMBEDDING_LENGTH },
          (_, i) => Math.round(Math.sin(i) * 1e4) / 1e5,
        ),
      }
    },
  }
}

declare global {
  interface Window {
    /** E2E only (dev server). */
    __GIAS_FAKE_FACE__?: { hint: string | null; live?: boolean }
  }
}

// Camera

/** A front camera stream, or an error message for the user. */
export async function openFrontCamera(): Promise<MediaStream> {
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    throw new Error('The camera needs a secure (https) connection.')
  }

  try {
    return await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 960 } },
      audio: false,
    })
  } catch (e) {
    const name = e instanceof DOMException ? e.name : ''
    if (name === 'NotAllowedError') {
      throw new Error('Camera access is blocked. Allow the camera for this site, then try again.')
    }
    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
      throw new Error('No front camera was found on this device.')
    }
    throw new Error('The camera could not be started. Close other apps using it and try again.')
  }
}

/** Longest side of the stored selfie, in pixels. */
const PHOTO_MAX_SIDE = 960

/**
 * Freezes the current video frame as a JPEG and reads the face again from that exact frame, so
 * the template matches the photo. Resolves null when the frame isn't usable (with the hint).
 */
export async function captureSelfie(
  video: HTMLVideoElement,
  face: FaceEngine,
): Promise<{ capture: FaceCapture; previewUrl: string } | { hint: string }> {
  const scale = Math.min(1, PHOTO_MAX_SIDE / Math.max(video.videoWidth, video.videoHeight))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(video.videoWidth * scale)
  canvas.height = Math.round(video.videoHeight * scale)
  canvas.getContext('2d')!.drawImage(video, 0, 0, canvas.width, canvas.height)

  const reading = await face.read(canvas)
  if (!reading.ok || !reading.embedding) return { hint: reading.hint ?? 'Try again.' }

  const photo = await new Promise<Blob>((resolve, reject) =>
    canvas.toBlob(
      (blob) => (blob ? resolve(blob) : reject(new Error('No photo'))),
      'image/jpeg',
      0.85,
    ),
  )

  return {
    capture: { photo, embedding: reading.embedding },
    previewUrl: URL.createObjectURL(photo),
  }
}
