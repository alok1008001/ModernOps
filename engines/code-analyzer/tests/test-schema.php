<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\SchemaAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/schema-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new SchemaAnalyzer();

    $scanResult = $scanner->scan($root);

    $definitions = [];
    $tables = [];
    $operations = [];

    $columnCount = 0;
    $foreignKeyCount = 0;
    $indexCount = 0;

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $definitions = array_merge(
            $definitions,
            $result['definitions']
        );

        $tables = array_merge(
            $tables,
            $result['tables']
        );

        $columnCount +=
            $result['summary']['column_definitions'];

        $foreignKeyCount +=
            $result['summary']['foreign_keys'];

        $indexCount +=
            $result['summary']['indexes'];

        foreach (
            $result['summary']['operations']
            as $operation => $count
        ) {
            $operations[$operation] =
                ($operations[$operation] ?? 0) + $count;
        }
    }

    $tables = array_values(array_unique($tables));

    sort($tables);
    ksort($operations);

    $expectedOperations = [
        'ALTER_TABLE' => 1,
        'CREATE_TABLE' => 3,
        'DROP_TABLE' => 3,
    ];

    if (
        count($scanResult['files']) !== 3 ||
        count($scanResult['skipped']) !== 0 ||
        $tables !== ['orders', 'products', 'users'] ||
        count($definitions) !== 7 ||
        $columnCount !== 24 ||
        $foreignKeyCount !== 2 ||
        $indexCount !== 2 ||
        $operations !== $expectedOperations
    ) {
        throw new RuntimeException(
            'Schema summary validation failed.'
        );
    }

    $columnsByTable = [];
    $foreignKeys = [];
    $indexes = [];

    foreach ($definitions as $definition) {
        if (
            $definition['runtime_confirmed'] !== false ||
            $definition['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Schema evidence validation failed.'
            );
        }

        $table = $definition['table'];

        foreach ($definition['columns'] as $column) {
            $columnsByTable[$table][$column['name']] =
                $column;
        }

        foreach ($definition['foreign_keys'] as $key) {
            $foreignKeys[] = $key;
        }

        foreach ($definition['indexes'] as $index) {
            $indexes[] = $index;
        }
    }

    if (
        $columnsByTable['users']['id']['primary_key']
            !== true ||
        $columnsByTable['users']['email']['unique']
            !== true ||
        $columnsByTable['users']['name']['length']
            !== 150 ||
        $columnsByTable['users']['active']['has_default']
            !== true ||
        $columnsByTable['users']['phone']['nullable']
            !== true ||
        $columnsByTable['products']['price']['precision']
            !== 10 ||
        $columnsByTable['products']['price']['scale']
            !== 2 ||
        $columnsByTable['products']['description']['nullable']
            !== true
    ) {
        throw new RuntimeException(
            'Column validation failed.'
        );
    }

    if (
        !isset(
            $columnsByTable['users']['created_at'],
            $columnsByTable['users']['updated_at'],
            $columnsByTable['users']['deleted_at']
        )
    ) {
        throw new RuntimeException(
            'Timestamp detection failed.'
        );
    }

    $expectedForeignKeys = [
        'user_id' => 'users',
        'product_id' => 'products',
    ];

    foreach ($foreignKeys as $key) {
        $column = $key['columns'][0] ?? null;

        if (
            $column === null ||
            !isset($expectedForeignKeys[$column]) ||
            $key['referenced_table']
                !== $expectedForeignKeys[$column] ||
            $key['referenced_columns'] !== ['id']
        ) {
            throw new RuntimeException(
                'Foreign key validation failed.'
            );
        }

        unset($expectedForeignKeys[$column]);
    }

    if ($expectedForeignKeys !== []) {
        throw new RuntimeException(
            'Missing foreign keys.'
        );
    }

    $compositeIndexFound = false;

    foreach ($indexes as $index) {
        if (
            $index['type'] === 'index' &&
            $index['columns'] === ['user_id', 'status']
        ) {
            $compositeIndexFound = true;
        }
    }

    if (!$compositeIndexFound) {
        throw new RuntimeException(
            'Composite index detection failed.'
        );
    }

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),
            'total_tables' => count($tables),
            'schema_operations' => count($definitions),
            'column_definitions' => $columnCount,
            'foreign_keys' => $foreignKeyCount,
            'indexes' => $indexCount,
            'operations' => $operations,
        ],

        'tables' => $tables,

        'definitions' => $definitions,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Table discovery: PASSED" . PHP_EOL;
    echo "Column detection: PASSED" . PHP_EOL;
    echo "Data type detection: PASSED" . PHP_EOL;
    echo "Primary key detection: PASSED" . PHP_EOL;
    echo "Foreign key detection: PASSED" . PHP_EOL;
    echo "Index detection: PASSED" . PHP_EOL;
    echo "Nullable detection: PASSED" . PHP_EOL;
    echo "Default presence detection: PASSED" . PHP_EOL;
    echo "Timestamp detection: PASSED" . PHP_EOL;
    echo "Schema intelligence test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Schema test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
