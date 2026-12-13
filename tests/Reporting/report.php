<?php

/** Offline JUnit/Playwright renderer. It never boots Laravel or executes tests. */
ini_set('memory_limit', '512M');
$options = getopt('', ['run:', 'output:', 'inventory:']);
$directories = (array) ($options['run'] ?? []);
if ($directories === []) {
    fwrite(STDERR, "Usage: php tests/Reporting/report.php --run <run-directory> [--run <other-run>] [--inventory <inventory.json>] [--output <index.html>]\n");
    exit(2);
}
$overrideInventory = isset($options['inventory'])
    ? json_decode(file_get_contents($options['inventory']), true, 512, JSON_THROW_ON_ERROR)
    : null;
$output = $options['output'] ?? rtrim($directories[0], '/\\').'/index.html';
if (! is_dir(dirname($output))) {
    mkdir(dirname($output), 0777, true);
}

function relativeLink(string $target, string $output): string
{
    $targetParts = explode('/', str_replace('\\', '/', $target));
    $outputParts = explode('/', str_replace('\\', '/', realpath(dirname($output))));
    while ($targetParts !== [] && $outputParts !== [] && strtolower($targetParts[0]) === strtolower($outputParts[0])) {
        array_shift($targetParts);
        array_shift($outputParts);
    }

    return str_repeat('../', count($outputParts)).implode('/', array_map('rawurlencode', $targetParts));
}

function mapping(string $name, array $inventory, string $kind): ?array
{
    $matches = [];
    foreach ($inventory['cases'] as $case) {
        foreach ((array) ($case['match'][$kind] ?? []) as $pattern) {
            $matched = is_array($pattern)
                ? ! empty($pattern['all']) && ! array_filter($pattern['all'], fn ($part) => ! str_contains(strtolower($name), strtolower($part)))
                : ($pattern !== '' && str_contains(strtolower($name), strtolower($pattern)));
            if ($matched) {
                $matches[$case['key']] = $case;
            }
        }
    }
    if (count($matches) > 1) {
        throw new RuntimeException('Ambiguous TC mapping; use scenario/row-specific patterns: '.$name);
    }

    return array_values($matches)[0] ?? null;
}

function junitRows(string $file): array
{
    $document = new DOMDocument;
    if (! @$document->load($file, LIBXML_NONET)) {
        throw new RuntimeException('Malformed JUnit: '.$file);
    }
    $rows = [];
    foreach ($document->getElementsByTagName('testcase') as $case) {
        $status = 'passed';
        $detail = '';
        foreach (['failure' => 'failed', 'error' => 'error', 'skipped' => 'skipped'] as $tag => $mapped) {
            $nodes = $case->getElementsByTagName($tag);
            if ($nodes->length > 0) {
                $status = $mapped;
                $detail = trim($nodes->item(0)->textContent ?: $nodes->item(0)->getAttribute('message'));
                break;
            }
        }
        if ($status === 'passed' && $case->hasAttribute('assertions') && $case->getAttribute('assertions') === '0') {
            $status = 'error';
            $detail = 'Kualitas script: JUnit mencatat 0 assertion. Hasil ini tidak diklaim lolos; periksa peringatan risky pada console.log.';
        }
        $rows[] = ['name' => $case->getAttribute('name'), 'file' => $case->getAttribute('class') ?: $case->getAttribute('classname'),
            'script' => $case->getAttribute('file'),
            'status' => $status, 'duration' => (float) $case->getAttribute('time'), 'detail' => $detail, 'attachments' => []];
    }

    return $rows;
}

