import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const php = process.env.PAWPAW_PHP ?? (existsSync('D:/workspace/doreni-php85/php.exe') ? 'D:/workspace/doreni-php85/php.exe' : 'php');

test('interrupted JUnit produces a warning without inventing passing results', () => {
    const directory = mkdtempSync(path.join(tmpdir(), 'pawpaw-report-test-'));
    try {
        mkdirSync(path.join(directory, 'integration'));
        writeFileSync(path.join(directory, 'integration/junit.xml'), '<testsuites><testsuite>');
        writeFileSync(path.join(directory, 'run.json'), JSON.stringify({
            id: 'interrupted', startedAt: '2026-12-10T00:00:00Z', finishedAt: null,
            source: { branch: 'test', commit: 'abc123', dirty: true },
            inventory: { cases: [] },
            phases: [{ kind: 'integration', framework: 'phpunit', exitCode: 1, sourceChangedDuringPhase: true }],
        }));
        execFileSync(php, ['tests/Reporting/report.php', '--run', directory], { cwd: root, windowsHide: true });
        const report = JSON.parse(readFileSync(path.join(directory, 'report-data.json'), 'utf8'));
        assert.equal(report.runs[0].rows.length, 0);
        assert.equal(report.runs[0].counts.passed, 0);
        assert.ok(report.runs[0].warnings.some(warning => /Malformed JUnit/.test(warning) && /terhenti/.test(warning)));
        assert.ok(report.runs[0].warnings.some(warning => /working tree berubah/.test(warning)));
        assert.ok(existsSync(path.join(directory, 'index.html')));
    } finally {
        assert.equal(path.dirname(directory), path.resolve(tmpdir()));
        rmSync(directory, { recursive: true, force: true });
    }
});

test('inventory override remaps saved runs without mutating raw run metadata', () => {
    const directory = mkdtempSync(path.join(tmpdir(), 'pawpaw-report-inventory-'));
    try {
        mkdirSync(path.join(directory, 'integration'));
        writeFileSync(path.join(directory, 'integration/junit.xml'), '<?xml version="1.0"?><testsuites><testsuite name="Integration"><testcase name="test_owner_booking_tc_book_001 with data set &quot;CLI&quot;" class="Tests\\Feature\\Owner\\Booking\\OwnerBookingTest" assertions="1" time="0.1"/></testsuite></testsuites>');
        writeFileSync(path.join(directory, 'run.json'), JSON.stringify({
            id: 'saved-run', startedAt: '2026-12-10T00:00:00Z', finishedAt: '2026-12-10T00:01:00Z',
            source: { branch: 'test', commit: 'abc123', dirty: false },
            inventory: { cases: [{ key: 'Owner · Booking Klinik · TC_BOOK_CLI_001', actor: 'Owner', layers: { unit: 'not_applicable', integration: 'planned', e2e: 'planned' }, match: { integration: [{ all: ['Tests\\Feature\\Owner\\', 'tc_book_cli_001'] }] } }] },
            phases: [{ kind: 'integration', framework: 'phpunit', startedAt: '2026-12-10T00:00:00Z', finishedAt: '2026-12-10T00:01:00Z', exitCode: 0 }],
        }));
        const overrideFile = path.join(directory, 'override-inventory.json');
        writeFileSync(overrideFile, JSON.stringify({
            spreadsheet: 'https://example.test/sheet',
            notes: [],
            cases: [{ key: 'Owner · Booking Klinik · TC_BOOK_CLI_001', actor: 'Owner', layers: { unit: 'not_applicable', integration: 'planned', e2e: 'planned' }, match: { integration: [{ all: ['Tests\\Feature\\Owner\\Booking\\OwnerBookingTest', 'tc_book_001', 'with data set "CLI"'] }] } }],
        }));
        execFileSync(php, ['tests/Reporting/report.php', '--run', directory, '--inventory', overrideFile], { cwd: root, windowsHide: true });
        const report = JSON.parse(readFileSync(path.join(directory, 'report-data.json'), 'utf8'));
        assert.equal(report.latest.distinctTc, 1);
        assert.equal(report.latest.rows[0].case.key, 'Owner · Booking Klinik · TC_BOOK_CLI_001');
    } finally {
        assert.equal(path.dirname(directory), path.resolve(tmpdir()));
        rmSync(directory, { recursive: true, force: true });
    }
});

test('merged runs deduplicate identical test methods across batches without double counting', () => {
    const base = mkdtempSync(path.join(tmpdir(), 'pawpaw-report-dedup-'));
    try {
        const runA = path.join(base, 'run-a');
        const runB = path.join(base, 'run-b');
        mkdirSync(path.join(runA, 'e2e'), { recursive: true });
        mkdirSync(path.join(runB, 'e2e'), { recursive: true });
        const junit = '<?xml version="1.0"?><testsuites><testsuite name="E2E"><testcase name="test_client_registration_tc_reg_004" class="Tests\\Browser\\Client\\RegistrationTest" assertions="1" time="0.2"/></testsuite></testsuites>';
        writeFileSync(path.join(runA, 'e2e/junit.xml'), junit);
        writeFileSync(path.join(runB, 'e2e/junit.xml'), junit);
        const clientCase = { key: 'Client · Registrasi · TC_REG_004', actor: 'Client', layers: { unit: 'partial', integration: 'planned', e2e: 'planned' }, match: { e2e: [{ all: ['Tests\\Browser\\Client\\', 'tc_reg_004'] }] } };
        writeFileSync(path.join(runA, 'run.json'), JSON.stringify({
            id: 'run-a', batch: 'all', startedAt: '2026-12-10T01:00:00Z', finishedAt: '2026-12-10T01:01:00Z',
            source: { branch: 'test', commit: 'abc123', dirty: false },
            inventory: { cases: [clientCase] },
            phases: [{ kind: 'e2e', framework: 'dusk', startedAt: '2026-12-10T01:00:00Z', finishedAt: '2026-12-10T01:01:00Z', exitCode: 0 }],
        }));
        writeFileSync(path.join(runB, 'run.json'), JSON.stringify({
            id: 'run-b', batch: 'owner', startedAt: '2026-12-10T02:00:00Z', finishedAt: '2026-12-10T02:01:00Z',
            source: { branch: 'test', commit: 'abc123', dirty: false },
            inventory: { actor: 'Owner', cases: [] },
            phases: [{ kind: 'e2e', framework: 'dusk', startedAt: '2026-12-10T02:00:00Z', finishedAt: '2026-12-10T02:01:00Z', exitCode: 0 }],
        }));
        const invFile = path.join(base, 'inventory.json');
        writeFileSync(invFile, JSON.stringify({ spreadsheet: 'https://example.test/sheet', notes: [], cases: [clientCase] }));
        const outHtml = path.join(base, 'merged/index.html');
        execFileSync(php, ['tests/Reporting/report.php', '--run', runA, '--run', runB, '--inventory', invFile, '--output', outHtml], { cwd: root, windowsHide: true });
        const report = JSON.parse(readFileSync(path.join(base, 'merged/report-data.json'), 'utf8'));
        assert.equal(report.latest.rows.length, 1);
        assert.equal(report.latest.rows[0].runId, 'run-b');
        assert.equal(report.latest.rows[0].case.key, 'Client · Registrasi · TC_REG_004');
    } finally {
        assert.equal(path.dirname(base), path.resolve(tmpdir()));
        rmSync(base, { recursive: true, force: true });
    }
});
