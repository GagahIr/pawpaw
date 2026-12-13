import { defineConfig, devices } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';

if (process.env.PAWPAW_E2E_OWNER_MANAGEMENT !== '1' || process.env.PAWPAW_E2E_DATABASE !== 'pgsql') {
  throw new Error('Set PAWPAW_E2E_OWNER_MANAGEMENT=1 and PAWPAW_E2E_DATABASE=pgsql for this dedicated test harness.');
}

export default defineConfig({
  testDir: '../owner', testMatch: 'management-*.spec.ts',
  timeout: 90_000, expect: { timeout: 12_000 }, workers: 1, fullyParallel: false, retries: 0,
  outputDir: '../../../../test-results/owner-management',
  reporter: [['list'], ['junit', { outputFile: 'test-results/owner-management-e2e.xml' }]],
  use: { baseURL: 'http://localhost:8765', screenshot: 'only-on-failure', trace: 'retain-on-failure' },
  webServer: { cwd: projectRoot,
    command: 'node tests/Support/Browser/server.mjs', url: 'http://127.0.0.1:8765/client-login',
    env: e2eEnv, reuseExistingServer: false, timeout: 120_000,
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], launchOptions: {
    args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP localhost 127.0.0.1'],
  } } }],
});
