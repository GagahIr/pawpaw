import { spawn, execFileSync } from 'node:child_process';
import { createWriteStream, existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { createHash, randomUUID } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

// No shell, package installation, or report upload. All subprocesses run locally.
const root = fileURLToPath(new URL('../..', import.meta.url));
const args = process.argv.slice(2);
function option(name, fallback) { const index = args.indexOf(name); return index < 0 ? fallback : args[index + 1]; }
if (args.includes('--report') || args.includes('--report-all')) {
  const php = process.env.PAWPAW_PHP ?? (existsSync('D:/workspace/doreni-php85/php.exe') ? 'D:/workspace/doreni-php85/php.exe' : 'php');
  const reportArgs = ['tests/Reporting/report.php'];
  args.forEach((value, index) => { if (value === '--report') reportArgs.push('--run', args[index + 1]); });
  if (args.includes('--report-all')) {
    const name = option('--batch', 'super-admin');
    if (!/^[a-z0-9-]+$/.test(name)) throw new Error('Invalid batch name.');
    const base = path.join(root, 'test-results/runs');
    const savedRuns = readdirSync(base).filter(id => existsSync(path.join(base, id, 'run.json')))
      .map(id => ({ id, data: JSON.parse(readFileSync(path.join(base, id, 'run.json'), 'utf8')) }))
      .filter(run => run.data.batch === name).sort((a, b) => a.data.startedAt.localeCompare(b.data.startedAt));
    if (!savedRuns.length) throw new Error(`No saved runs for ${name}.`);
    for (const run of savedRuns) reportArgs.push('--run', path.join(base, run.id));
    if (!args.includes('--output')) reportArgs.push('--output', path.join(root, 'test-results/reports', name, 'index.html'));
  }
  if (args.includes('--inventory')) reportArgs.push('--inventory', option('--inventory'));
  if (args.includes('--output')) reportArgs.push('--output', option('--output'));
  try {
    console.log(execFileSync(php, reportArgs, { cwd: root, encoding: 'utf8', shell: false, windowsHide: true }).trim());
  } catch (error) { process.exitCode = error.status ?? 1; console.error(error.stderr?.toString() ?? error.message); }
  process.exit(process.exitCode ?? 0);
}
const batchName = option('--batch', 'super-admin');
if (!/^[a-z0-9-]+$/.test(batchName)) throw new Error('Invalid batch name.');
const selection = JSON.parse(readFileSync(path.join(root, 'tests/Reporting/batches', `${batchName}.json`), 'utf8'));
const inventory = JSON.parse(readFileSync(path.join(root, selection.inventory), 'utf8'));
const actorPattern = selection.actor?.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const batch = { ...inventory.execution, ...selection, spreadsheet: inventory.spreadsheet,
  spreadsheetReadAt: inventory.spreadsheetReadAt, notes: inventory.notes,
  cases: inventory.cases.filter(item => !selection.actor || item.actor.replaceAll(' ', '') === selection.actor),
  filters: actorPattern ? { unit: `Tests\\\\Unit\\\\${actorPattern}`, integration: `Tests\\\\Feature\\\\${actorPattern}`,
    e2e: `Tests\\\\Browser\\\\${actorPattern}` } : {},
};
const kinds = option('--only', 'unit,integration,e2e').split(',');
if (kinds.some(kind => !['unit', 'integration', 'e2e'].includes(kind))) throw new Error('Unknown test kind.');
const runId = `${new Date().toISOString().replace(/[:.]/g, '-')}-${batchName}-${randomUUID().slice(0, 8)}`;
const runDir = path.join(root, 'test-results/runs', runId);
mkdirSync(runDir, { recursive: true });
const php = process.env.PAWPAW_PHP ?? (existsSync('D:/workspace/doreni-php85/php.exe') ? 'D:/workspace/doreni-php85/php.exe' : 'php');
const env = { ...process.env, PATH: `${path.dirname(php)}${path.delimiter}${process.env.PATH ?? ''}`,
  POWERSHELL_TELEMETRY_OPTOUT: '1', DOTNET_CLI_TELEMETRY_OPTOUT: '1' };
if (process.platform === 'win32') {
  const modules = execFileSync(php, ['-m'], { cwd: root, env, encoding: 'utf8', shell: false });
  if (!/^gd\s*$/im.test(modules)) {
    const extension = path.join(path.dirname(php), 'ext/php_gd.dll');
    if (!existsSync(extension)) throw new Error('The existing PHP installation lacks the GD extension required by image tests.');
    const scan = path.join(root, 'test-results/runtime/php-extensions');
    mkdirSync(scan, { recursive: true });
    writeFileSync(path.join(scan, 'gd.ini'), 'extension="'+extension.replaceAll('\\', '/')+'"\n');
    env.PHP_INI_SCAN_DIR = [env.PHP_INI_SCAN_DIR, scan].filter(Boolean).join(path.delimiter);
  }
}
function git(...gitArgs) { return execFileSync('git', gitArgs, { cwd: root, env, encoding: 'utf8', shell: false }).trim(); }
function sourceState() {
  const status = git('status', '--porcelain', '--untracked-files=all');
  const hash = createHash('sha256').update(git('diff', 'HEAD', '--binary'));
  for (const name of git('ls-files', '--others', '--exclude-standard').split(/\r?\n/).filter(Boolean).sort()) {
    hash.update(name).update(readFileSync(path.join(root, name)));
  }
  return { branch: git('branch', '--show-current'), commit: git('rev-parse', 'HEAD'), dirty: status.length > 0,
    status, workingTreeSha256: hash.digest('hex'), capturedAt: new Date().toISOString() };
}
function envValue(name) {
  if (!existsSync(path.join(root, '.env'))) return '';
  const line = readFileSync(path.join(root, '.env'), 'utf8').split(/\r?\n/).find(line => line.startsWith(`${name}=`));
  return line ? line.slice(name.length + 1).trim().replace(/^(['"])(.*)\1$/, '$2') : '';
}
const metadata = { schema: 1, id: runId, batch: batchName, startedAt: new Date().toISOString(),
  finishedAt: null, source: sourceState(), inventory: batch, phases: [], testExitCode: null };
function save() { writeFileSync(path.join(runDir, 'run.json'), JSON.stringify(metadata, null, 2)); }
save();
async function execute(binary, commandArgs, kind, extraEnv = {}) {
  const phaseDir = path.join(runDir, kind);
  mkdirSync(phaseDir, { recursive: true });
  const phase = { kind, framework: kind === 'e2e' ? 'dusk' : 'phpunit', command: [binary, ...commandArgs], startedAt: new Date().toISOString(), source: sourceState() };
  metadata.phases.push(phase);
  save();
  const log = createWriteStream(path.join(phaseDir, 'console.log'));
  const started = performance.now();
  const code = await new Promise(resolve => {
    const child = spawn(binary, commandArgs, { cwd: root, env: { ...env, ...extraEnv }, shell: false, windowsHide: true });
    child.stdout.pipe(log, { end: false }); child.stderr.pipe(log, { end: false });
    child.on('error', error => { phase.launchError = error.message; });
    child.on('close', (code, signal) => { phase.signal = signal; resolve(code ?? 1); });
  });
  await new Promise(resolve => log.end(resolve));
  Object.assign(phase, { exitCode: code, finishedAt: new Date().toISOString(), wallSeconds: (performance.now() - started) / 1000 });
  phase.sourceAfter = sourceState();
  phase.sourceChangedDuringPhase = phase.source.workingTreeSha256 !== phase.sourceAfter.workingTreeSha256;
  save();
  console.log(`${kind}: exit=${code}; wall=${phase.wallSeconds.toFixed(2)}s; raw=${phaseDir}`);
  return code;
}
let testCode = 0;
for (const kind of kinds) {
  let code;
  if (kind === 'e2e') {
    mkdirSync(path.join(runDir, kind), { recursive: true });
    let browser;
    try {
      const { startDuskRuntime } = await import('../Support/Browser/dusk-runtime.mjs');
      browser = await startDuskRuntime({ root, runDir, php, env, password: process.env.PAWPAW_TEST_PG_PASSWORD ?? envValue('DB_PASSWORD') });
      const filter = option('--filter', batch.filters?.e2e ?? '');
      code = await execute(php, ['vendor/bin/phpunit', '-c', batch.duskConfig ?? 'tests/Config/PHPUnit/browser.xml',
        '--log-junit', path.join(runDir, kind, 'junit.xml'), ...(filter ? ['--filter', filter] : [])], kind, browser.env);
    } catch (error) {
      metadata.phases.push({ kind, framework: 'dusk', startedAt: new Date().toISOString(), finishedAt: new Date().toISOString(), exitCode: 1, launchError: error.message, source: sourceState() });
      save(); console.error(error.message); code = 1;
    } finally { if (browser) await browser.stop(); }
  } else {
    const filter = option('--filter', batch.filters?.[kind] ?? '');
    code = await execute(php, ['vendor/bin/phpunit', '-c', batch.phpunitConfig, '--testsuite', batch.suites[kind],
      '--log-junit', path.join(runDir, kind, 'junit.xml'), ...(filter ? ['--filter', filter] : [])], kind);
  }
  if (code !== 0 && testCode === 0) testCode = code;
}
metadata.finishedAt = new Date().toISOString(); metadata.testExitCode = testCode; save();
// Report creation runs even when a test process failed. Its exit code cannot erase a test failure.
const reportCode = await execute(php, ['tests/Reporting/report.php', '--run', runDir], 'report');
metadata.reportExitCode = reportCode; save();
console.log(`RUN=${runDir}\nHTML=${path.join(runDir, 'index.html')}\nTEST_EXIT_CODE=${testCode}`);
process.exitCode = testCode || reportCode;
