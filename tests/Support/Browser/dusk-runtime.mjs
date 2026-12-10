import { execFileSync, spawn } from 'node:child_process';
import { createWriteStream, existsSync, readdirSync } from 'node:fs';
import path from 'node:path';
import { randomUUID } from 'node:crypto';
import { postgresE2EEnv } from './environment.mjs';

export async function startDuskRuntime({ root, runDir, php, env, password }) {
  const token = randomUUID();
  const localBrowsers = path.join(env.LOCALAPPDATA ?? '', 'ms-playwright');
  const cachedChrome = existsSync(localBrowsers) ? readdirSync(localBrowsers)
    .filter(name => /^chromium-\d+$/.test(name)).sort().reverse()
    .map(name => path.join(localBrowsers, name, 'chrome-win64/chrome.exe')).find(existsSync) : undefined;
  const testEnv = { ...env, ...postgresE2EEnv,
    APP_DOMAIN: 'localhost', APP_URL: 'http://localhost:8765', CACHE_STORE: 'file',
    DB_PASSWORD: password, PAWPAW_TEST_PG_PASSWORD: password,
    PAWPAW_E2E_OWNER_LOGIN: '1', PAWPAW_E2E_OWNER_WORKFLOWS: '1', PAWPAW_E2E_SUPER_ADMIN: '1',
    PAWPAW_E2E_SHUTDOWN_TOKEN: token, PAWPAW_REPORT_DIR: runDir,
    PAWPAW_CHROME_BINARY: env.PAWPAW_CHROME_BINARY ?? cachedChrome ?? '',
    DUSK_DRIVER_URL: 'http://127.0.0.1:9515',
  };
  const driverBinary = env.PAWPAW_CHROMEDRIVER ?? path.join(root, 'vendor/laravel/dusk/bin', process.platform === 'win32' ? 'chromedriver-win.exe' : 'chromedriver-linux');
  if (!existsSync(driverBinary)) throw new Error('ChromeDriver is missing. Set PAWPAW_CHROMEDRIVER to an existing compatible driver.');
  const children = [], logs = [];
  let serverProcess;
  function start(binary, args, name) {
    const log = createWriteStream(path.join(runDir, 'e2e', name+'.log'));
    const child = spawn(binary, args, { cwd: root, env: testEnv, shell: false, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] });
    child.stdout.pipe(log, { end: false }); child.stderr.pipe(log, { end: false });
    child.on('error', error => log.write(error.message+'\n'));
    children.push(child); logs.push(log);
    return child;
  }
  async function ready(url, seconds) {
    const deadline = Date.now()+seconds*1000;
    while (Date.now()<deadline) {
      if (children.some(child => child.exitCode !== null)) throw new Error('Browser harness exited before readiness; inspect server/driver logs.');
      try {
        const response = await fetch(url, { signal: AbortSignal.timeout(2000) });
        await response.arrayBuffer();
        if (response.ok) return;
      } catch {}
      await new Promise(resolve => setTimeout(resolve, 150));
    }
    throw new Error('Browser harness not ready: '+url);
  }
  async function stop() {
    try {
      const response = await fetch('http://127.0.0.1:8765/__pawpaw_test_shutdown', { method: 'POST', headers: { 'x-pawpaw-shutdown': token }, signal: AbortSignal.timeout(3000) });
      await response.arrayBuffer();
    } catch {}
    if (serverProcess && serverProcess.exitCode === null) {
      await new Promise(resolve => {
        const timer = setTimeout(resolve, 3000);
        serverProcess.once('exit', () => { clearTimeout(timer); resolve(); });
      });
      if (serverProcess.exitCode === null && process.platform === 'win32' && serverProcess.pid) {
        try { execFileSync('taskkill', ['/PID', String(serverProcess.pid), '/T', '/F'], { windowsHide: true, stdio: 'ignore' }); } catch {}
      }
    }
    for (const child of children) child.kill('SIGTERM');
    for (const log of logs) log.end();
  }
  try {
    for (const url of ['http://127.0.0.1:9515/status', 'http://127.0.0.1:8765/client-login']) {
      let occupied = false;
      try {
        const response = await fetch(url, { signal: AbortSignal.timeout(1000) });
        await response.arrayBuffer();
        occupied = true;
      } catch {}
      if (occupied) throw new Error('A service already owns the test port: '+url+'. Stop it before this run.');
    }
    start(driverBinary, ['--port=9515', '--allowed-ips=127.0.0.1'], 'chromedriver');
    await ready('http://127.0.0.1:9515/status', 15);
    serverProcess = start(process.execPath, ['tests/Support/Browser/server.mjs'], 'server');
    await ready('http://127.0.0.1:8765/client-login', 120);
    return { env: testEnv, stop };
  } catch (error) { await stop(); throw error; }
}
