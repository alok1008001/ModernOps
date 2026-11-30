<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class ResourceRouteAnalyzer
{
    private const LARAVEL_ROUTES = [
        ['GET', '', 'index'],
        ['GET', '/create', 'create'],
        ['POST', '', 'store'],
        ['GET', '/{parameter}', 'show'],
        ['GET', '/{parameter}/edit', 'edit'],
        ['PUT', '/{parameter}', 'update'],
        ['PATCH', '/{parameter}', 'update'],
        ['DELETE', '/{parameter}', 'destroy'],
    ];

    private const CI4_ROUTES = [
        ['GET', '', 'index'],
        ['GET', '/new', 'new'],
        ['POST', '', 'create'],
        ['GET', '/{parameter}', 'show'],
        ['GET', '/{parameter}/edit', 'edit'],
        ['PUT', '/{parameter}', 'update'],
        ['PATCH', '/{parameter}', 'update'],
        ['DELETE', '/{parameter}', 'delete'],
    ];

    private NodeFinder $finder;

    public function __construct()
    {
        $this->finder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $routes = [];
        $resources = [];

        $calls = $this->finder->find(
            $ast,
            static fn(Node $node): bool =>
                $node instanceof Node\Expr\StaticCall ||
                $node instanceof Node\Expr\MethodCall
        );

        foreach ($calls as $call) {
            $resource = $this->detectResource(
                $call,
                $file
            );

            if ($resource === null) {
                continue;
            }

            $resources[] = $resource;

            foreach ($this->expand($resource) as $route) {
                $routes[] = $route;
            }
        }

        $methods = [];
        $frameworks = [];

        foreach ($routes as $route) {
            $method = $route['http_method'];
            $framework = $route['framework'];

            $methods[$method] =
                ($methods[$method] ?? 0) + 1;

            $frameworks[$framework] =
                ($frameworks[$framework] ?? 0) + 1;
        }

        ksort($methods);
        ksort($frameworks);

        return [
            'summary' => [
                'resource_declarations' =>
                    count($resources),

                'generated_routes' =>
                    count($routes),

                'http_methods' => $methods,

                'frameworks' => $frameworks,
            ],

            'resources' => $resources,

            'routes' => $routes,
        ];
    }

    private function detectResource(
        Node\Expr $call,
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

        $framework = null;

        if (
            $call instanceof Node\Expr\StaticCall &&
            $call->class instanceof Node\Name
        ) {
            $class = strtolower(
                ltrim(
                    $call->class->toString(),
                    '\\'
                )
            );

            if (
                in_array($class, [
                    'route',
                    'illuminate\support\facades\route',
                ], true) &&
                in_array($method, [
                    'resource',
                    'apiresource',
                ], true)
            ) {
                $framework = 'laravel';
            }
        }

        if (
            $call instanceof Node\Expr\MethodCall &&
            $call->var instanceof Node\Expr\Variable &&
            $call->var->name === 'routes' &&
            $method === 'resource'
        ) {
            $framework = 'codeigniter4_style';
        }

        if ($framework === null) {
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

        $name = $this->literalString(
            $arguments[0]->value ?? null
        );

        if (
            $name === null ||
            preg_match(
                '~^[a-zA-Z0-9_-]+$~D',
                $name
            ) !== 1
        ) {
            return null;
        }

        $resource = [
            'framework' => $framework,

            'resource_name' => $name,

            'resource_type' => $method,

            'controller' => null,

            'parameter' => null,

            'only' => null,

            'except' => [],

            'middleware' => [],

            'filters' => [],

            'unresolved_options' => [],

            'runtime_confirmed' => false,

            'evidence' => [
                'file' => $file,

                'start_line' =>
                    $call->getStartLine(),

                'end_line' =>
                    $call->getEndLine(),

                'detection_method' =>
                    'ast_resource_route_candidate',
            ],
        ];

        if ($framework === 'laravel') {
            $resource['controller'] =
                $this->resolveController(
                    $arguments[1]->value ?? null
                );

            // Conservative singularization.
            $resource['parameter'] =
                $this->inferParameter($name);

            $options = $arguments[2]->value ?? null;

            if ($options !== null) {
                $resource['unresolved_options'][] =
                    'resource_options';
            }

            $resource = $this->readModifiers(
                $call,
                $resource
            );
        } else {
            $resource['parameter'] = '(:segment)';

            $options = $arguments[1]->value ?? null;

            if ($options instanceof Node\Expr\Array_) {
                $resource = $this->readCI4Options(
                    $options,
                    $resource
                );
            } elseif ($options !== null) {
                $resource['unresolved_options'][] =
                    'dynamic_options';
            }
        }

        return $resource;
    }

    private function expand(
        array $resource
    ): array {
        $templates =
            $resource['framework'] === 'laravel'
                ? self::LARAVEL_ROUTES
                : self::CI4_ROUTES;

        $routes = [];

        foreach ($templates as $template) {
            [$method, $suffix, $action] = $template;

            if (
                $resource['resource_type'] === 'apiresource' &&
                in_array($action, ['create', 'edit'], true)
            ) {
                continue;
            }

            if (
                $resource['only'] !== null &&
                !in_array(
                    $action,
                    $resource['only'],
                    true
                )
            ) {
                continue;
            }

            if (in_array(
                $action,
                $resource['except'],
                true
            )) {
                continue;
            }

            $parameter = $resource['parameter'];

            if ($resource['framework'] === 'laravel') {
                $parameter = '{' . $parameter . '}';
            }

            $path = '/' . $resource['resource_name']
                . str_replace(
                    '{parameter}',
                    $parameter,
                    $suffix
                );

            $routes[] = [
                'framework' => $resource['framework'],

                'http_method' => $method,

                'path' => $path,

                'handler' => [
                    'type' =>
                        $resource['controller'] !== null
                            ? 'controller_action'
                            : 'unresolved',

                    'controller' =>
                        $resource['controller'],

                    'action' => $action,
                ],

                'resource_name' =>
                    $resource['resource_name'],

                'generated_from_resource' => true,

                'middleware' =>
                    $resource['middleware'],

                'filters' =>
                    $resource['filters'],

                'unresolved_options' =>
                    $resource['unresolved_options'],

                'confidence' => 'low',

                'runtime_confirmed' => false,

                'access_control_verified' => false,

                'evidence' => $resource['evidence'],
            ];
        }

        return $routes;
    }

    private function readModifiers(
        Node\Expr $call,
        array $resource
    ): array {
        $current = $call;

        for ($depth = 0; $depth < 32; $depth++) {
            $parent = $current->getAttribute('parent');

            if (
                !$parent instanceof Node\Expr\MethodCall ||
                $parent->var !== $current ||
                !$parent->name instanceof Node\Identifier ||
                $parent->isFirstClassCallable()
            ) {
                break;
            }

            $method = strtolower(
                $parent->name->toString()
            );

            $arguments = $parent->getArgs();

            $value = $arguments[0]->value ?? null;

            $valid = true;

            foreach ($arguments as $argument) {
                if (
                    $argument->unpack ||
                    $argument->name !== null
                ) {
                    $valid = false;
                    break;
                }
            }

            if (!$valid) {
                $resource['unresolved_options'][] =
                    $method;

                $current = $parent;
                continue;
            }

            if (in_array($method, [
                'only',
                'except',
                'middleware',
            ], true)) {
                $items = $this->stringList($value);

                if ($items === null) {
                    $resource['unresolved_options'][] =
                        $method;
                } elseif ($method === 'middleware') {
                    $resource['middleware'] =
                        array_values(array_unique(
                            array_merge(
                                $resource['middleware'],
                                $items
                            )
                        ));
                } else {
                    $resource[$method] = $items;
                }
            } elseif ($method === 'parameters') {
                $parameter = $this->readParameter(
                    $value,
                    $resource['resource_name']
                );

                if ($parameter !== null) {
                    $resource['parameter'] = $parameter;
                } else {
                    $resource['unresolved_options'][] =
                        'parameters';
                }
            } else {
                $resource['unresolved_options'][] =
                    $method;
            }

            $current = $parent;
        }

        return $resource;
    }

    private function readCI4Options(
        Node\Expr\Array_ $options,
        array $resource
    ): array {
        foreach ($options->items as $item) {
            if (
                $item === null ||
                $item->unpack ||
                !$item->key instanceof Node\Scalar\String_
            ) {
                $resource['unresolved_options'][] =
                    'dynamic_option';

                continue;
            }

            $key = strtolower($item->key->value);

            switch ($key) {
                case 'controller':
                    $resource['controller'] =
                        $this->resolveController(
                            $item->value
                        );
                    break;

                case 'only':
                case 'except':
                case 'filter':
                    $items = $this->stringList(
                        $item->value
                    );

                    if ($items === null) {
                        $resource['unresolved_options'][] =
                            $key;

                        break;
                    }

                    $target = $key === 'filter'
                        ? 'filters'
                        : $key;

                    $resource[$target] = $items;
                    break;

                case 'placeholder':
                    $placeholder = $this->literalString(
                        $item->value
                    );

                    if ($placeholder !== null) {
                        $resource['parameter'] =
                            $placeholder;
                    } else {
                        $resource['unresolved_options'][] =
                            'placeholder';
                    }
                    break;

                default:
                    $resource['unresolved_options'][] =
                        $key;
                    break;
            }
        }

        return $resource;
    }

    private function resolveController(
        ?Node $node
    ): ?string {
        if ($node instanceof Node\Scalar\String_) {
            return $node->value;
        }

        if (
            $node instanceof Node\Expr\ClassConstFetch &&
            $node->class instanceof Node\Name &&
            $node->name instanceof Node\Identifier &&
            strtolower($node->name->toString()) === 'class'
        ) {
            $name = $node->class->toString();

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

    private function inferParameter(
        string $name
    ): string {
        if (
            str_ends_with($name, 'ies') &&
            strlen($name) > 3
        ) {
            return substr($name, 0, -3) . 'y';
        }

        if (
            str_ends_with($name, 's') &&
            !str_ends_with($name, 'ss')
        ) {
            return substr($name, 0, -1);
        }

        return $name;
    }

    private function readParameter(
        ?Node $node,
        string $resourceName
    ): ?string {
        if (!$node instanceof Node\Expr\Array_) {
            return null;
        }

        foreach ($node->items as $item) {
            if (
                $item !== null &&
                !$item->unpack &&
                $item->key instanceof Node\Scalar\String_ &&
                $item->key->value === $resourceName &&
                $item->value instanceof Node\Scalar\String_
            ) {
                $value = $item->value->value;

                return preg_match(
                    '/^[a-zA-Z_][a-zA-Z0-9_]*$/D',
                    $value
                ) === 1 ? $value : null;
            }
        }

        return null;
    }

    private function literalString(
        ?Node $node
    ): ?string {
        if (!$node instanceof Node\Scalar\String_) {
            return null;
        }

        if (
            strlen($node->value) > 2048 ||
            preg_match(
                '/[\x00-\x1F\x7F]/',
                $node->value
            ) === 1
        ) {
            return null;
        }

        return $node->value;
    }

    private function stringList(
        ?Node $node
    ): ?array {
        $single = $this->literalString($node);

        if ($single !== null) {
            return [$single];
        }

        if (!$node instanceof Node\Expr\Array_) {
            return null;
        }

        $values = [];

        foreach ($node->items as $item) {
            if (
                $item === null ||
                $item->unpack ||
                $item->key !== null
            ) {
                return null;
            }

            $value = $this->literalString(
                $item->value
            );

            if ($value === null) {
                return null;
            }

            $values[] = $value;
        }

        return $values;
    }
}
