import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync, existsSync } from 'node:fs';
import path from 'node:path';
import { createServer, request as httpRequest } from 'node:http';
import { e2eEnv, projectRoot, runtime } from './environment.mjs';

const env = { ...process.env, ...e2eEnv };
const phpWorkerOptions = env.PAWPAW_E2E_SUPER_ADMIN === '1'
  ? ['-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0', '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=12M'] : [];
for (const dir of ['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/public']) {
  mkdirSync(path.join(runtime, 'storage', dir), { recursive: true });
}
if (!existsSync(path.join(projectRoot, 'public/build/manifest.json'))) {
  throw new Error('Build assets first with npm run build. E2E requires the actual application assets.');
}
execFileSync('php', ['tests/Support/Browser/fixture.php', 'reset'], { cwd: projectRoot, env, stdio: 'inherit' });

if (env.PAWPAW_E2E_DATABASE !== 'pgsql') {
  const server = spawn('php', [...phpWorkerOptions, '-S', '127.0.0.1:8765', '-t', 'public', 'tests/Support/Browser/router.php'], {
    cwd: projectRoot, env, stdio: 'inherit',
  });
  for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => server.kill(signal));
  }
  server.on('error', error => { console.error(error); process.exitCode = 1; });
  server.on('exit', code => { process.exitCode = code ?? 1; });
} else {
  // A single PHP built-in server serializes requests. A process pool also works on Windows.
  const ports = [8766, 8767, 8768, 8769];
  let next = 0;
  let closing = false;
  const servers = ports.map(port => spawn('php', [...phpWorkerOptions, '-S', `127.0.0.1:${port}`, '-t', 'public', 'tests/Support/Browser/router.php'], {
    cwd: projectRoot, env, stdio: 'inherit',
  }));
  const proxy = createServer((incoming, outgoing) => {
    if (incoming.url === '/__pawpaw_test_shutdown' && incoming.method === 'POST'
        && env.PAWPAW_E2E_SHUTDOWN_TOKEN && incoming.headers['x-pawpaw-shutdown'] === env.PAWPAW_E2E_SHUTDOWN_TOKEN) {
      outgoing.writeHead(200, { 'Content-Type': 'text/plain' });
      outgoing.end('Test server stopped');
      setTimeout(() => stop(), 100);
      return;
    }
    const id = incoming.headers['x-pawpaw-race'];
    const port = typeof id === 'string' && /^tc-resv-(012|013)-[a-f0-9-]+-[ab]$/.test(id)
      ? ports[id.endsWith('-a') ? 0 : 1] : ports[next++ % ports.length];
    const upstream = httpRequest({ hostname: '127.0.0.1', port, path: incoming.url, method: incoming.method, headers: incoming.headers }, response => {
      outgoing.writeHead(response.statusCode ?? 502, response.headers);
      response.pipe(outgoing);
    });
    upstream.on('error', error => {
      console.error(error.message);
      if (!outgoing.headersSent) outgoing.writeHead(502);
      outgoing.end('Test PHP worker unavailable');
    });
    incoming.pipe(upstream);
  });
  const stop = (code = 0) => {
    if (closing) return;
    closing = true;
    proxy.close();
    proxy.closeAllConnections();
    for (const server of servers) server.kill('SIGTERM');
    process.exitCode = code;
  };
  for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => stop());
  for (const server of servers) {
    server.on('error', error => { console.error(error); stop(1); });
    server.on('exit', () => { if (!closing) stop(1); });
  }
  try {
    const deadline = Date.now() + 90_000;
    for (const port of ports) {
      while (true) {
        try {
          const status = await new Promise((resolve, reject) => {
            const check = httpRequest(`http://127.0.0.1:${port}/client-login`, response => {
              response.resume();
              response.on('end', () => resolve(response.statusCode));
              response.on('error', reject);
            });
            check.on('error', reject);
            check.setTimeout(5000, () => check.destroy(new Error('Worker readiness timed out.')));
            check.end();
          });
          if (status >= 200 && status < 300) break;
          throw new Error(`Worker returned HTTP ${status}`);
        } catch (error) {
          if (closing || Date.now() > deadline) throw error;
          await new Promise(resolve => setTimeout(resolve, 100));
        }
      }
    }
    if (!closing) proxy.listen(8765, '127.0.0.1');
  } catch (error) {
    console.error(error);
    stop(1);
  }
}
