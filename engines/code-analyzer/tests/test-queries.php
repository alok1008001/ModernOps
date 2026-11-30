<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\QueryAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/query-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new QueryAnalyzer();

    $scanResult = $scanner->scan($root);

    $queries = [];
    $tables = [];
    $operations = [];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $queries = array_merge(
            $queries,
            $result['queries']
        );

        $tables = array_merge(
            $tables,
            $result['tables']
        );

        foreach (
            $result['summary']['operations']
            as $operation => $count
        ) {
            $operations[$operation] =
                ($operations[$operation] ?? 0)
                + $count;
        }
    }

    $tables = array_values(
        array_unique($tables)
    );

    sort($tables);
    ksort($operations);

    $expectedTables = [
        'customers',
        'departments',
        'employees',
        'invoices',
        'orders',
        'payments',
        'products',
        'projects',
        'tasks',
        'users',
    ];

    $expectedOperations = [
        'INSERT' => 1,
        'SELECT' => 7,
        'TABLE_REFERENCE' => 3,
        'UNKNOWN' => 1,
        'UPDATE' => 2,
    ];

    if (
        count($scanResult['files']) !== 3 ||
        count($scanResult['skipped']) !== 0 ||
        count($queries) !== 14 ||
        $tables !== $expectedTables ||
        $operations !== $expectedOperations
    ) {
        throw new RuntimeException(
            'Query summary validation failed.'
        );
    }

    $technologies = array_values(
        array_unique(
            array_column($queries, 'technology')
        )
    );

    sort($technologies);

    $expectedTechnologies = [
        'codeigniter_style',
        'laravel',
        'mysqli',
        'mysqli_style',
        'pdo_style',
    ];

    if ($technologies !== $expectedTechnologies) {
        throw new RuntimeException(
            'Technology detection failed.'
        );
    }

    $dynamicQueries = 0;

    foreach ($queries as $query) {
        if (
            $query['execution_confirmed'] !== false ||
            $query['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Query evidence validation failed.'
            );
        }

        if (
            $query['operation'] === 'UNKNOWN' &&
            $query['table'] === null
        ) {
            $dynamicQueries++;
        }
    }

    if ($dynamicQueries !== 1) {
        throw new RuntimeException(
            'Dynamic query handling failed.'
        );
    }

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),
            'total_queries' => count($queries),
            'total_tables' => count($tables),
            'operations' => $operations,
        ],

        'technologies' => $technologies,

        'tables' => $tables,

        'queries' => $queries,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Laravel detection: PASSED" . PHP_EOL;
    echo "CodeIgniter detection: PASSED" . PHP_EOL;
    echo "PDO-style detection: PASSED" . PHP_EOL;
    echo "MySQLi detection: PASSED" . PHP_EOL;
    echo "Table resolution: PASSED" . PHP_EOL;
    echo "Dynamic query handling: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Advanced query intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Query test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
