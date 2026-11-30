<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class RelationshipAnalyzer
{
    private const RELATIONSHIPS = [
        'hasone' => 'one_to_one',
        'hasmany' => 'one_to_many',
        'belongsto' => 'inverse',
        'belongstomany' => 'many_to_many',
        'hasmanythrough' => 'one_to_many_through',
        'hasonethrough' => 'one_to_one_through',
        'morphone' => 'polymorphic_one_to_one',
        'morphmany' => 'polymorphic_one_to_many',
        'morphto' => 'polymorphic_inverse',
        'morphtomany' => 'polymorphic_many_to_many',
        'morphedbymany' => 'polymorphic_many_to_many_inverse',
    ];

    private NodeFinder $nodeFinder;

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $relationships = [];

        $classes = $this->nodeFinder->findInstanceOf(
            $ast,
            Node\Stmt\Class_::class
        );

        foreach ($classes as $class) {
            if ($class->name === null) {
                continue;
            }

            $sourceModel = isset($class->namespacedName)
                ? $class->namespacedName->toString()
                : $class->name->toString();

            foreach ($class->getMethods() as $method) {
                $calls = $this->nodeFinder->findInstanceOf(
                    $method->stmts ?? [],
                    Node\Expr\MethodCall::class
                );

                foreach ($calls as $call) {
                    $relationship = $this->analyzeCall(
                        $call,
                        $sourceModel,
                        $method->name->toString(),
                        $file
                    );

                    if ($relationship !== null) {
                        $relationships[] = $relationship;
                    }
                }
            }
        }

        $types = [];
        $models = [];

        foreach ($relationships as $relationship) {
            $type = $relationship['relationship_type'];

            $types[$type] = ($types[$type] ?? 0) + 1;

            $models[] = $relationship['source_model'];

            if ($relationship['target_model'] !== null) {
                $models[] = $relationship['target_model'];
            }
        }

        $models = array_values(array_unique($models));

        sort($models);
        ksort($types);

        return [
            'summary' => [
                'total_relationships' =>
                    count($relationships),

                'total_models' => count($models),

                'relationship_types' => $types,
            ],

            'models' => $models,

            'relationships' => $relationships,
        ];
    }

    private function analyzeCall(
        Node\Expr\MethodCall $call,
        string $sourceModel,
        string $sourceMethod,
        string $file
    ): ?array {
        if (
            !$call->name instanceof Node\Identifier ||
            !$call->var instanceof Node\Expr\Variable ||
            $call->var->name !== 'this' ||
            $call->isFirstClassCallable()
        ) {
            return null;
        }

        $method = strtolower(
            $call->name->toString()
        );

        if (!isset(self::RELATIONSHIPS[$method])) {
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

        $targetModel = $method === 'morphto'
            ? null
            : $this->resolveModelArgument(
                $arguments[0] ?? null
            );

        $foreignKey = null;
        $localKey = null;
        $ownerKey = null;
        $pivotTable = null;
        $foreignPivotKey = null;
        $relatedPivotKey = null;
        $throughModel = null;

        switch ($method) {
            case 'hasone':
            case 'hasmany':
                $foreignKey = $this->stringArgument(
                    $arguments,
                    1
                );

                $localKey = $this->stringArgument(
                    $arguments,
                    2
                );

                break;

            case 'belongsto':
                $foreignKey = $this->stringArgument(
                    $arguments,
                    1
                );

                $ownerKey = $this->stringArgument(
                    $arguments,
                    2
                );

                break;

            case 'belongstomany':
                $pivotTable = $this->stringArgument(
                    $arguments,
                    1
                );

                $foreignPivotKey = $this->stringArgument(
                    $arguments,
                    2
                );

                $relatedPivotKey = $this->stringArgument(
                    $arguments,
                    3
                );

                break;

            case 'hasmanythrough':
            case 'hasonethrough':
                $throughModel = $this->resolveModelArgument(
                    $arguments[1] ?? null
                );

                break;
        }

        return [
            'source_model' => $sourceModel,

            'source_method' => $sourceMethod,

            'target_model' => $targetModel,

            'through_model' => $throughModel,

            'relationship_method' =>
                $call->name->toString(),

            'relationship_type' =>
                self::RELATIONSHIPS[$method],

            'foreign_key' => $foreignKey,

            'local_key' => $localKey,

            'owner_key' => $ownerKey,

            'pivot_table' => $pivotTable,

            'foreign_pivot_key' => $foreignPivotKey,

            'related_pivot_key' => $relatedPivotKey,

            'confidence' => $targetModel !== null
                ? 'medium'
                : 'low',

            'runtime_confirmed' => false,

            'evidence' => [
                'file' => $file,

                'start_line' => $call->getStartLine(),

                'end_line' => $call->getEndLine(),

                'detection_method' =>
                    'ast_relationship_call_candidate',
            ],
        ];
    }

    private function resolveModelArgument(
        ?Node\Arg $argument
    ): ?string {
        if ($argument === null) {
            return null;
        }

        $value = $argument->value;

        if (
            $value instanceof Node\Expr\ClassConstFetch &&
            $value->class instanceof Node\Name &&
            $value->name instanceof Node\Identifier &&
            strtolower($value->name->toString()) === 'class'
        ) {
            $name = $value->class->toString();

            if (in_array(
                strtolower($name),
                ['self', 'static', 'parent'],
                true
            )) {
                return null;
            }

            return $name;
        }

        return null;
    }

    private function stringArgument(
        array $arguments,
        int $index
    ): ?string {
        $argument = $arguments[$index] ?? null;

        if (
            !$argument instanceof Node\Arg ||
            !$argument->value instanceof Node\Scalar\String_
        ) {
            return null;
        }

        $value = $argument->value->value;

        if (preg_match(
            '/^[a-zA-Z_][a-zA-Z0-9_]*$/D',
            $value
        ) !== 1) {
            return null;
        }

        return $value;
    }
}
