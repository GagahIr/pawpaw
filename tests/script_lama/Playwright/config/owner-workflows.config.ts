import { defineConfig, devices } from '@playwright/test';
import { e2eEnv, projectRoot } from '../../../Support/Browser/environment.mjs';
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';

if (process.env.PAWPAW_E2E_OWNER_WORKFLOWS !== '1' || process.env.PAWPAW_E2E_DATABASE !== 'pgsql') {
  throw new Error('Set PAWPAW_E2E_OWNER_WORKFLOWS=1 and PAWPAW_E2E_DATABASE=pgsql.');
}
const scan = path.join(projectRoot, 'test-results/runtime/browser/php-extensions');
mkdirSync(scan, { recursive: true });
writeFileSync(path.join(scan, 'gd.ini'), 'extension=php_gd.dll\nupload_max_filesize=16M\npost_max_size=20M\n');
process.env.PHP_INI_SCAN_DIR = scan;

export default defineConfig({
  testDir: '../owner', testMatch: 'workflows-*.spec.ts',
  timeout: 90_000, expect: { timeout: 12_000 }, workers: 1, fullyParallel: false, retries: 0,
  outputDir: '../../../../test-results/owner-workflows',
  reporter: [['list'], ['junit', { outputFile: 'test-results/owner-workflows-e2e.xml' }]],
  use: { baseURL: 'http://localhost:8765', actionTimeout: 15_000, navigationTimeout: 30_000, screenshot: 'only-on-failure', trace: 'retain-on-failure' },
  webServer: { cwd: projectRoot, command: 'node tests/Support/Browser/server.mjs', url: 'http://127.0.0.1:8765/client-login',
    env: { ...e2eEnv, PHP_INI_SCAN_DIR: scan }, reuseExistingServer: false, timeout: 120_000 },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], launchOptions: {
    args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP localhost 127.0.0.1'],
  } } }],
});
