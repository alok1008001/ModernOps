<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\DatabaseAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/database-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $analyzer = new DatabaseAnalyzer();

    $scanResult = $scanner->scan($root);

    $tables = [];
    $mappings = [];
    $queries = [];

    $operations = [
        'SELECT' => 0,
        'INSERT' => 0,
        'UPDATE' => 0,
        'DELETE' => 0,
        'CREATE' => 0,
        'ALTER' => 0,
        'DROP' => 0,
        'TRUNCATE' => 0,
        'REPLACE' => 0,
    ];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $tables = array_merge(
            $tables,
            $result['tables']
        );

        $mappings = array_merge(
            $mappings,
            $result['model_mappings']
        );

        $queries = array_merge(
            $queries,
            $result['query_candidates']
        );

        foreach (
            $result['summary']['operations']
            as $operation => $count
        ) {
            $operations[$operation] += $count;
        }
    }

    $tables = array_values(
        array_unique($tables)
    );

    sort($tables);

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),

            'total_tables' => count($tables),

            'model_mappings' => count($mappings),

            'query_candidates' => count($queries),

            'operations' => $operations,
        ],

        'tables' => $tables,

        'model_mappings' => $mappings,

        'query_candidates' => $queries,
    ];

    echo "ModernOps Database Intelligence"
        . PHP_EOL;

    echo "==============================="
        . PHP_EOL;

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    if (
        count($scanResult['files']) !== 4 ||
        count($scanResult['skipped']) !== 0 ||
        $tables !== ['orders', 'products', 'users'] ||
        count($mappings) !== 3 ||
        count($queries) !== 5
    ) {
        throw new RuntimeException(
            'Database summary test failed.'
        );
    }

    $expectedMappings = [
        'Sample\Models\UserModel' => 'users',
        'Sample\Models\ProductModel' => 'products',
        'Sample\Models\OrderModel' => 'orders',
    ];

    foreach ($mappings as $mapping) {
        $model = $mapping['model'];

        if (
            !isset($expectedMappings[$model]) ||
            $expectedMappings[$model] !== $mapping['table']
        ) {
            throw new RuntimeException(
                'Incorrect model mapping.'
            );
        }

        if ($mapping['evidence']['start_line'] < 1) {
            throw new RuntimeException(
                'Missing model source evidence.'
            );
        }

        unset($expectedMappings[$model]);
    }

    if ($expectedMappings !== []) {
        throw new RuntimeException(
            'Missing expected model mappings.'
        );
    }

    $expectedOperations = [
        'SELECT' => 1,
        'INSERT' => 1,
        'UPDATE' => 1,
        'DELETE' => 1,
        'CREATE' => 1,
        'ALTER' => 0,
        'DROP' => 0,
        'TRUNCATE' => 0,
        'REPLACE' => 0,
    ];

    if ($operations !== $expectedOperations) {
        throw new RuntimeException(
            'SQL operation test failed.'
        );
    }

    foreach ($queries as $query) {
        if (
            $query['execution_confirmed'] !== false ||
            $query['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Query evidence validation failed.'
            );
        }
    }

    echo PHP_EOL;

    echo "Table discovery: PASSED" . PHP_EOL;

    echo "Model mapping: PASSED" . PHP_EOL;

    echo "SQL operation detection: PASSED" . PHP_EOL;

    echo "Source evidence: PASSED" . PHP_EOL;

    echo "Database intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Database test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
