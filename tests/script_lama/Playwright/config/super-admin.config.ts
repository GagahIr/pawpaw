import { defineConfig, devices } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import path from 'node:path';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';

if (process.env.PAWPAW_E2E_SUPER_ADMIN !== '1' || process.env.PAWPAW_E2E_DATABASE !== 'pgsql' || !process.env.PAWPAW_REPORT_DIR) {
  throw new Error('Use tests/reporting/run.mjs --batch super-admin for isolated PostgreSQL and unique artifacts.');
}
const out = path.resolve(process.env.PAWPAW_REPORT_DIR, 'e2e');
process.env.PAWPAW_E2E_SHUTDOWN_TOKEN = randomUUID();
export default defineConfig({
  testDir: '../super-admin', workers: 1, retries: 0, fullyParallel: false,
  timeout: 110_000, expect: { timeout: 10_000 },
  outputDir: path.join(out, 'artifacts'),
  reporter: [['list'], ['junit', { outputFile: path.join(out, 'junit.xml') }], ['json', { outputFile: path.join(out, 'playwright.json') }]],
  globalTeardown: '../support/stop-server.ts',
  use: { baseURL: 'http://localhost:8765', actionTimeout: 15_000, navigationTimeout: 30_000,
    screenshot: 'only-on-failure', trace: 'retain-on-failure', video: 'off' },
  webServer: { cwd: projectRoot, command: 'node tests/Support/Browser/server.mjs', url: 'http://127.0.0.1:8765/client-login',
    env: { ...e2eEnv, PAWPAW_E2E_SHUTDOWN_TOKEN: process.env.PAWPAW_E2E_SHUTDOWN_TOKEN }, reuseExistingServer: false, timeout: 120_000 },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], launchOptions: {
    args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP localhost 127.0.0.1'],
  } } }],
});
