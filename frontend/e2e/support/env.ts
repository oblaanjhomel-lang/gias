import { existsSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

/** The Laravel app, relative to this file. */
export const BACKEND_DIR = fileURLToPath(new URL('../../../backend/', import.meta.url))

/** Minimal KEY=value reader for Laravel .env files (no interpolation). */
function readDotenv(file: string): Record<string, string> {
  const values: Record<string, string> = {}
  for (const line of readFileSync(file, 'utf8').split(/\r?\n/)) {
    const match = /^([A-Z0-9_]+)=(.*)$/.exec(line.trim())
    if (match) values[match[1]!] = match[2]!.replace(/^"(.*)"$/, '$1')
  }
  return values
}

/**
 * backend/.env.e2e, after checking it is safe to wipe its database. Laravel silently falls back
 * to backend/.env when .env.e2e is missing, so without this check an e2e run could
 * migrate:fresh the dev database.
 */
export function e2eEnv(): Record<string, string> {
  const e2eFile = `${BACKEND_DIR}.env.e2e`
  if (!existsSync(e2eFile)) {
    throw new Error(
      'backend/.env.e2e is missing. Copy backend/.env.e2e.example and follow its header.',
    )
  }

  const e2e = readDotenv(e2eFile)
  const devFile = `${BACKEND_DIR}.env`
  const devDatabase = existsSync(devFile) ? readDotenv(devFile).DB_DATABASE : undefined

  if (e2e.APP_ENV !== 'e2e') {
    throw new Error('backend/.env.e2e must set APP_ENV=e2e.')
  }
  if (!e2e.DB_DATABASE || e2e.DB_DATABASE === devDatabase) {
    throw new Error(
      `backend/.env.e2e must use its own database (DB_DATABASE is "${e2e.DB_DATABASE ?? ''}"); the e2e run wipes it.`,
    )
  }

  // The assistant must only ever reach the local stub, never the real Claude API.
  const anthropic = URL.parse(e2e.ANTHROPIC_BASE_URL ?? '')
  if (!anthropic || !['localhost', '127.0.0.1'].includes(anthropic.hostname)) {
    throw new Error(
      'backend/.env.e2e must set ANTHROPIC_BASE_URL to the local stub (http://127.0.0.1:8002).',
    )
  }

  return e2e
}
