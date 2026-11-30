<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Analyzer;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;

final class SymbolAnalyzer
{
    private NodeFinder $finder;

    public function __construct()
    {
        $this->finder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $result = [
            'namespaces' => [],
            'classes' => [],
            'interfaces' => [],
            'traits' => [],
            'enums' => [],
            'functions' => [],
        ];

        $namespaces = $this->finder->findInstanceOf(
            $ast,
            Namespace_::class
        );

        foreach ($namespaces as $namespace) {
            if ($namespace->name !== null) {
                $result['namespaces'][] =
                    $namespace->name->toString();
            }
        }

        $classLikes = $this->finder->findInstanceOf(
            $ast,
            ClassLike::class
        );

        foreach ($classLikes as $classLike) {
            // Ignore anonymous classes for now.
            if ($classLike->name === null) {
                continue;
            }

            $symbol = [
                'name' => $classLike->name->toString(),

                'fully_qualified_name' =>
                    isset($classLike->namespacedName)
                        ? $classLike->namespacedName->toString()
                        : $classLike->name->toString(),

                'methods' => [],

                'evidence' => $this->evidence(
                    $classLike,
                    $file
                ),
            ];

            if ($classLike instanceof Class_) {
                $symbol['abstract'] =
                    $classLike->isAbstract();

                $symbol['final'] =
                    $classLike->isFinal();

                $symbol['extends'] =
                    $classLike->extends?->toString();

                $symbol['implements'] = array_map(
                    static fn($name) => $name->toString(),
                    $classLike->implements
                );
            }

            if ($classLike instanceof Interface_) {
                $symbol['extends'] = array_map(
                    static fn($name) => $name->toString(),
                    $classLike->extends
                );
            }

            if ($classLike instanceof Enum_) {
                $symbol['backing_type'] =
                    $classLike->scalarType?->toString();

                $symbol['implements'] = array_map(
                    static fn($name) => $name->toString(),
                    $classLike->implements
                );
            }

            foreach ($classLike->getMethods() as $method) {
                $visibility = match (true) {
                    $method->isPrivate() => 'private',
                    $method->isProtected() => 'protected',
                    default => 'public',
                };

                $symbol['methods'][] = [
                    'name' => $method->name->toString(),

                    'visibility' => $visibility,

                    'static' => $method->isStatic(),

                    'abstract' => $method->isAbstract()
                        || $classLike instanceof Interface_,

                    'final' => $method->isFinal(),

                    'parameters' => $this->parameters(
                        $method->getParams()
                    ),

                    'return_type' => $this->formatType(
                        $method->getReturnType()
                    ),

                    'evidence' => $this->evidence(
                        $method,
                        $file
                    ),
                ];
            }

            $category = match (true) {
                $classLike instanceof Interface_ =>
                    'interfaces',

                $classLike instanceof Trait_ =>
                    'traits',

                $classLike instanceof Enum_ =>
                    'enums',

                default => 'classes',
            };

            $result[$category][] = $symbol;
        }

        $functions = $this->finder->findInstanceOf(
            $ast,
            Function_::class
        );

        foreach ($functions as $function) {
            $result['functions'][] = [
                'name' => $function->name->toString(),

                'fully_qualified_name' =>
                    isset($function->namespacedName)
                        ? $function->namespacedName->toString()
                        : $function->name->toString(),

                'parameters' => $this->parameters(
                    $function->getParams()
                ),

                'return_type' => $this->formatType(
                    $function->getReturnType()
                ),

                'evidence' => $this->evidence(
                    $function,
                    $file
                ),
            ];
        }

        $result['namespaces'] = array_values(
            array_unique($result['namespaces'])
        );

        return $result;
    }

    private function parameters(array $params): array
    {
        $result = [];

        foreach ($params as $param) {
            $result[] = [
                'name' => is_string($param->var->name)
                    ? $param->var->name
                    : null,

                'type' => $this->formatType(
                    $param->type
                ),

                'has_default' => $param->default !== null,

                'variadic' => $param->variadic,

                'by_reference' => $param->byRef,
            ];
        }

        return $result;
    }

    private function formatType(
        ?Node $type
    ): ?string {
        if ($type === null) {
            return null;
        }

        if ($type instanceof Node\NullableType) {
            return '?' . $this->formatType(
                $type->type
            );
        }

        if ($type instanceof Node\UnionType) {
            return implode(
                '|',
                array_map(
                    fn($item) =>
                        $item instanceof Node\IntersectionType
                            ? '(' . $this->formatType($item) . ')'
                            : $this->formatType($item),
                    $type->types
                )
            );
        }

        if ($type instanceof Node\IntersectionType) {
            return implode(
                '&',
                array_map(
                    fn($item) => $this->formatType($item),
                    $type->types
                )
            );
        }

        if (
            $type instanceof Node\Identifier ||
            $type instanceof Node\Name
        ) {
            return $type->toString();
        }

        return null;
    }

    private function evidence(
        Node $node,
        string $file
    ): array {
        return [
            'file' => $file,
            'start_line' => $node->getStartLine(),
            'end_line' => $node->getEndLine(),
            'detection_method' => 'static_ast',
        ];
    }
}
