<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class RouteGroupAnalyzer
{
    private NodeFinder $finder;

    private RouteAnalyzer $routeAnalyzer;

    private const HTTP_METHODS = [
        'get',
        'post',
        'put',
        'patch',
        'delete',
        'options',
        'head',
        'any',
        'add',
    ];

    public function __construct()
    {
        $this->finder = new NodeFinder();

        $this->routeAnalyzer = new RouteAnalyzer();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $groups = [];

        $calls = $this->finder->find(
            $ast,
            static fn(Node $node): bool =>
                $node instanceof Node\Expr\StaticCall ||
                $node instanceof Node\Expr\MethodCall
        );

        foreach ($calls as $call) {
            $group = $this->resolveGroup(
                $call,
                $file
            );

            if ($group !== null) {
                $groups[] = $group;
            }
        }

        $base = $this->routeAnalyzer->analyze(
            $ast,
            $file
        );

        $routes = [];

        foreach ($base['routes'] as $route) {
            $route = $this->enrichRoute(
                $route,
                $groups,
                $calls
            );

            $routes[] = $route;
        }

        $middleware = [];
        $filters = [];
        $paths = [];

        $namedRoutes = 0;
        $groupedRoutes = 0;
        $accessControlCandidates = 0;

        foreach ($routes as $route) {
            if ($route['route_name'] !== null) {
                $namedRoutes++;
            }

            if ($route['group_depth'] > 0) {
                $groupedRoutes++;
            }

            if (
                $route['middleware'] !== [] ||
                $route['filters'] !== []
            ) {
                $accessControlCandidates++;
            }

            foreach ($route['middleware'] as $item) {
                $middleware[] = $item;
            }

            foreach ($route['filters'] as $item) {
                $filters[] = $item;
            }

            if ($route['effective_path'] !== null) {
                $paths[] = $route['effective_path'];
            }
        }

        $middleware = $this->uniqueSorted($middleware);
        $filters = $this->uniqueSorted($filters);
        $paths = $this->uniqueSorted($paths);

        return [
            'summary' => [
                'total_routes' => count($routes),

                'total_groups' => count($groups),

                'grouped_routes' => $groupedRoutes,

                'named_routes' => $namedRoutes,

                'unique_paths' => count($paths),

                'middleware_types' => count($middleware),

                'filter_types' => count($filters),

                'access_control_candidates' =>
                    $accessControlCandidates,
            ],

            'middleware' => $middleware,

            'filters' => $filters,

            'paths' => $paths,

            'groups' => $groups,

            'routes' => $routes,
        ];
    }

    private function resolveGroup(
        Node\Expr $call,
        string $file
    ): ?array {
        if (
            !$call->name instanceof Node\Identifier ||
            strtolower($call->name->toString()) !== 'group' ||
            $call->isFirstClassCallable()
        ) {
            return null;
        }

        $arguments = $call->getArgs();

        if (!$this->validArguments($arguments)) {
            return null;
        }

        $context = $this->emptyContext();

        $framework = null;

        $callback = null;

        // Laravel Route::group([...], function () {})
        if (
            $call instanceof Node\Expr\StaticCall &&
            $this->isLaravelCall($call)
        ) {
            $framework = 'laravel';

            $options = $arguments[0]->value ?? null;

            if (!$options instanceof Node\Expr\Array_) {
                return null;
            }

            $context = $this->readOptions(
                $options,
                $context
            );

            $callback = $arguments[1]->value ?? null;
        }

        // Laravel Route::prefix(...)->middleware(...)->group(...)
        if (
            $call instanceof Node\Expr\MethodCall &&
            $this->isLaravelChain($call->var)
        ) {
            $framework = 'laravel';

            $context = $this->readChain(
                $call->var,
                $context
            );

            $callback = $arguments[0]->value ?? null;
        }

        // CodeIgniter 4 route groups.
        if (
            $call instanceof Node\Expr\MethodCall &&
            $this->isRoutesVariable($call->var)
        ) {
            $framework = 'codeigniter4_style';

            $prefix = $this->literalString(
                $arguments[0]->value ?? null
            );

            $context['prefix'] = $prefix;

            $second = $arguments[1]->value ?? null;

            if ($second instanceof Node\Expr\Array_) {
                $context = $this->readOptions(
                    $second,
                    $context
                );

                $callback = $arguments[2]->value ?? null;
            } else {
                $callback = $second;
            }
        }

        if (
            $framework === null ||
            !$callback instanceof Node\Expr\Closure
        ) {
            return null;
        }

        return [
            'framework' => $framework,

            'prefix' => $context['prefix'],

            'name_prefix' => $context['name_prefix'],

            'middleware' => $context['middleware'],

            'filters' => $context['filters'],

            'namespace' => $context['namespace'],

            'unresolved_options' =>
                $context['unresolved_options'],

            'callback_start_line' =>
                $callback->getStartLine(),

            'callback_end_line' =>
                $callback->getEndLine(),

            'evidence' => [
                'file' => $file,

                'start_line' => $call->getStartLine(),

                'end_line' => $call->getEndLine(),

                'detection_method' =>
                    'ast_route_group_candidate',
            ],
        ];
    }

    private function enrichRoute(
        array $route,
        array $groups,
        array $calls
    ): array {
        $start = $route['evidence']['start_line'];

        $end = $route['evidence']['end_line'];

        $framework = $route['framework'];

        $matchingGroups = [];

        foreach ($groups as $group) {
            if (
                $group['framework'] === $framework &&
                $start >= $group['callback_start_line'] &&
                $end <= $group['callback_end_line']
            ) {
                $matchingGroups[] = $group;
            }
        }

        // Outer groups must be applied first.
        usort(
            $matchingGroups,
            static function (
                array $left,
                array $right
            ): int {
                $leftSize =
                    $left['callback_end_line'] -
                    $left['callback_start_line'];

                $rightSize =
                    $right['callback_end_line'] -
                    $right['callback_start_line'];

                return $rightSize <=> $leftSize;
            }
        );

        $prefixes = [];

        $namePrefix = '';

        $middleware = [];

        $filters = [];

        $unresolved = [];

        $namespaces = [];

        $prefixResolved = true;

        foreach ($matchingGroups as $group) {
            if ($group['prefix'] === null) {
                $prefixResolved = false;
            } elseif ($group['prefix'] !== '') {
                $prefixes[] = $group['prefix'];
            }

            $namePrefix .= $group['name_prefix'];

            $middleware = array_merge(
                $middleware,
                $group['middleware']
            );

            $filters = array_merge(
                $filters,
                $group['filters']
            );

            $unresolved = array_merge(
                $unresolved,
                $group['unresolved_options']
            );

            if ($group['namespace'] !== null) {
                $namespaces[] = $group['namespace'];
            }
        }

        $local = $this->emptyContext();

        foreach ($calls as $call) {
            if (!$this->matchesRoute($call, $route)) {
                continue;
            }

            // Laravel fluent route modifiers.
            if ($framework === 'laravel') {
                $local = $this->readRouteModifiers(
                    $call,
                    $local
                );
            }

            // CI4 route-specific options.
            if (
                $framework === 'codeigniter4_style' &&
                !$call->isFirstClassCallable()
            ) {
                $arguments = $call->getArgs();

                $options = $arguments[2]->value ?? null;

                if ($options instanceof Node\Expr\Array_) {
                    $local = $this->readOptions(
                        $options,
                        $local
                    );
                }
            }
        }

        $middleware = array_values(
            array_unique(
                array_merge(
                    $middleware,
                    $local['middleware']
                )
            )
        );

        $filters = array_values(
            array_unique(
                array_merge(
                    $filters,
                    $local['filters']
                )
            )
        );

        $unresolved = array_values(
            array_unique(
                array_merge(
                    $unresolved,
                    $local['unresolved_options']
                )
            )
        );

        if ($local['namespace'] !== null) {
            $namespaces[] = $local['namespace'];
        }

        $route['declared_path'] = $route['path'];

        $route['effective_path'] =
            $prefixResolved && $route['path'] !== null
                ? $this->combinePaths(
                    array_merge(
                        $prefixes,
                        [$route['path']]
                    )
                )
                : null;

        $route['group_depth'] = count($matchingGroups);

        $route['middleware'] = $middleware;

        $route['filters'] = $filters;

        $route['route_name'] =
            $local['name_prefix'] !== ''
                ? $namePrefix . $local['name_prefix']
                : null;

        $route['namespace_candidates'] =
            array_values(array_unique($namespaces));

        $route['unresolved_options'] = $unresolved;

        $route['access_control_verified'] = false;

        $route['group_evidence'] = array_map(
            static fn(array $group): array =>
                $group['evidence'],
            $matchingGroups
        );

        return $route;
    }

    private function matchesRoute(
        Node\Expr $call,
        array $route
    ): bool {
        if (
            !$call->name instanceof Node\Identifier ||
            $call->isFirstClassCallable()
        ) {
            return false;
        }

        $method = strtolower(
            $call->name->toString()
        );

        if (!in_array($method, self::HTTP_METHODS, true)) {
            return false;
        }

        if ($call->getStartLine() !==
            $route['evidence']['start_line']) {
            return false;
        }

        if ($call->getEndLine() !==
            $route['evidence']['end_line']) {
            return false;
        }

        $httpMethod = $method === 'add'
            ? 'ANY'
            : strtoupper($method);

        if ($httpMethod !== $route['http_method']) {
            return false;
        }

        $arguments = $call->getArgs();

        $path = $this->literalString(
            $arguments[0]->value ?? null
        );

        $normalized = $path === null
            ? null
            : '/' . trim(trim($path), '/');

        if ($normalized !== $route['path']) {
            return false;
        }

        return match ($route['framework']) {
            'laravel' =>
                $call instanceof Node\Expr\StaticCall &&
                $this->isLaravelCall($call),

            'codeigniter4_style' =>
                $call instanceof Node\Expr\MethodCall &&
                $this->isRoutesVariable($call->var),

            default => false,
        };
    }

    private function readRouteModifiers(
        Node\Expr $base,
        array $context
    ): array {
        // Parent links are populated by the test
        // and later by the main AST pipeline.
        $current = $base;

        for ($depth = 0; $depth < 32; $depth++) {
            $parent = $current->getAttribute(
                'parent'
            );

            if (
                !$parent instanceof Node\Expr\MethodCall ||
                $parent->var !== $current ||
                !$parent->name instanceof Node\Identifier ||
                $parent->isFirstClassCallable()
            ) {
                break;
            }

            $context = $this->applyModifier(
                strtolower($parent->name->toString()),
                $parent->getArgs(),
                $context
            );

            $current = $parent;
        }

        return $context;
    }

    private function readChain(
        Node\Expr $expression,
        array $context
    ): array {
        $chain = [];

        $current = $expression;

        for ($depth = 0; $depth < 32; $depth++) {
            if (
                !$current instanceof Node\Expr\MethodCall &&
                !$current instanceof Node\Expr\StaticCall
            ) {
                break;
            }

            if (
                !$current->name instanceof Node\Identifier ||
                $current->isFirstClassCallable()
            ) {
                break;
            }

            $chain[] = $current;

            if ($current instanceof Node\Expr\StaticCall) {
                break;
            }

            $current = $current->var;
        }

        foreach (array_reverse($chain) as $call) {
            $context = $this->applyModifier(
                strtolower($call->name->toString()),
                $call->getArgs(),
                $context
            );
        }

        return $context;
    }

    private function applyModifier(
        string $method,
        array $arguments,
        array $context
    ): array {
        if (!$this->validArguments($arguments)) {
            $context['unresolved_options'][] = $method;

            return $context;
        }

        $value = $arguments[0]->value ?? null;

        switch ($method) {
            case 'prefix':
                $context['prefix'] =
                    $this->literalString($value);

                if ($context['prefix'] === null) {
                    $context['unresolved_options'][] =
                        'prefix';
                }
                break;

            case 'name':
            case 'as':
                $name = $this->literalString($value);

                if ($name !== null) {
                    $context['name_prefix'] .= $name;
                } else {
                    $context['unresolved_options'][] =
                        'name';
                }
                break;

            case 'middleware':
                $items = $this->stringList($value);

                if ($items === null) {
                    $context['unresolved_options'][] =
                        'middleware';
                } else {
                    $context['middleware'] = array_merge(
                        $context['middleware'],
                        $items
                    );
                }
                break;

            case 'namespace':
                $context['namespace'] =
                    $this->literalString($value);
                break;

            case 'withoutmiddleware':
                // Do not infer effective access control
                // when middleware exclusions are present.
                $context['unresolved_options'][] =
                    'withoutMiddleware';
                break;
        }

        return $context;
    }

    private function readOptions(
        Node\Expr\Array_ $options,
        array $context
    ): array {
        foreach ($options->items as $item) {
            if (
                $item === null ||
                $item->unpack ||
                !$item->key instanceof Node\Scalar\String_
            ) {
                $context['unresolved_options'][] =
                    'dynamic_option';

                continue;
            }

            $key = strtolower($item->key->value);

            switch ($key) {
                case 'prefix':
                    $context['prefix'] =
                        $this->literalString($item->value);

                    if ($context['prefix'] === null) {
                        $context['unresolved_options'][] =
                            'prefix';
                    }
                    break;

                case 'as':
                    $name = $this->literalString(
                        $item->value
                    );

                    if ($name !== null) {
                        $context['name_prefix'] .= $name;
                    } else {
                        $context['unresolved_options'][] =
                            'as';
                    }
                    break;

                case 'middleware':
                case 'filter':
                    $values = $this->stringList(
                        $item->value
                    );

                    if ($values === null) {
                        $context['unresolved_options'][] =
                            $key;

                        break;
                    }

                    $target = $key === 'filter'
                        ? 'filters'
                        : 'middleware';

                    $context[$target] = array_merge(
                        $context[$target],
                        $values
                    );
                    break;

                case 'namespace':
                    $context['namespace'] =
                        $this->literalString($item->value);
                    break;

                default:
                    $context['unresolved_options'][] =
                        $key;
                    break;
            }
        }

        return $context;
    }

    private function emptyContext(): array
    {
        return [
            'prefix' => '',

            'name_prefix' => '',

            'middleware' => [],

            'filters' => [],

            'namespace' => null,

            'unresolved_options' => [],
        ];
    }

    private function isLaravelCall(
        Node\Expr\StaticCall $call
    ): bool {
        if (!$call->class instanceof Node\Name) {
            return false;
        }

        return in_array(
            strtolower(
                ltrim(
                    $call->class->toString(),
                    '\\'
                )
            ),
            [
                'route',
                'illuminate\support\facades\route',
            ],
            true
        );
    }

    private function isLaravelChain(
        Node\Expr $expression
    ): bool {
        for ($depth = 0; $depth < 32; $depth++) {
            if (
                $expression instanceof Node\Expr\StaticCall
            ) {
                return $this->isLaravelCall($expression);
            }

            if (
                !$expression instanceof Node\Expr\MethodCall
            ) {
                return false;
            }

            $expression = $expression->var;
        }

        return false;
    }

    private function isRoutesVariable(
        Node\Expr $expression
    ): bool {
        return
            $expression instanceof Node\Expr\Variable &&
            $expression->name === 'routes';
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

        $result = [];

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

            $result[] = $value;
        }

        return $result;
    }

    private function validArguments(
        array $arguments
    ): bool {
        foreach ($arguments as $argument) {
            if (
                $argument->unpack ||
                $argument->name !== null
            ) {
                return false;
            }
        }

        return true;
    }

    private function combinePaths(
        array $segments
    ): string {
        $segments = array_map(
            static fn(string $segment): string =>
                trim($segment, '/'),
            $segments
        );

        $segments = array_filter(
            $segments,
            static fn(string $segment): bool =>
                $segment !== ''
        );

        return '/' . implode('/', $segments);
    }

    private function uniqueSorted(
        array $values
    ): array {
        $values = array_values(
            array_unique($values)
        );

        sort($values, SORT_STRING);

        return $values;
    }
}
