import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync, existsSync } from 'node:fs';
import path from 'node:path';
import { e2eEnv, projectRoot, runtime } from './environment.mjs';

const env = { ...process.env, ...e2eEnv };
for (const dir of ['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/public']) {
  mkdirSync(path.join(runtime, 'storage', dir), { recursive: true });
}
if (!existsSync(path.join(projectRoot, 'public/build/manifest.json'))) {
  throw new Error('Build assets first with npm run build. E2E requires the actual application assets.');
}
execFileSync('php', ['tests/e2e/support/fixture.php', 'reset'], { cwd: projectRoot, env, stdio: 'inherit' });
const server = spawn('php', ['-S', '127.0.0.1:8765', '-t', 'public', 'tests/e2e/support/router.php'], {
  cwd: projectRoot, env, stdio: 'inherit',
});
for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => server.kill(signal));
}
server.on('error', error => { console.error(error); process.exitCode = 1; });
server.on('exit', code => { process.exitCode = code ?? 1; });
