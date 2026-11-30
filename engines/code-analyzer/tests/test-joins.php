<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\JoinAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/join-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $analyzer = new JoinAnalyzer();

    $scanResult = $scanner->scan($root);

    $joins = [];
    $tables = [];
    $types = [];
    $technologies = [];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $joins = array_merge(
            $joins,
            $result['joins']
        );

        $tables = array_merge(
            $tables,
            $result['tables']
        );

        foreach (
            $result['summary']['join_types']
            as $type => $count
        ) {
            $types[$type] =
                ($types[$type] ?? 0) + $count;
        }
    }

    $tables = array_values(
        array_unique($tables)
    );

    sort($tables);
    ksort($types);

    $expectedTypes = [
        'CROSS' => 1,
        'FULL' => 1,
        'INNER' => 3,
        'LEFT' => 3,
        'RIGHT' => 1,
    ];

    if (
        count($scanResult['files']) !== 3 ||
        count($scanResult['skipped']) !== 0 ||
        count($joins) !== 9 ||
        count($tables) !== 16 ||
        $types !== $expectedTypes
    ) {
        throw new RuntimeException(
            'JOIN summary validation failed.'
        );
    }

    $expected = [
        'users:posts' => 'INNER',
        'orders:customers' => 'LEFT',
        'invoices:payments' => 'RIGHT',
        'products:categories' => 'CROSS',
        'products:inventory' => 'FULL',
        'employees:departments' => 'INNER',
        'projects:tasks' => 'LEFT',
        'applications:candidates' => 'LEFT',
        'users:roles' => 'INNER',
    ];

    foreach ($joins as $join) {
        $key = $join['source_table']
            . ':'
            . $join['joined_table'];

        if (
            !isset($expected[$key]) ||
            $expected[$key] !== $join['join_type']
        ) {
            throw new RuntimeException(
                'Incorrect JOIN: ' . $key
            );
        }

        if (
            $join['runtime_confirmed'] !== false ||
            $join['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'JOIN evidence validation failed.'
            );
        }

        if ($join['join_type'] !== 'CROSS') {
            $left = $join['condition']['left'];

            $right = $join['condition']['right'];

            if (
                $left === null ||
                $right === null ||
                $left['table'] === null ||
                $right['table'] === null ||
                $join['condition']['operator'] !== '='
            ) {
                throw new RuntimeException(
                    'JOIN column resolution failed: '
                    . $key
                );
            }
        }

        $technology = $join['technology'];

        $technologies[$technology] =
            ($technologies[$technology] ?? 0) + 1;

        unset($expected[$key]);
    }

    ksort($technologies);

    if (
        $expected !== [] ||
        $technologies !== [
            'codeigniter_style' => 2,
            'laravel' => 2,
            'raw_sql' => 5,
        ]
    ) {
        throw new RuntimeException(
            'Technology validation failed.'
        );
    }

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),
            'total_joins' => count($joins),
            'total_tables' => count($tables),
            'join_types' => $types,
        ],

        'technologies' => $technologies,

        'tables' => $tables,

        'joins' => $joins,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Raw SQL JOIN detection: PASSED" . PHP_EOL;

    echo "Laravel JOIN detection: PASSED" . PHP_EOL;

    echo "CodeIgniter JOIN detection: PASSED" . PHP_EOL;

    echo "Table alias resolution: PASSED" . PHP_EOL;

    echo "JOIN column resolution: PASSED" . PHP_EOL;

    echo "Source evidence: PASSED" . PHP_EOL;

    echo "SQL JOIN intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "JOIN test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
