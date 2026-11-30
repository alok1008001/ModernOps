<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class DatabaseAnalyzer
{
    private NodeFinder $nodeFinder;

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $mappings = $this->detectModelTables(
            $ast,
            $file
        );

        $queries = $this->detectRawQueries(
            $ast,
            $file
        );

        $tables = array_column(
            $mappings,
            'table'
        );

        $tables = array_values(
            array_unique($tables)
        );

        sort($tables);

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

        foreach ($queries as $query) {
            $operations[$query['operation']]++;
        }

        return [
            'summary' => [
                'total_tables' => count($tables),

                'model_mappings' => count($mappings),

                'query_candidates' => count($queries),

                'operations' => $operations,
            ],

            'tables' => $tables,

            'model_mappings' => $mappings,

            'query_candidates' => $queries,
        ];
    }

    private function detectModelTables(
        array $ast,
        string $file
    ): array {
        $results = [];

        $classes = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Stmt\Class_::class
        );

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $className = $class->name->toString();

            $fullyQualifiedName =
                isset($class->namespacedName)
                    ? $class->namespacedName->toString()
                    : $className;

            foreach ($class->getProperties() as $property) {
                if ($property->isStatic()) {
                    continue;
                }

                foreach ($property->props as $item) {
                    $propertyName =
                        $item->name->toString();

                    if ($propertyName !== 'table') {
                        continue;
                    }

                    if (
                        !$item->default
                            instanceof Node\Scalar\String_
                    ) {
                        continue;
                    }

                    $table = $item->default->value;

                    if (!$this->isValidTableName($table)) {
                        continue;
                    }

                    $results[] = [
                        'model' => $fullyQualifiedName,

                        'table' => $table,

                        'property' => $propertyName,

                        'confidence' => 'medium',

                        'evidence' => [
                            'file' => $file,

                            'start_line' =>
                                $item->getStartLine(),

                            'end_line' =>
                                $item->getEndLine(),

                            'detection_method' =>
                                'ast_table_property',
                        ],
                    ];
                }
            }
        }

        return $results;
    }

    private function detectRawQueries(
        array $ast,
        string $file
    ): array {
        $results = [];

        $strings = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Scalar\String_::class
        );

        foreach ($strings as $string) {
            $value = trim($string->value);

            if ($value === '') {
                continue;
            }

            $operation = $this->detectOperation(
                $value
            );

            if ($operation === null) {
                continue;
            }

            $results[] = [
                'operation' => $operation,

                'confidence' => 'low',

                'execution_confirmed' => false,

                'evidence' => [
                    'file' => $file,

                    'start_line' =>
                        $string->getStartLine(),

                    'end_line' =>
                        $string->getEndLine(),

                    'detection_method' =>
                        'ast_sql_string_candidate',
                ],
            ];
        }

        return $results;
    }

    private function detectOperation(
        string $value
    ): ?string {
        $patterns = [
            'SELECT' =>
                '/^SELECT\s+.+\s+FROM\s+\S+/is',

            'INSERT' =>
                '/^INSERT\s+INTO\s+\S+/i',

            'UPDATE' =>
                '/^UPDATE\s+\S+\s+SET\s+/i',

            'DELETE' =>
                '/^DELETE\s+FROM\s+\S+/i',

            'CREATE' =>
                '/^CREATE\s+TABLE\s+/i',

            'ALTER' =>
                '/^ALTER\s+TABLE\s+/i',

            'DROP' =>
                '/^DROP\s+TABLE\s+/i',

            'TRUNCATE' =>
                '/^TRUNCATE\s+(?:TABLE\s+)?\S+/i',

            'REPLACE' =>
                '/^REPLACE\s+INTO\s+\S+/i',
        ];

        foreach ($patterns as $operation => $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return $operation;
            }
        }

        return null;
    }

    private function isValidTableName(
        string $table
    ): bool {
        return preg_match(
            '/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/D',
            $table
        ) === 1;
    }
}
