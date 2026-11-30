<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class JoinAnalyzer
{
    private NodeFinder $nodeFinder;

    private const IDENTIFIER =
        '[a-zA-Z_][a-zA-Z0-9_]*';

    private const BUILDER_METHODS = [
        'join' => 'INNER',
        'leftjoin' => 'LEFT',
        'rightjoin' => 'RIGHT',
        'crossjoin' => 'CROSS',
    ];

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $joins = [];

        $strings = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Scalar\String_::class
        );

        foreach ($strings as $string) {
            foreach (
                $this->analyzeSql($string, $file)
                as $join
            ) {
                $joins[] = $join;
            }
        }

        $calls = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Expr\MethodCall::class
        );

        foreach ($calls as $call) {
            $join = $this->analyzeBuilder(
                $call,
                $file
            );

            if ($join !== null) {
                $joins[] = $join;
            }
        }

        $tables = [];
        $types = [];

        foreach ($joins as $join) {
            $type = $join['join_type'];

            $types[$type] =
                ($types[$type] ?? 0) + 1;

            foreach (
                ['source_table', 'joined_table']
                as $key
            ) {
                if ($join[$key] !== null) {
                    $tables[] = $join[$key];
                }
            }
        }

        $tables = array_values(
            array_unique($tables)
        );

        sort($tables);
        ksort($types);

        return [
            'summary' => [
                'total_joins' => count($joins),
                'total_tables' => count($tables),
                'join_types' => $types,
            ],

            'tables' => $tables,

            'joins' => $joins,
        ];
    }

    private function analyzeSql(
        Node\Scalar\String_ $node,
        string $file
    ): array {
        $sql = trim($node->value);

        if (
            preg_match('/^SELECT\b/i', $sql) !== 1 ||
            stripos($sql, 'JOIN') === false
        ) {
            return [];
        }

        // Conservative support for simple SQL.
        // Complex quoted strings and comments are skipped.
        if (
            str_contains($sql, "'") ||
            str_contains($sql, '"') ||
            str_contains($sql, '/*') ||
            str_contains($sql, '--') ||
            str_contains($sql, '#')
        ) {
            return [];
        }

        $sql = str_replace('`', '', $sql);

        $id = self::IDENTIFIER;

        $table = $id . '(?:\.' . $id . ')?';

        $reserved =
            'INNER|LEFT|RIGHT|FULL|CROSS|OUTER|JOIN|'
            . 'ON|WHERE|GROUP|ORDER|LIMIT|HAVING|UNION';

        $alias =
            '(?:\s+(?:AS\s+)?'
            . '(?!(?:' . $reserved . ')\b)'
            . '(' . $id . '))?';

        $fromPattern =
            '/\bFROM\s+(' . $table . ')'
            . $alias . '/i';

        if (
            preg_match(
                $fromPattern,
                $sql,
                $from
            ) !== 1
        ) {
            return [];
        }

        $sourceTable = $from[1];

        $sourceAlias = $from[2] ?? null;

        $aliases = [];

        $aliases[strtolower($sourceTable)] =
            $sourceTable;

        if ($sourceAlias !== null) {
            $aliases[strtolower($sourceAlias)] =
                $sourceTable;
        }

        $joinPattern =
            '/\b(?:(INNER|LEFT|RIGHT|FULL|CROSS)'
            . '(?:\s+OUTER)?\s+)?JOIN\s+'
            . '(' . $table . ')'
            . $alias
            . '(?:\s+ON\s+'
            . '(' . $id . '\.' . $id . ')'
            . '\s*=\s*'
            . '(' . $id . '\.' . $id . '))?/i';

        preg_match_all(
            $joinPattern,
            $sql,
            $matches,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL
        );

        $results = [];

        foreach ($matches as $match) {
            $joinType = strtoupper(
                $match[1] ?? 'INNER'
            );

            $joinedTable = $match[2];

            $joinedAlias = $match[3] ?? null;

            $left = $match[4] ?? null;

            $right = $match[5] ?? null;

            $aliases[strtolower($joinedTable)] =
                $joinedTable;

            if ($joinedAlias !== null) {
                $aliases[strtolower($joinedAlias)] =
                    $joinedTable;
            }

            $results[] = [
                'technology' => 'raw_sql',

                'join_type' => $joinType,

                'source_table' => $sourceTable,

                'source_alias' => $sourceAlias,

                'joined_table' => $joinedTable,

                'joined_alias' => $joinedAlias,

                'condition' => [
                    'left' => $this->resolveColumn(
                        $left,
                        $aliases
                    ),

                    'operator' =>
                        $left !== null ? '=' : null,

                    'right' => $this->resolveColumn(
                        $right,
                        $aliases
                    ),
                ],

                'confidence' => 'low',

                'runtime_confirmed' => false,

                'evidence' => [
                    'file' => $file,

                    'start_line' =>
                        $node->getStartLine(),

                    'end_line' =>
                        $node->getEndLine(),

                    'detection_method' =>
                        'ast_sql_join_candidate',
                ],
            ];
        }

        return $results;
    }

    private function analyzeBuilder(
        Node\Expr\MethodCall $call,
        string $file
    ): ?array {
        if (
            !$call->name instanceof Node\Identifier ||
            $call->isFirstClassCallable()
        ) {
            return null;
        }

        $method = strtolower(
            $call->name->toString()
        );

        if (!isset(self::BUILDER_METHODS[$method])) {
            return null;
        }

        $context = $this->resolveBuilderContext(
            $call->var
        );

        if ($context === null) {
            return null;
        }

        $arguments = $call->getArgs();

        foreach ($arguments as $argument) {
            if (
                $argument->unpack ||
                $argument->name !== null
            ) {
                return null;
            }
        }

        $joined = $this->parseTable(
            $this->stringArgument($arguments, 0)
        );

        $joinType = self::BUILDER_METHODS[$method];

        $left = null;
        $right = null;
        $operator = null;

        if ($context['technology'] === 'laravel') {
            $left = $this->stringArgument(
                $arguments,
                1
            );

            $third = $this->stringArgument(
                $arguments,
                2
            );

            $fourth = $this->stringArgument(
                $arguments,
                3
            );

            if ($fourth !== null) {
                $operator = $third;
                $right = $fourth;
            } elseif ($third !== null) {
                $operator = '=';
                $right = $third;
            }

            if ($method === 'join') {
                $explicitType = strtoupper(
                    $this->stringArgument(
                        $arguments,
                        4
                    ) ?? 'INNER'
                );

                if (in_array($explicitType, [
                    'INNER',
                    'LEFT',
                    'RIGHT',
                    'CROSS',
                    'FULL',
                ], true)) {
                    $joinType = $explicitType;
                } else {
                    $joinType = 'UNKNOWN';
                }
            }
        } else {
            $condition = $this->stringArgument(
                $arguments,
                1
            );

            $explicitType = strtoupper(
                $this->stringArgument(
                    $arguments,
                    2
                ) ?? 'INNER'
            );

            $explicitType = str_replace(
                ' OUTER',
                '',
                $explicitType
            );

            if (in_array($explicitType, [
                'INNER',
                'LEFT',
                'RIGHT',
                'CROSS',
                'FULL',
            ], true)) {
                $joinType = $explicitType;
            } else {
                $joinType = 'UNKNOWN';
            }

            $id = self::IDENTIFIER;

            if (
                $condition !== null &&
                preg_match(
                    '/^\s*(' . $id . '\.' . $id . ')'
                    . '\s*=\s*'
                    . '(' . $id . '\.' . $id . ')\s*$/D',
                    $condition,
                    $matches
                ) === 1
            ) {
                $left = $matches[1];
                $right = $matches[2];
                $operator = '=';
            }
        }

        $aliases = [];

        foreach (
            [$context['source'], $joined]
            as $table
        ) {
            if ($table['table'] !== null) {
                $aliases[strtolower($table['table'])] =
                    $table['table'];

                if ($table['alias'] !== null) {
                    $aliases[strtolower($table['alias'])] =
                        $table['table'];
                }
            }
        }

        $leftColumn = $this->resolveColumn(
            $left,
            $aliases
        );

        $rightColumn = $this->resolveColumn(
            $right,
            $aliases
        );

        return [
            'technology' => $context['technology'],

            'join_type' => $joinType,

            'source_table' =>
                $context['source']['table'],

            'source_alias' =>
                $context['source']['alias'],

            'joined_table' => $joined['table'],

            'joined_alias' => $joined['alias'],

            'condition' => [
                'left' => $leftColumn,

                'operator' => in_array(
                    $operator,
                    ['=', '!=', '<>', '>', '<', '>=', '<='],
                    true
                ) ? $operator : null,

                'right' => $rightColumn,
            ],

            'confidence' =>
                $joined['table'] !== null &&
                $context['source']['table'] !== null
                    ? 'medium'
                    : 'low',

            'runtime_confirmed' => false,

            'evidence' => [
                'file' => $file,

                'start_line' => $call->getStartLine(),

                'end_line' => $call->getEndLine(),

                'detection_method' =>
                    'ast_builder_join_candidate',
            ],
        ];
    }

    private function resolveBuilderContext(
        Node\Expr $receiver
    ): ?array {
        for ($depth = 0; $depth < 32; $depth++) {
            if (
                $receiver instanceof Node\Expr\StaticCall
            ) {
                if (
                    $receiver->class instanceof Node\Name &&
                    $receiver->name instanceof Node\Identifier &&
                    !$receiver->isFirstClassCallable()
                ) {
                    $class = strtolower(
                        ltrim(
                            $receiver->class->toString(),
                            '\\'
                        )
                    );

                    $method = strtolower(
                        $receiver->name->toString()
                    );

                    if (
                        in_array($class, [
                            'db',
                            'illuminate\support\facades\db',
                        ], true) &&
                        $method === 'table'
                    ) {
                        return [
                            'technology' => 'laravel',

                            'source' => $this->parseTable(
                                $this->stringArgument(
                                    $receiver->getArgs(),
                                    0
                                )
                            ),
                        ];
                    }
                }

                return null;
            }

            if ($this->isDatabaseProperty($receiver)) {
                return [
                    'technology' => 'codeigniter_style',

                    'source' => [
                        'table' => null,
                        'alias' => null,
                    ],
                ];
            }

            if (
                !$receiver instanceof Node\Expr\MethodCall
            ) {
                return null;
            }

            if (
                $receiver->name instanceof Node\Identifier &&
                !$receiver->isFirstClassCallable() &&
                in_array(
                    strtolower($receiver->name->toString()),
                    ['table', 'from'],
                    true
                ) &&
                $this->isDatabaseProperty($receiver->var)
            ) {
                return [
                    'technology' => 'codeigniter_style',

                    'source' => $this->parseTable(
                        $this->stringArgument(
                            $receiver->getArgs(),
                            0
                        )
                    ),
                ];
            }

            $receiver = $receiver->var;
        }

        return null;
    }

    private function isDatabaseProperty(
        Node\Expr $node
    ): bool {
        return
            $node instanceof Node\Expr\PropertyFetch &&
            $node->var instanceof Node\Expr\Variable &&
            $node->var->name === 'this' &&
            $node->name instanceof Node\Identifier &&
            strtolower($node->name->toString()) === 'db';
    }

    private function parseTable(
        ?string $value
    ): array {
        $result = [
            'table' => null,
            'alias' => null,
        ];

        if ($value === null) {
            return $result;
        }

        $id = self::IDENTIFIER;

        $pattern =
            '/^(' . $id . '(?:\.' . $id . ')?)'
            . '(?:\s+(?:AS\s+)?(' . $id . '))?$/iD';

        if (
            preg_match(
                $pattern,
                trim($value),
                $matches
            ) === 1
        ) {
            $result['table'] = $matches[1];
            $result['alias'] = $matches[2] ?? null;
        }

        return $result;
    }

    private function resolveColumn(
        ?string $value,
        array $aliases
    ): ?array {
        if ($value === null) {
            return null;
        }

        $id = self::IDENTIFIER;

        if (
            preg_match(
                '/^(' . $id . ')\.(' . $id . ')$/D',
                trim($value),
                $matches
            ) !== 1
        ) {
            return null;
        }

        return [
            'qualifier' => $matches[1],

            'table' =>
                $aliases[strtolower($matches[1])]
                    ?? null,

            'column' => $matches[2],
        ];
    }

    private function stringArgument(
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

        return $argument->value->value;
    }
}
