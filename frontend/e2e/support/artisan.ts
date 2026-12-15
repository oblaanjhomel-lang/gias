import { execFileSync } from 'node:child_process'
import { BACKEND_DIR, e2eEnv } from './env'

/**
 * Runs an artisan command against the e2e backend (APP_ENV=e2e, so backend/.env.e2e and its own
 * database) and returns what it printed.
 */
function artisan(...args: string[]): string {
  e2eEnv() // refuses to continue unless backend/.env.e2e points at its own database
  return execFileSync('php', ['artisan', ...args], {
    cwd: BACKEND_DIR,
    env: { ...process.env, APP_ENV: 'e2e' },
    stdio: 'pipe',
    encoding: 'utf8',
  })
}

/** Runs PHP against the e2e backend, for what the browser can't do (such as moving server time). */
function tinker(code: string): string {
  return artisan('tinker', '--execute', code)
}

/**
 * Moves a timed attempt's deadline to `seconds` from now on the server's clock (negative: already
 * passed). The browser's clock can be faked with page.clock; the server's can't, so this stands
 * in for server time passing.
 */
export function setAttemptDeadline(attemptId: number, seconds: number): void {
  if (!Number.isInteger(attemptId) || !Number.isInteger(seconds)) {
    throw new Error('attemptId and seconds must be integers')
  }
  tinker(
    `App\\Models\\AssessmentAttempt::whereKey(${attemptId})->update(['expires_at' => now()->addSeconds(${seconds})]);`,
  )
}

/** Empties the e2e cache, e.g. analytics, which the server keeps for five minutes. */
export function clearCache(): void {
  artisan('cache:clear')
}

type DeploymentStatus = 'active' | 'withdrawn'

/**
 * Switches the student's one deployment with status `from` to `to`, straight in the database
 * (no notifications or history). For tests that need the data to change under a page.
 */
export function setDeploymentStatus(
  studentEmail: string,
  from: DeploymentStatus,
  to: DeploymentStatus,
): void {
  if (!/^[\w.@-]+$/.test(studentEmail)) throw new Error(`Unexpected email: ${studentEmail}`)
  const output = tinker(
    `echo 'updated:'.App\\Models\\Deployment::whereHas('student.user', fn ($q) => $q->where('email', '${studentEmail}'))` +
      `->where('status', '${from}')->update(['status' => '${to}']);`,
  )
  if (!output.includes('updated:1')) {
    throw new Error(`Expected one ${from} deployment for ${studentEmail}, got: ${output.trim()}`)
  }
}
