<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$runId = gmdate('Y-m-d\TH-i-s\Z').'-owner-features';
$outDir = $root.'/test-results/runs/'.$runId;

@mkdir($outDir.'/unit', 0777, true);
@mkdir($outDir.'/integration', 0777, true);
@mkdir($outDir.'/e2e', 0777, true);

$startedAt = gmdate('c');

$unitCmd = sprintf(
    'php %s/vendor/bin/pest %s/tests/Unit/Vendor --log-junit %s/unit/junit.xml',
    escapeshellarg($root),
    escapeshellarg($root),
    escapeshellarg($outDir)
);
exec($unitCmd.' 2>&1', $unitOutput, $unitExit);
file_put_contents($outDir.'/unit/console.log', implode("\n", $unitOutput)."\n");

$integrationCmd = sprintf(
    'php %s/vendor/bin/phpunit --configuration %s/phpunit.xml --log-junit %s/integration/junit.xml %s %s %s',
    escapeshellarg($root),
    escapeshellarg($root),
    escapeshellarg($outDir),
    escapeshellarg($root.'/tests/Feature/Vendor/Dashboard/OwnerDashboardTest.php'),
    escapeshellarg($root.'/tests/Feature/Vendor/Services/OwnerServicesTest.php'),
    escapeshellarg($root.'/tests/Feature/Vendor/Staff/OwnerManageStaffTest.php')
);
exec($integrationCmd.' 2>&1', $integrationOutput, $integrationExit);
file_put_contents($outDir.'/integration/console.log', implode("\n", $integrationOutput)."\n");

$e2eCmd = sprintf(
    'php %s/artisan dusk %s %s %s --log-junit %s/e2e/junit.xml',
    escapeshellarg($root),
    escapeshellarg($root.'/tests/Browser/Vendor/OwnerDashboardDuskTest.php'),
    escapeshellarg($root.'/tests/Browser/Vendor/OwnerServicesDuskTest.php'),
    escapeshellarg($root.'/tests/Browser/Vendor/OwnerManageStaffDuskTest.php'),
    escapeshellarg($outDir)
);
exec($e2eCmd.' 2>&1', $e2eOutput, $e2eExit);
file_put_contents($outDir.'/e2e/console.log', implode("\n", $e2eOutput)."\n");

$finishedAt = gmdate('c');

$parseJunit = static function (string $path): array {
    if (! is_file($path)) {
        return ['tests' => 0, 'failures' => 0, 'errors' => 0, 'time' => 0.0, 'cases' => []];
    }

    $xml = @simplexml_load_file($path);
    if ($xml === false) {
        return ['tests' => 0, 'failures' => 0, 'errors' => 0, 'time' => 0.0, 'cases' => []];
    }

    $cases = [];
    $tests = 0;
    $failures = 0;
    $errors = 0;
    $time = 0.0;

    foreach ($xml->xpath('//testcase') as $tc) {
        $tests++;
        $t = (float) ($tc['time'] ?? 0);
        $time += $t;
        $status = 'passed';
        $message = '';

        if (isset($tc->failure)) {
            $status = 'failed';
            $failures++;
            $message = (string) $tc->failure;
        } elseif (isset($tc->error)) {
            $status = 'error';
            $errors++;
            $message = (string) $tc->error;
        }

        $cases[] = [
            'name' => (string) ($tc['name'] ?? ''),
            'class' => (string) ($tc['class'] ?? ''),
            'time' => $t,
            'status' => $status,
            'message' => $message,
        ];
    }

    return compact('tests', 'failures', 'errors', 'time', 'cases');
};

$unitSummary = $parseJunit($outDir.'/unit/junit.xml');
$integrationSummary = $parseJunit($outDir.'/integration/junit.xml');
$e2eSummary = $parseJunit($outDir.'/e2e/junit.xml');

$runData = [
    'schema' => 1,
    'id' => $runId,
    'startedAt' => $startedAt,
    'finishedAt' => $finishedAt,
    'branch' => trim((string) shell_exec('git branch --show-current')),
    'commit' => trim((string) shell_exec('git rev-parse HEAD')),
    'suites' => [
        'unit' => $unitSummary,
        'integration' => $integrationSummary,
        'e2e' => $e2eSummary,
    ],
];

file_put_contents($outDir.'/run.json', json_encode($runData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$renderRows = static function (array $cases, string $suite): string {
    $rows = '';
    foreach ($cases as $c) {
        $badge = $c['status'] === 'passed'
            ? '<span style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;">PASSED</span>'
            : '<span style="background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;">'.strtoupper($c['status']).'</span>';
        $rows .= sprintf(
            "<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%.3fs</td></tr>\n",
            htmlspecialchars($suite),
            htmlspecialchars($c['class']),
            htmlspecialchars($c['name']),
            $badge,
            $c['time']
        );
    }

    return $rows;
};

$totalTests = $unitSummary['tests'] + $integrationSummary['tests'] + $e2eSummary['tests'];
$totalFailed = $unitSummary['failures'] + $unitSummary['errors']
    + $integrationSummary['failures'] + $integrationSummary['errors']
    + $e2eSummary['failures'] + $e2eSummary['errors'];
$totalPassed = $totalTests - $totalFailed;

$html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>PawPaw Test Report - {$runId}</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 2rem; color: #18181b; background: #fafafa; }
    .card { background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; padding: 1.25rem; margin-bottom: 1.5rem; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e4e4e7; }
    th { background: #f4f4f5; font-weight: 600; }
    .stats { display: flex; gap: 1rem; margin-top: 0.75rem; }
    .stat { background: #f4f4f5; padding: 0.75rem 1rem; border-radius: 8px; }
  </style>
</head>
<body>
  <div class="card">
    <h1 style="margin:0 0 0.25rem;">PawPaw Test Report (Unit Pest · Integration HTTP · Dusk E2E)</h1>
    <div style="color:#52525b;font-size:14px;">Run ID: {$runId} &middot; Branch: {$runData['branch']}</div>
    <div class="stats">
      <div class="stat"><strong>Total:</strong> {$totalTests}</div>
      <div class="stat"><strong>Passed:</strong> {$totalPassed}</div>
      <div class="stat"><strong>Failed/Error:</strong> {$totalFailed}</div>
    </div>
  </div>
  <div class="card">
    <table>
      <thead>
        <tr><th>Suite</th><th>Class</th><th>Test Case</th><th>Status</th><th>Duration</th></tr>
      </thead>
      <tbody>
        {$renderRows($unitSummary['cases'], 'Unit (Pest)')}
        {$renderRows($integrationSummary['cases'], 'Integration (HTTP)')}
        {$renderRows($e2eSummary['cases'], 'E2E (Dusk)')}
      </tbody>
    </table>
  </div>
</body>
</html>
HTML;

file_put_contents($outDir.'/index.html', $html);

echo "Report generated:\n";
echo "HTML: {$outDir}/index.html\n";
echo "JSON: {$outDir}/run.json\n";
echo "Unit JUnit: {$outDir}/unit/junit.xml\n";
echo "Integration JUnit: {$outDir}/integration/junit.xml\n";
echo "E2E JUnit: {$outDir}/e2e/junit.xml\n";

exit(($unitExit === 0 && $integrationExit === 0 && $e2eExit === 0) ? 0 : 1);
