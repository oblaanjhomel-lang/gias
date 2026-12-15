import { defineConfig, devices } from '@playwright/test'
import { e2eEnv } from './e2e/support/env'

/**
 * End-to-end tests: the real Vue app (5174) against the real Laravel API (8001) on its own
 * database (backend/.env.e2e, wiped and reseeded every run). The dev servers on 5173 / 8000
 * can keep running.
 *
 *   npm run test:e2e          headless
 *   npm run test:e2e -- --ui  interactive
 */
e2eEnv() // stop before starting anything if .env.e2e is missing or points at the dev database

export default defineConfig({
  testDir: './e2e',
  globalSetup: './e2e/global-setup.ts',
  // One shared database: tests run one at a time.
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  // `php artisan serve` is slow on a cold first request (e.g. compiling mail views).
  expect: { timeout: 10_000 },

  use: {
    baseURL: 'http://localhost:5174',
    // Same zone as the server (Asia/Manila), so "today" agrees.
    timezoneId: 'Asia/Manila',
    locale: 'en-PH',
    // The PWA service worker would serve navigations from its cache; tests talk to the network.
    serviceWorkers: 'block',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },

  projects: [
    { name: 'setup', testMatch: /.*\.setup\.ts/ },
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        // Photo check-in: a stand-in camera, allowed without a prompt (the face itself is
        // faked in the page, see e2e/photo-check-in.spec.ts).
        launchOptions: {
          args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
        },
      },
      dependencies: ['setup'],
    },
  ],

  webServer: [
    {
      command: 'php artisan serve --host=localhost --port=8001',
      cwd: '../backend',
      env: { APP_ENV: 'e2e' },
      url: 'http://localhost:8001/up',
      reuseExistingServer: false,
      timeout: 60_000,
    },
    {
      // Stand-in for the Claude API (backend/.env.e2e ANTHROPIC_BASE_URL).
      command: 'node e2e/support/anthropic-stub.ts',
      url: 'http://127.0.0.1:8002/health',
      reuseExistingServer: false,
      timeout: 30_000,
    },
    {
      command: 'npx vite --port 5174 --strictPort',
      env: { VITE_API_URL: 'http://localhost:8001' },
      url: 'http://localhost:5174',
      reuseExistingServer: false,
      timeout: 60_000,
    },
  ],
})
