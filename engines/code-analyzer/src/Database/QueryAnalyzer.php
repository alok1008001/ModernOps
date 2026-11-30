<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class QueryAnalyzer
{
    private NodeFinder $nodeFinder;

    private const BUILDER_OPERATIONS = [
        'get' => 'SELECT',
        'first' => 'SELECT',
        'find' => 'SELECT',
        'select' => 'SELECT',
        'insert' => 'INSERT',
        'insertbatch' => 'INSERT',
        'update' => 'UPDATE',
        'updatebatch' => 'UPDATE',
        'delete' => 'DELETE',
        'truncate' => 'TRUNCATE',
        'countallresults' => 'SELECT',
        'count' => 'SELECT',
    ];

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $queries = [];

        $nodes = $this->nodeFinder->find(
            $ast,
            static function (Node $node): bool {
                return $node instanceof Node\Expr\MethodCall
                    || $node instanceof Node\Expr\StaticCall
                    || $node instanceof Node\Expr\FuncCall;
            }
        );

        foreach ($nodes as $node) {
            $query = null;

            if ($node instanceof Node\Expr\StaticCall) {
                $query = $this->analyzeStaticCall(
                    $node,
                    $file
                );
            } elseif ($node instanceof Node\Expr\MethodCall) {
                $query = $this->analyzeMethodCall(
                    $node,
                    $file
                );
            } elseif ($node instanceof Node\Expr\FuncCall) {
                $query = $this->analyzeFunctionCall(
                    $node,
                    $file
                );
            }

            if ($query !== null) {
                $queries[] = $query;
            }
        }

        $tables = [];

        $operations = [];

        foreach ($queries as $query) {
            if ($query['table'] !== null) {
                $tables[] = $query['table'];
            }

            $operation = $query['operation'];

            $operations[$operation] =
                ($operations[$operation] ?? 0) + 1;
        }

        $tables = array_values(
            array_unique($tables)
        );

        sort($tables);
        ksort($operations);

        return [
            'summary' => [
                'total_queries' => count($queries),
                'total_tables' => count($tables),
                'operations' => $operations,
            ],

            'tables' => $tables,

            'queries' => $queries,
        ];
    }

    private function analyzeStaticCall(
        Node\Expr\StaticCall $node,
        string $file
    ): ?array {
        if (
            !$node->class instanceof Node\Name ||
            !$node->name instanceof Node\Identifier
        ) {
            return null;
        }

        $class = strtolower(
            ltrim($node->class->toString(), '\\')
        );

        $method = strtolower(
            $node->name->toString()
        );

        if (!in_array($class, [
            'db',
            'illuminate\support\facades\db',
        ], true)) {
            return null;
        }

        if ($method === 'table') {
            return $this->buildQuery(
                'laravel',
                'table_reference',
                'TABLE_REFERENCE',
                $this->getTableArgument($node),
                $node,
                $file,
                'medium'
            );
        }

        $operations = [
            'select' => 'SELECT',
            'insert' => 'INSERT',
            'update' => 'UPDATE',
            'delete' => 'DELETE',
            'statement' => 'UNKNOWN',
            'unprepared' => 'UNKNOWN',
        ];

        if (!isset($operations[$method])) {
            return null;
        }

        $sql = $this->getStringArgument($node);

        return $this->buildQuery(
            'laravel',
            'raw_sql_call',
            $this->detectSqlOperation($sql)
                ?? $operations[$method],
            $this->extractSqlTable($sql),
            $node,
            $file,
            'medium'
        );
    }

    private function analyzeMethodCall(
        Node\Expr\MethodCall $node,
        string $file
    ): ?array {
        if (!$node->name instanceof Node\Identifier) {
            return null;
        }

        $method = strtolower(
            $node->name->toString()
        );

        $receiver = $node->var;

        // CodeIgniter-style database property.
        if ($this->isDatabaseProperty($receiver)) {
            if ($method === 'table') {
                return $this->buildQuery(
                    'codeigniter_style',
                    'table_reference',
                    'TABLE_REFERENCE',
                    $this->getTableArgument($node),
                    $node,
                    $file,
                    'medium'
                );
            }

            if (in_array($method, [
                'query',
                'simplequery',
            ], true)) {
                $sql = $this->getStringArgument($node);

                return $this->buildQuery(
                    'codeigniter_style',
                    'raw_sql_call',
                    $this->detectSqlOperation($sql)
                        ?? 'UNKNOWN',
                    $this->extractSqlTable($sql),
                    $node,
                    $file,
                    'medium'
                );
            }

            if (isset(self::BUILDER_OPERATIONS[$method])) {
                $tableMethods = [
                    'get',
                    'insert',
                    'insertbatch',
                    'update',
                    'updatebatch',
                    'delete',
                    'truncate',
                ];

                $table = in_array(
                    $method,
                    $tableMethods,
                    true
                ) ? $this->getTableArgument($node) : null;

                return $this->buildQuery(
                    'codeigniter_style',
                    'query_builder_call',
                    self::BUILDER_OPERATIONS[$method],
                    $table,
                    $node,
                    $file,
                    'medium'
                );
            }
        }

        // Resolve chained Laravel or CI4 table calls.
        if (isset(self::BUILDER_OPERATIONS[$method])) {
            $context = $this->resolveBuilderContext(
                $receiver
            );

            if ($context !== null) {
                return $this->buildQuery(
                    $context['technology'],
                    'query_builder_call',
                    self::BUILDER_OPERATIONS[$method],
                    $context['table'],
                    $node,
                    $file,
                    'medium'
                );
            }
        }

        // PDO/MySQLi-style object calls.
        if (
            $receiver instanceof Node\Expr\Variable &&
            is_string($receiver->name)
        ) {
            $variable = strtolower($receiver->name);

            $technology = match ($variable) {
                'pdo' => 'pdo_style',
                'mysqli' => 'mysqli_style',
                'conn', 'connection' => 'database_style',
                default => null,
            };

            if (
                $technology !== null &&
                in_array($method, [
                    'query',
                    'prepare',
                    'exec',
                ], true)
            ) {
                $sql = $this->getStringArgument($node);

                return $this->buildQuery(
                    $technology,
                    $method === 'prepare'
                        ? 'prepared_statement'
                        : 'raw_sql_call',
                    $this->detectSqlOperation($sql)
                        ?? 'UNKNOWN',
                    $this->extractSqlTable($sql),
                    $node,
                    $file,
                    'low'
                );
            }
        }

        return null;
    }

    private function analyzeFunctionCall(
        Node\Expr\FuncCall $node,
        string $file
    ): ?array {
        if (!$node->name instanceof Node\Name) {
            return null;
        }

        $function = strtolower(
            ltrim($node->name->toString(), '\\')
        );

        $supported = [
            'mysqli_query',
            'mysqli_prepare',
            'mysqli_real_query',
        ];

        if (!in_array($function, $supported, true)) {
            return null;
        }

        $sql = $this->getStringArgument(
            $node,
            1
        );

        return $this->buildQuery(
            'mysqli',
            $function === 'mysqli_prepare'
                ? 'prepared_statement'
                : 'raw_sql_call',
            $this->detectSqlOperation($sql)
                ?? 'UNKNOWN',
            $this->extractSqlTable($sql),
            $node,
            $file,
            'medium'
        );
    }

    private function resolveBuilderContext(
        Node\Expr $receiver
    ): ?array {
        // Limit traversal of long method chains.
        for ($depth = 0; $depth < 32; $depth++) {
            if ($receiver instanceof Node\Expr\StaticCall) {
                if (
                    $receiver->class instanceof Node\Name &&
                    $receiver->name instanceof Node\Identifier
                ) {
                    $class = strtolower(
                        ltrim(
                            $receiver->class->toString(),
                            '\\'
                        )
                    );

                    if (
                        in_array($class, [
                            'db',
                            'illuminate\support\facades\db',
                        ], true) &&
                        strtolower(
                            $receiver->name->toString()
                        ) === 'table'
                    ) {
                        return [
                            'technology' => 'laravel',
                            'table' =>
                                $this->getTableArgument(
                                    $receiver
                                ),
                        ];
                    }
                }

                return null;
            }

            if (!$receiver instanceof Node\Expr\MethodCall) {
                return null;
            }

            if (
                $receiver->name instanceof Node\Identifier &&
                strtolower(
                    $receiver->name->toString()
                ) === 'table' &&
                $this->isDatabaseProperty($receiver->var)
            ) {
                return [
                    'technology' => 'codeigniter_style',
                    'table' =>
                        $this->getTableArgument($receiver),
                ];
            }

            $receiver = $receiver->var;
        }

        return null;
    }

    private function isDatabaseProperty(
        Node\Expr $node
    ): bool {
        return $node instanceof Node\Expr\PropertyFetch
            && $node->var instanceof Node\Expr\Variable
            && $node->var->name === 'this'
            && $node->name instanceof Node\Identifier
            && strtolower(
                $node->name->toString()
            ) === 'db';
    }

    private function getStringArgument(
        Node\Expr\CallLike $node,
        int $index = 0
    ): ?string {
        if ($node->isFirstClassCallable()) {
            return null;
        }

        $arguments = $node->getArgs();

        foreach ($arguments as $argument) {
            if ($argument->unpack || $argument->name !== null) {
                return null;
            }
        }

        $argument = $arguments[$index] ?? null;

        if (
            $argument instanceof Node\Arg &&
            $argument->value instanceof Node\Scalar\String_
        ) {
            return $argument->value->value;
        }

        return null;
    }

    private function getTableArgument(
        Node\Expr\CallLike $node
    ): ?string {
        $table = $this->getStringArgument($node);

        if ($table === null) {
            return null;
        }

        return $this->isValidTableName($table)
            ? $table
            : null;
    }

    private function detectSqlOperation(
        ?string $sql
    ): ?string {
        if ($sql === null) {
            return null;
        }

        if (preg_match(
            '/^\s*(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE|REPLACE)\b/i',
            $sql,
            $matches
        ) === 1) {
            return strtoupper($matches[1]);
        }

        return null;
    }

    private function extractSqlTable(
        ?string $sql
    ): ?string {
        if ($sql === null) {
            return null;
        }

        $identifier =
            '`?[a-zA-Z_][a-zA-Z0-9_]*`?'
            . '(?:\.`?[a-zA-Z_][a-zA-Z0-9_]*`?)?';

        $patterns = [
            '/^\s*SELECT\b.+?\bFROM\s+('
                . $identifier . ')/is',

            '/^\s*INSERT\s+INTO\s+('
                . $identifier . ')/i',

            '/^\s*UPDATE\s+('
                . $identifier . ')\s+SET\b/i',

            '/^\s*DELETE\s+FROM\s+('
                . $identifier . ')/i',

            '/^\s*(?:CREATE|ALTER|DROP)\s+TABLE\s+('
                . $identifier . ')/i',

            '/^\s*TRUNCATE\s+(?:TABLE\s+)?('
                . $identifier . ')/i',

            '/^\s*REPLACE\s+INTO\s+('
                . $identifier . ')/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match(
                $pattern,
                $sql,
                $matches
            ) === 1) {
                $table = str_replace(
                    '`',
                    '',
                    $matches[1]
                );

                if ($this->isValidTableName($table)) {
                    return $table;
                }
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

    private function buildQuery(
        string $technology,
        string $type,
        string $operation,
        ?string $table,
        Node $node,
        string $file,
        string $confidence
    ): array {
        return [
            'technology' => $technology,

            'type' => $type,

            'operation' => $operation,

            'table' => $table,

            'confidence' => $confidence,

            'execution_confirmed' => false,

            'evidence' => [
                'file' => $file,

                'start_line' => $node->getStartLine(),

                'end_line' => $node->getEndLine(),

                'detection_method' =>
                    'ast_database_call_candidate',
            ],
        ];
    }
}
