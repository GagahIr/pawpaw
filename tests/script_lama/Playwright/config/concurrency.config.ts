import { defineConfig, devices } from '@playwright/test';
import { e2eURL, postgresE2EEnv, projectRoot } from '../../../Support/Browser/environment.mjs';

export default defineConfig({
  testDir: '../concurrency',
  testMatch: '**/*.spec.ts',
  timeout: 90_000,
  expect: { timeout: 15_000 },
  workers: 1,
  fullyParallel: false,
  retries: 0,
  outputDir: '../../../../test-results/priority-concurrency',
  reporter: [['list'], ['html', { outputFolder: 'playwright-report/priority-concurrency', open: 'never' }]],
  use: { baseURL: e2eURL, screenshot: 'only-on-failure', trace: 'retain-on-failure', video: 'retain-on-failure' },
  webServer: { cwd: projectRoot,
    command: 'node tests/Support/Browser/server.mjs', url: `${e2eURL}/client-login`,
    env: postgresE2EEnv, reuseExistingServer: false, timeout: 120_000,
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
