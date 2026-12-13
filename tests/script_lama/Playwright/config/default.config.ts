
import { defineConfig, devices } from '@playwright/test';
import { e2eEnv, e2eURL, projectRoot } from '../../../Support/Browser/environment.mjs';

export default defineConfig({
  testDir: '..',
  testMatch: ['client/**/*.spec.ts', 'owner/**/*.spec.ts'],
  testIgnore: ['**/owner/login-priority.spec.ts', '**/owner/management-*.spec.ts', '**/owner/workflows-*.spec.ts'],
  timeout: 45_000,
  expect: { timeout: 10_000 },

  fullyParallel: false,
  retries: 0,
  workers: 1,
  outputDir: '../../../../test-results/default',

  reporter: [
    ['list'],
    ['html', { open: 'never' }],
  ],

  use: {
    baseURL: e2eURL,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    video: 'retain-on-failure',
  },

  webServer: { cwd: projectRoot,
    command: 'node tests/Support/Browser/server.mjs',
    url: `${e2eURL}/client-login`,
    env: e2eEnv,
    reuseExistingServer: false,
    timeout: 120_000,
  },

  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