function playwrightRows(array $suite, string $runDir, string $output): array
{
    $rows = [];
    foreach ($suite['specs'] ?? [] as $spec) {
        foreach ($spec['tests'] as $test) {
            foreach ($test['results'] as $attempt => $result) {
                $status = match ($result['status']) {
                    'passed' => 'passed', 'skipped' => 'skipped', 'failed' => 'failed', default => 'error',
                };
                $attachments = [];
                foreach ($result['attachments'] ?? [] as $attachment) {
                    if (! empty($attachment['path'])) {
                        $candidate = $attachment['path'];
                        if (! preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~', $candidate)) {
                            $candidate = $runDir.'/'.$candidate;
                        }
                        $real = realpath($candidate);
                        $attachments[] = ['name' => $attachment['name'], 'exists' => $real !== false,
                            'href' => $real ? relativeLink($real, $output) : null];
                    }
                }
                $rows[] = ['name' => $spec['title'], 'file' => $spec['file'] ?? $suite['file'] ?? '',
                    'status' => $status, 'rawStatus' => $result['status'], 'duration' => ($result['duration'] ?? 0) / 1000,
                    'detail' => implode("\n\n", array_map(fn ($error) => $error['message'] ?? $error['stack'] ?? '', $result['errors'] ?? [])),
                    'attempt' => $attempt + 1, 'attachments' => $attachments];
            }
        }
    }
    foreach ($suite['suites'] ?? [] as $child) {
        array_push($rows, ...playwrightRows($child, $runDir, $output));
    }

    return $rows;
}

