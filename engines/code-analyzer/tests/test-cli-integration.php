<?php

declare(strict_types=1);

try {
    $engineRoot = dirname(__DIR__);

    $projectRoot = dirname(__DIR__, 3);

    $cli = $engineRoot . '/bin/analyze.php';

    $fixtures = [
        [
            'directory' => 'unified-api-php',
            'section' => 'api',
            'metric' => 'total_endpoints',
            'expected' => 13,
        ],
        [
            'directory' => 'schema-php',
            'section' => 'database',
            'metric' => 'schema_operations',
            'expected' => 7,
        ],
        [
            'directory' => 'legacy-php',
            'section' => 'summary',
            'metric' => 'classes',
            'expected' => 2,
        ],
    ];

    foreach ($fixtures as $fixture) {
        $directory = $projectRoot
            . '/samples/'
            . $fixture['directory'];

        $command = escapeshellarg(PHP_BINARY)
            . ' '
            . escapeshellarg($cli)
            . ' '
            . escapeshellarg($directory);

        $output = [];

        $exitCode = 0;

        exec(
            $command,
            $output,
            $exitCode
        );

        if ($exitCode !== 0) {
            throw new RuntimeException(
                'CLI failed for '
                . $fixture['directory']
                . ' with exit code '
                . $exitCode
            );
        }

        $report = json_decode(
            implode(PHP_EOL, $output),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            $report['engine']['version'] !== '0.5.0' ||
            $report['engine']['schema_version'] !== '1.4'
        ) {
            throw new RuntimeException(
                'Engine version validation failed.'
            );
        }

        foreach ([
            'engine',
            'analysis',
            'framework',
            'summary',
            'architecture',
            'database',
            'api',
            'namespaces',
            'files',
            'errors',
            'skipped',
        ] as $section) {
            if (!array_key_exists($section, $report)) {
                throw new RuntimeException(
                    'Missing report section: '
                    . $section
                );
            }
        }

        if ($report['analysis']['status'] !== 'completed') {
            throw new RuntimeException(
                'Unexpected analysis status.'
            );
        }

        $section = $fixture['section'];

        $metric = $fixture['metric'];

        $actual = $section === 'summary'
            ? ($report['summary'][$metric] ?? null)
            : ($report[$section]['summary'][$metric] ?? null);

        if ($actual !== $fixture['expected']) {
            throw new RuntimeException(
                'Metric mismatch: '
                . $metric
                . '. Expected '
                . $fixture['expected']
                . ', received '
                . json_encode($actual)
            );
        }

        if (
            $report['analysis']['runtime_verified']
                !== false
        ) {
            throw new RuntimeException(
                'Unexpected runtime verification.'
            );
        }

        echo $fixture['directory']
            . ': PASSED'
            . PHP_EOL;
    }

    echo PHP_EOL;

    echo "Engine version validation: PASSED" . PHP_EOL;

    echo "Report schema validation: PASSED" . PHP_EOL;

    echo "Database regression validation: PASSED" . PHP_EOL;

    echo "API integration validation: PASSED" . PHP_EOL;

    echo "CLI integration test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "CLI integration test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
