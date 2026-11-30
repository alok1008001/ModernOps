<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class SchemaAnalyzer
{
    private NodeFinder $nodeFinder;

    private const COLUMN_TYPES = [
        'id' => 'big_integer',
        'increments' => 'integer',
        'bigincrements' => 'big_integer',
        'string' => 'varchar',
        'char' => 'char',
        'text' => 'text',
        'mediumtext' => 'medium_text',
        'longtext' => 'long_text',
        'integer' => 'integer',
        'biginteger' => 'big_integer',
        'smallinteger' => 'small_integer',
        'tinyinteger' => 'tiny_integer',
        'unsignedinteger' => 'unsigned_integer',
        'unsignedbiginteger' => 'unsigned_big_integer',
        'boolean' => 'boolean',
        'decimal' => 'decimal',
        'float' => 'float',
        'double' => 'double',
        'date' => 'date',
        'datetime' => 'datetime',
        'timestamp' => 'timestamp',
        'time' => 'time',
        'json' => 'json',
        'jsonb' => 'jsonb',
        'uuid' => 'uuid',
        'ulid' => 'ulid',
        'enum' => 'enum',
        'binary' => 'binary',
        'foreignid' => 'unsigned_big_integer',
        'foreignuuid' => 'uuid',
        'foreignulid' => 'ulid',
    ];

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $definitions = [];

        $calls = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Expr\StaticCall::class
        );

        foreach ($calls as $call) {
            $definition = $this->analyzeSchemaCall(
                $call,
                $file
            );

            if ($definition !== null) {
                $definitions[] = $definition;
            }
        }

        $tables = [];
        $columns = 0;
        $foreignKeys = 0;
        $indexes = 0;
        $operations = [];

        foreach ($definitions as $definition) {
            if ($definition['table'] !== null) {
                $tables[] = $definition['table'];
            }

            $columns += count(
                $definition['columns']
            );

            $foreignKeys += count(
                $definition['foreign_keys']
            );

            $indexes += count(
                $definition['indexes']
            );

            $operation = $definition['operation'];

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
                'total_tables' => count($tables),
                'schema_operations' =>
                    count($definitions),
                'column_definitions' => $columns,
                'foreign_keys' => $foreignKeys,
                'indexes' => $indexes,
                'operations' => $operations,
            ],

            'tables' => $tables,

            'definitions' => $definitions,
        ];
    }

    private function analyzeSchemaCall(
        Node\Expr\StaticCall $call,
        string $file
    ): ?array {
        if (
            !$call->class instanceof Node\Name ||
            !$call->name instanceof Node\Identifier ||
            $call->isFirstClassCallable()
        ) {
            return null;
        }

        $class = strtolower(
            ltrim($call->class->toString(), '\\')
        );

        if (!in_array($class, [
            'schema',
            'illuminate\support\facades\schema',
        ], true)) {
            return null;
        }

        $method = strtolower(
            $call->name->toString()
        );

        $operation = match ($method) {
            'create' => 'CREATE_TABLE',
            'table' => 'ALTER_TABLE',
            'drop', 'dropifexists' => 'DROP_TABLE',
            default => null,
        };

        if ($operation === null) {
            return null;
        }

        $arguments = $call->getArgs();

        $table = $this->identifierArgument(
            $arguments,
            0
        );

        $definition = [
            'technology' => 'laravel_style',
            'operation' => $operation,
            'table' => $table,
            'columns' => [],
            'foreign_keys' => [],
            'indexes' => [],
            'runtime_confirmed' => false,

            'evidence' => $this->evidence(
                $call,
                $file,
                'ast_schema_call'
            ),
        ];

        $callback = $arguments[1]->value ?? null;

        if (
            !$callback instanceof Node\Expr\Closure ||
            $operation === 'DROP_TABLE'
        ) {
            return $definition;
        }

        $parameter = $callback->params[0]->var ?? null;

        if (
            !$parameter instanceof Node\Expr\Variable ||
            !is_string($parameter->name)
        ) {
            return $definition;
        }

        $blueprintVariable = $parameter->name;

        // Only inspect direct expression statements.
        foreach ($callback->stmts as $statement) {
            if (
                !$statement instanceof Node\Stmt\Expression ||
                !$statement->expr instanceof Node\Expr\MethodCall
            ) {
                continue;
            }

            $chain = $this->resolveChain(
                $statement->expr,
                $blueprintVariable
            );

            if ($chain === []) {
                continue;
            }

            $this->processChain(
                $chain,
                $definition,
                $file
            );
        }

        return $definition;
    }

    private function resolveChain(
        Node\Expr\MethodCall $call,
        string $variable
    ): array {
        $chain = [];
        $current = $call;

        for ($depth = 0; $depth < 32; $depth++) {
            if (
                !$current instanceof Node\Expr\MethodCall ||
                !$current->name instanceof Node\Identifier ||
                $current->isFirstClassCallable()
            ) {
                return [];
            }

            $arguments = $current->getArgs();

            foreach ($arguments as $argument) {
                if (
                    $argument->unpack ||
                    $argument->name !== null
                ) {
                    return [];
                }
            }

            $chain[] = [
                'method' => strtolower(
                    $current->name->toString()
                ),

                'arguments' => $arguments,

                'node' => $current,
            ];

            $receiver = $current->var;

            if (
                $receiver instanceof Node\Expr\Variable &&
                $receiver->name === $variable
            ) {
                return array_reverse($chain);
            }

            $current = $receiver;
        }

        return [];
    }

    private function processChain(
        array $chain,
        array &$definition,
        string $file
    ): void {
        $base = $chain[0];

        $method = $base['method'];

        $arguments = $base['arguments'];

        $modifiers = array_slice($chain, 1);

        if (isset(self::COLUMN_TYPES[$method])) {
            $column = $this->identifierArgument(
                $arguments,
                0
            );

            if ($column === null && $method === 'id') {
                $column = 'id';
            }

            if ($column === null) {
                return;
            }

            $result = [
                'name' => $column,

                'data_type' =>
                    self::COLUMN_TYPES[$method],

                'declared_type' => $method,

                'nullable' => false,

                'primary_key' => in_array(
                    $method,
                    ['id', 'increments', 'bigincrements'],
                    true
                ),

                'auto_increment' => in_array(
                    $method,
                    ['id', 'increments', 'bigincrements'],
                    true
                ),

                'unique' => false,

                'unsigned' => in_array(
                    $method,
                    [
                        'id',
                        'increments',
                        'bigincrements',
                        'unsignedinteger',
                        'unsignedbiginteger',
                        'foreignid',
                    ],
                    true
                ),

                'has_default' => false,

                'length' => in_array(
                    $method,
                    ['string', 'char'],
                    true
                ) ? $this->integerArgument(
                    $arguments,
                    1
                ) : null,

                'precision' => $method === 'decimal'
                    ? $this->integerArgument($arguments, 1)
                    : null,

                'scale' => $method === 'decimal'
                    ? $this->integerArgument($arguments, 2)
                    : null,

                'evidence' => $this->evidence(
                    $base['node'],
                    $file,
                    'ast_column_definition'
                ),
            ];

            foreach ($modifiers as $modifier) {
                switch ($modifier['method']) {
                    case 'nullable':
                        $result['nullable'] =
                            $this->booleanArgument(
                                $modifier['arguments']
                            );
                        break;

                    case 'unique':
                        $result['unique'] = true;

                        $definition['indexes'][] = [
                            'type' => 'unique',
                            'columns' => [$column],
                            'evidence' => $this->evidence(
                                $modifier['node'],
                                $file,
                                'ast_column_index'
                            ),
                        ];
                        break;

                    case 'primary':
                        $result['primary_key'] = true;
                        break;

                    case 'unsigned':
                        $result['unsigned'] =
                            $this->booleanArgument(
                                $modifier['arguments']
                            );
                        break;

                    case 'default':
                    case 'usecurrent':
                        $result['has_default'] = true;
                        break;

                    case 'index':
                        $definition['indexes'][] = [
                            'type' => 'index',
                            'columns' => [$column],
                            'evidence' => $this->evidence(
                                $modifier['node'],
                                $file,
                                'ast_column_index'
                            ),
                        ];
                        break;

                    case 'constrained':
                        if (in_array($method, [
                            'foreignid',
                            'foreignuuid',
                            'foreignulid',
                        ], true)) {
                            $definition['foreign_keys'][] = [
                                'columns' => [$column],

                                'referenced_table' =>
                                    $this->identifierArgument(
                                        $modifier['arguments'],
                                        0
                                    ),

                                'referenced_columns' => [
                                    $this->identifierArgument(
                                        $modifier['arguments'],
                                        1
                                    ) ?? 'id',
                                ],

                                'evidence' => $this->evidence(
                                    $modifier['node'],
                                    $file,
                                    'ast_foreign_constraint'
                                ),
                            ];
                        }
                        break;
                }
            }

            $definition['columns'][] = $result;

            return;
        }

        if (in_array($method, [
            'timestamps',
            'timestampstz',
            'softdeletes',
            'softdeletestz',
        ], true)) {
            $names = str_starts_with($method, 'timestamps')
                ? ['created_at', 'updated_at']
                : [
                    $this->identifierArgument(
                        $arguments,
                        0
                    ) ?? 'deleted_at',
                ];

            foreach ($names as $name) {
                $definition['columns'][] = [
                    'name' => $name,
                    'data_type' => 'timestamp',
                    'declared_type' => $method,
                    'nullable' => true,
                    'primary_key' => false,
                    'auto_increment' => false,
                    'unique' => false,
                    'unsigned' => false,
                    'has_default' => false,
                    'length' => null,
                    'precision' => null,
                    'scale' => null,

                    'evidence' => $this->evidence(
                        $base['node'],
                        $file,
                        'ast_timestamp_definition'
                    ),
                ];
            }

            return;
        }

        if (in_array($method, [
            'primary',
            'unique',
            'index',
            'fulltext',
            'spatialindex',
        ], true)) {
            $columns = $this->columnArguments(
                $arguments,
                0
            );

            if ($columns !== []) {
                $definition['indexes'][] = [
                    'type' => $method,
                    'columns' => $columns,

                    'evidence' => $this->evidence(
                        $base['node'],
                        $file,
                        'ast_index_definition'
                    ),
                ];
            }

            return;
        }

        if ($method === 'foreign') {
            $columns = $this->columnArguments(
                $arguments,
                0
            );

            if ($columns === []) {
                return;
            }

            $referencedTable = null;
            $referencedColumns = [];

            foreach ($modifiers as $modifier) {
                if ($modifier['method'] === 'references') {
                    $referencedColumns =
                        $this->columnArguments(
                            $modifier['arguments'],
                            0
                        );
                }

                if ($modifier['method'] === 'on') {
                    $referencedTable =
                        $this->identifierArgument(
                            $modifier['arguments'],
                            0
                        );
                }
            }

            $definition['foreign_keys'][] = [
                'columns' => $columns,

                'referenced_table' =>
                    $referencedTable,

                'referenced_columns' =>
                    $referencedColumns,

                'evidence' => $this->evidence(
                    $base['node'],
                    $file,
                    'ast_foreign_key_definition'
                ),
            ];
        }
    }

    private function identifierArgument(
        array $arguments,
        int $index
    ): ?string {
        $argument = $arguments[$index] ?? null;

        if (
            !$argument instanceof Node\Arg ||
            $argument->unpack ||
            $argument->name !== null ||
            !$argument->value instanceof Node\Scalar\String_
        ) {
            return null;
        }

        $value = $argument->value->value;

        return preg_match(
            '/^[a-zA-Z_][a-zA-Z0-9_]*$/D',
            $value
        ) === 1 ? $value : null;
    }

    private function integerArgument(
        array $arguments,
        int $index
    ): ?int {
        $value = $arguments[$index]->value ?? null;

        return $value instanceof Node\Scalar\Int_
            ? $value->value
            : null;
    }

    private function booleanArgument(
        array $arguments
    ): ?bool {
        if ($arguments === []) {
            return true;
        }

        $value = $arguments[0]->value ?? null;

        if ($value instanceof Node\Expr\ConstFetch) {
            return match (
                strtolower($value->name->toString())
            ) {
                'true' => true,
                'false' => false,
                default => null,
            };
        }

        return null;
    }

    private function columnArguments(
        array $arguments,
        int $index
    ): array {
        $single = $this->identifierArgument(
            $arguments,
            $index
        );

        if ($single !== null) {
            return [$single];
        }

        $value = $arguments[$index]->value ?? null;

        if (!$value instanceof Node\Expr\Array_) {
            return [];
        }

        $columns = [];

        foreach ($value->items as $item) {
            if (
                $item === null ||
                $item->unpack ||
                !$item->value instanceof Node\Scalar\String_
            ) {
                return [];
            }

            $column = $item->value->value;

            if (preg_match(
                '/^[a-zA-Z_][a-zA-Z0-9_]*$/D',
                $column
            ) !== 1) {
                return [];
            }

            $columns[] = $column;
        }

        return $columns;
    }

    private function evidence(
        Node $node,
        string $file,
        string $method
    ): array {
        return [
            'file' => $file,
            'start_line' => $node->getStartLine(),
            'end_line' => $node->getEndLine(),
            'detection_method' => $method,
        ];
    }
}