$runs = [];
foreach ($directories as $directory) {
    $directory = realpath($directory) ?: throw new RuntimeException('Run directory missing.');
    $meta = json_decode(file_get_contents($directory.'/run.json'), true, 512, JSON_THROW_ON_ERROR);
    $mappingInventory = $overrideInventory ?? $meta['inventory'];
    if ($overrideInventory !== null) {
        $actorFilter = $meta['inventory']['actor'] ?? null;
        $meta['inventory'] = array_merge($meta['inventory'], [
            'spreadsheet' => $overrideInventory['spreadsheet'] ?? ($meta['inventory']['spreadsheet'] ?? null),
            'spreadsheetReadAt' => $overrideInventory['spreadsheetReadAt'] ?? ($meta['inventory']['spreadsheetReadAt'] ?? null),
            'notes' => $overrideInventory['notes'] ?? ($meta['inventory']['notes'] ?? []),
            'cases' => array_values(array_filter(
                $overrideInventory['cases'] ?? [],
                fn (array $item): bool => ! $actorFilter || str_replace(' ', '', $item['actor'] ?? '') === $actorFilter,
            )),
        ]);
    }
    $run = ['metadata' => $meta, 'rows' => [], 'missing' => [], 'warnings' => [], 'raw' => []];
    foreach ($meta['phases'] as $phase) {
        $kind = $phase['kind'];
        if (! in_array($kind, ['unit', 'integration', 'e2e'], true)) {
            continue;
        }
        if (! empty($phase['sourceChangedDuringPhase'])) {
            $run['warnings'][] = $kind.': working tree berubah selama fase berjalan; periksa source dan sourceAfter pada metadata sebelum membandingkan hasil.';
        }
        $framework = $phase['framework'] ?? ($kind === 'e2e' ? 'playwright' : 'phpunit');
        $raw = $directory.'/'.$kind.'/'.($framework === 'playwright' ? 'playwright.json' : 'junit.xml');
        if (! is_file($raw)) {
            $run['warnings'][] = $kind.': hasil mentah tidak tersedia; exit='.($phase['exitCode'] ?? 'belum selesai');

            continue;
        }
        $run['raw'][] = ['kind' => $kind, 'href' => relativeLink($raw, $output)];
        if ($framework === 'playwright') {
            $payload = json_decode(file_get_contents($raw), true, 512, JSON_THROW_ON_ERROR);
            $rows = [];
            foreach ($payload['suites'] as $suite) {
                array_push($rows, ...playwrightRows($suite, $directory, $output));
            }
            foreach ($payload['errors'] ?? [] as $error) {
                $run['warnings'][] = 'Playwright runner: '.($error['message'] ?? json_encode($error));
            }
        } else {
            try {
                $rows = junitRows($raw);
            } catch (RuntimeException $exception) {
                $run['warnings'][] = $kind.': '.$exception->getMessage().' Proses tes mungkin terhenti; tidak ada hasil lolos yang disimpulkan dari fase ini.';

                continue;
            }
        }
        foreach ($rows as $row) {
            if ($framework === 'dusk') {
                $method = explode(' with data set ', $row['name'])[0];
                preg_match('/ with data set "([^"]+)"/', $row['name'], $dataset);
                $caller = substr(implode('_', array_filter([str_replace('\\', '_', $row['file']), $method,
                    str_replace(['\\', '/', ' '], ['', '', '_'], $dataset[1] ?? '')])), -140);
                foreach (glob($directory.'/e2e/artifacts/*') ?: [] as $artifact) {
                    if (str_starts_with(basename($artifact), 'failure-'.$caller.'-') || str_starts_with(basename($artifact), $caller.'-')) {
                        $row['attachments'][] = ['name' => basename($artifact), 'exists' => true, 'href' => relativeLink($artifact, $output)];
                    }
                }
            }
            $case = mapping($row['file'].' '.$row['name'], $mappingInventory, $kind);
            $run['rows'][] = $row + ['kind' => $kind, 'framework' => $framework, 'case' => $case, 'source' => $phase['source'] ?? $meta['source'],
                'phaseStartedAt' => $phase['startedAt'], 'phaseFinishedAt' => $phase['finishedAt'] ?? null];
            if ($case === null) {
                $run['warnings'][] = 'Belum dipetakan: '.$row['name'];
            }
        }
    }
    foreach ($meta['inventory']['cases'] as $case) {
        foreach ($case['layers'] as $kind => $coverage) {
            if ($coverage === 'not_applicable') {
                continue;
            }
            $found = array_filter($run['rows'], fn ($row) => $row['kind'] === $kind && ($row['case']['key'] ?? null) === $case['key']);
            if ($found === []) {
                $run['missing'][] = ['case' => $case, 'kind' => $kind];
            }
        }
    }
    $run['counts'] = array_fill_keys(['passed', 'failed', 'error', 'skipped'], 0);
    $run['countsByKind'] = array_fill_keys(['unit', 'integration', 'e2e'], array_fill_keys(['passed', 'failed', 'error', 'skipped'], 0));
    foreach ($run['rows'] as $row) {
        $run['counts'][$row['status']]++;
        $run['countsByKind'][$row['kind']][$row['status']]++;
    }
    $run['distinctTc'] = count(array_unique(array_filter(array_map(fn ($row) => $row['case']['key'] ?? null, $run['rows']))));
    $runs[] = $run;
}
$latest = [];
$inventory = [];
foreach ($runs as $run) {
    foreach ($run['metadata']['inventory']['cases'] as $case) {
        $inventory[$case['key']] = $case;
    }
    foreach ($run['rows'] as $row) {
        $key = $row['kind'].'|'.$row['framework'].'|'.$row['file'].'|'.$row['name'];
        if (! isset($latest[$key]) || strcmp($row['phaseStartedAt'], $latest[$key]['phaseStartedAt']) > 0) {
            $latest[$key] = $row + ['runId' => $run['metadata']['id']];
        }
    }
}
$latestCounts = array_fill_keys(['unit', 'integration', 'e2e'], array_fill_keys(['passed', 'failed', 'error', 'skipped'], 0));
foreach ($latest as $row) {
    $latestCounts[$row['kind']][$row['status']]++;
}
$latestMissing = [];
foreach ($inventory as $case) {
    foreach ($case['layers'] as $kind => $coverage) {
        if ($coverage !== 'not_applicable' && ! array_filter($latest, fn ($row) => $row['kind'] === $kind && ($row['case']['key'] ?? null) === $case['key'])) {
            $latestMissing[] = ['case' => $case['key'], 'kind' => $kind];
        }
    }
}
$data = ['generatedAt' => gmdate(DATE_ATOM), 'runs' => $runs,
    'latest' => ['label' => 'Hasil terbaru per skenario dari beberapa eksekusi; bukan satu eksekusi.',
        'rows' => array_values($latest), 'countsByKind' => $latestCounts, 'missingCoverage' => $latestMissing,
        'distinctTc' => count(array_unique(array_filter(array_map(fn ($row) => $row['case']['key'] ?? null, $latest))))]];
$json = json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
$html = str_replace('<!--REPORT_DATA-->', $json, file_get_contents(__DIR__.'/template.html'));
file_put_contents($output, $html);
unset($json, $html);
file_put_contents(dirname($output).'/report-data.json', json_encode($data, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
fwrite(STDOUT, 'HTML '.$output.PHP_EOL);
