import { execFileSync } from 'node:child_process'
import { BACKEND_DIR, e2eEnv } from './support/env'

/**
 * Fresh e2e database before every run: migrations, programs / skills / admin, then the demo
 * data (coordinators, partners, students, deployments, DTRs).
 */
export default function globalSetup(): void {
  e2eEnv() // refuses to continue unless backend/.env.e2e points at its own database

  const artisan = (...args: string[]) =>
    execFileSync('php', ['artisan', ...args, '--force', '--no-interaction'], {
      cwd: BACKEND_DIR,
      env: { ...process.env, APP_ENV: 'e2e' },
      stdio: 'inherit',
    })

  artisan('migrate:fresh', '--seed')
  artisan('db:seed', '--class=DemoSeeder')
}
