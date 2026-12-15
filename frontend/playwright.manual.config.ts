import { defineConfig } from '@playwright/test'
import base from './playwright.config'

/**
 * Screenshots for the user manuals (docs/manual), taken from the e2e servers and demo data:
 *
 *   npm run manual:screenshots
 *
 * Same servers, database reseed and sign-ins as the e2e tests; only the capture script runs.
 */
export default defineConfig({
  ...base,
  reporter: [['list']],
  // One long walk through every role.
  timeout: 900_000,
  use: {
    ...base.use,
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1.5,
    // Fail a step that can't happen instead of waiting out the whole run.
    actionTimeout: 20_000,
    trace: 'off',
    screenshot: 'off',
  },
  projects: [
    { name: 'setup', testMatch: /.*\.setup\.ts/ },
    { name: 'manual', testMatch: /.*\.manual\.ts/, dependencies: ['setup'] },
  ],
})
