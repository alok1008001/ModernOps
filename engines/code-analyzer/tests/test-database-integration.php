<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\DatabaseIntelligenceEngine;

try {
    $samples = dirname(__DIR__, 3) . '/samples';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $engine = new DatabaseIntelligenceEngine();

    $projects = [
        'legacy-php' => [
            'analyzed_files' => 3,
            'model_mappings' => 1,
        ],

        'database-php' => [
            'analyzed_files' => 4,
            'total_tables' => 3,
            'model_mappings' => 3,
            'sql_string_candidates' => 5,
        ],

        'query-php' => [
            'analyzed_files' => 3,
            'total_tables' => 10,
            'database_call_candidates' => 14,
        ],

        'relationship-php' => [
            'analyzed_files' => 5,
            'total_tables' => 6,
            'total_models' => 5,
            'relationship_candidates' => 8,
        ],

        'join-php' => [
            'analyzed_files' => 3,
            'total_tables' => 16,
            'join_candidates' => 9,
        ],

        'schema-php' => [
            'analyzed_files' => 3,
            'total_tables' => 3,
            'schema_operations' => 7,
            'column_definitions' => 24,
            'foreign_keys' => 2,
            'indexes' => 2,
        ],
    ];

    foreach (
        $projects as $project => $expected
    ) {
        $scan = $scanner->scan(
            $samples . '/' . $project
        );

        if ($scan['skipped'] !== []) {
            throw new RuntimeException(
                'Unexpected skipped files: ' . $project
            );
        }

        $results = [];

        foreach ($scan['files'] as $file) {
            $ast = $parser->parse(
                $file['absolute_path']
            );

            $results[] = $engine->analyze(
                $ast,
                $file['relative_path']
            );

            unset($ast);
        }

        $report = $engine->aggregate(
            $results
        );

        foreach ($expected as $key => $value) {
            $actual = $report['summary'][$key] ?? null;

            if ($actual !== $value) {
                throw new RuntimeException(
                    $project . ': ' . $key .
                    ' expected ' . $value .
                    ', received ' .
                    var_export($actual, true)
                );
            }
        }

        if (
            count($report['tables']) !==
            count(array_unique($report['tables']))
        ) {
            throw new RuntimeException(
                'Duplicate table references.'
            );
        }

        echo $project . ': PASSED' . PHP_EOL;
    }

    // Empty project handling.
    $empty = $engine->aggregate([]);

    foreach ($empty['summary'] as $value) {
        if ($value !== 0) {
            throw new RuntimeException(
                'Empty report validation failed.'
            );
        }
    }

    echo "Empty report handling: PASSED"
        . PHP_EOL;

    echo PHP_EOL;

    echo "Unified database intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Integration test failed: " .
        $exception->getMessage() .
        PHP_EOL
    );

    exit(1);
}
