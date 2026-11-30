<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

use PhpParser\Node;
use PhpParser\NodeFinder;

final class RouteAnalyzer
{
    private NodeFinder $nodeFinder;

    private const HTTP_METHODS = [
        'get' => 'GET',
        'post' => 'POST',
        'put' => 'PUT',
        'patch' => 'PATCH',
        'delete' => 'DELETE',
        'options' => 'OPTIONS',
        'head' => 'HEAD',
        'any' => 'ANY',
    ];

    public function __construct()
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        $routes = [];

        $nodes = $this->nodeFinder->find(
            $ast,
            static function (Node $node): bool {
                return
                    $node instanceof Node\Expr\StaticCall ||
                    $node instanceof Node\Expr\MethodCall ||
                    $node instanceof Node\Expr\Assign;
            }
        );

        foreach ($nodes as $node) {
            $route = match (true) {
                $node instanceof Node\Expr\StaticCall =>
                    $this->analyzeLaravel($node, $file),

                $node instanceof Node\Expr\MethodCall =>
                    $this->analyzeCodeIgniter4($node, $file),

                $node instanceof Node\Expr\Assign =>
                    $this->analyzeCodeIgniter3($node, $file),

                default => null,
            };

            if ($route !== null) {
                $routes[] = $route;
            }
        }

        $methods = [];
        $frameworks = [];
        $paths = [];

        foreach ($routes as $route) {
            $method = $route['http_method'];
            $framework = $route['framework'];

            $methods[$method] =
                ($methods[$method] ?? 0) + 1;

            $frameworks[$framework] =
                ($frameworks[$framework] ?? 0) + 1;

            if ($route['path'] !== null) {
                $paths[] = $route['path'];
            }
        }

        $paths = array_values(array_unique($paths));

        sort($paths);
        ksort($methods);
        ksort($frameworks);

        return [
            'summary' => [
                'total_routes' => count($routes),

                'unique_paths' => count($paths),

                'resolved_handlers' => count(
                    array_filter(
                        $routes,
                        static fn(array $route): bool =>
                            $route['handler']['type']
                                !== 'unresolved'
                    )
                ),

                'http_methods' => $methods,

                'frameworks' => $frameworks,
            ],

            'paths' => $paths,

            'routes' => $routes,
        ];
    }

    private function analyzeLaravel(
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
            'route',
            'illuminate\support\facades\route',
        ], true)) {
            return null;
        }

        $method = strtolower(
            $call->name->toString()
        );

        if (!isset(self::HTTP_METHODS[$method])) {
            return null;
        }

        $arguments = $call->getArgs();

        if (!$this->validArguments($arguments)) {
            return null;
        }

        return $this->buildRoute(
            'laravel',
            self::HTTP_METHODS[$method],
            $this->stringArgument($arguments, 0),
            $this->resolveHandler(
                $arguments[1]->value ?? null
            ),
            $call,
            $file
        );
    }

    private function analyzeCodeIgniter4(
        Node\Expr\MethodCall $call,
        string $file
    ): ?array {
        if (
            !$call->var instanceof Node\Expr\Variable ||
            $call->var->name !== 'routes' ||
            !$call->name instanceof Node\Identifier ||
            $call->isFirstClassCallable()
        ) {
            return null;
        }

        $method = strtolower(
            $call->name->toString()
        );

        $httpMethod = $method === 'add'
            ? 'ANY'
            : (self::HTTP_METHODS[$method] ?? null);

        if ($httpMethod === null) {
            return null;
        }

        $arguments = $call->getArgs();

        if (!$this->validArguments($arguments)) {
            return null;
        }

        return $this->buildRoute(
            'codeigniter4_style',
            $httpMethod,
            $this->stringArgument($arguments, 0),
            $this->resolveHandler(
                $arguments[1]->value ?? null
            ),
            $call,
            $file
        );
    }

    private function analyzeCodeIgniter3(
        Node\Expr\Assign $assignment,
        string $file
    ): ?array {
        $target = $assignment->var;

        if (!$target instanceof Node\Expr\ArrayDimFetch) {
            return null;
        }

        $httpMethod = 'ANY';

        $pathNode = $target->dim;

        $base = $target->var;

        // Supports $route['path']['get'].
        if ($base instanceof Node\Expr\ArrayDimFetch) {
            if (!$pathNode instanceof Node\Scalar\String_) {
                return null;
            }

            $method = strtolower($pathNode->value);

            if (!isset(self::HTTP_METHODS[$method])) {
                return null;
            }

            $httpMethod = self::HTTP_METHODS[$method];

            $pathNode = $base->dim;

            $base = $base->var;
        }

        if (
            !$base instanceof Node\Expr\Variable ||
            $base->name !== 'route' ||
            !$pathNode instanceof Node\Scalar\String_
        ) {
            return null;
        }

        $path = $pathNode->value;

        // Reserved CI3 configuration entries.
        if (in_array($path, [
            'default_controller',
            '404_override',
            'translate_uri_dashes',
        ], true)) {
            return null;
        }

        return $this->buildRoute(
            'codeigniter3_style',
            $httpMethod,
            $path,
            $this->resolveHandler($assignment->expr),
            $assignment,
            $file
        );
    }

    private function resolveHandler(
        ?Node\Expr $expression
    ): array {
        $handler = [
            'type' => 'unresolved',
            'controller' => null,
            'action' => null,
        ];

        if ($expression instanceof Node\Expr\Array_) {
            $items = $expression->items;

            if (count($items) !== 2) {
                return $handler;
            }

            foreach ($items as $item) {
                if (
                    $item === null ||
                    $item->unpack ||
                    $item->key !== null
                ) {
                    return $handler;
                }
            }

            $controller = $items[0]->value;

            $action = $items[1]->value;

            if (
                $controller instanceof Node\Expr\ClassConstFetch &&
                $controller->class instanceof Node\Name &&
                $controller->name instanceof Node\Identifier &&
                strtolower(
                    $controller->name->toString()
                ) === 'class' &&
                $action instanceof Node\Scalar\String_
            ) {
                $className =
                    $controller->class->toString();

                if (
                    in_array(
                        strtolower($className),
                        ['self', 'static', 'parent'],
                        true
                    ) ||
                    !$this->validIdentifier($action->value)
                ) {
                    return $handler;
                }

                return [
                    'type' => 'controller_action',

                    'controller' => $className,

                    'action' => $action->value,
                ];
            }
        }

        if ($expression instanceof Node\Scalar\String_) {
            $value = trim($expression->value);

            // Remove trailing positional parameter forwarding.
            $value = preg_replace(
                '~(?:/\$[1-9][0-9]*)+$~D',
                '',
                $value
            ) ?? $value;

            // Laravel Controller@method
            // CI4 Controller::method
            foreach (['@', '::'] as $separator) {
                if (!str_contains($value, $separator)) {
                    continue;
                }

                $parts = explode(
                    $separator,
                    $value,
                    2
                );

                if (
                    $this->validClassName($parts[0]) &&
                    $this->validIdentifier($parts[1])
                ) {
                    return [
                        'type' => 'controller_action',

                        'controller' => $parts[0],

                        'action' => $parts[1],
                    ];
                }
            }

            // CI3 controller/method/$1
            $parts = explode('/', $value);

            if (
                count($parts) >= 2 &&
                $this->validIdentifier($parts[0]) &&
                $this->validIdentifier($parts[1])
            ) {
                return [
                    'type' => 'controller_action',

                    'controller' => $parts[0],

                    'action' => $parts[1],
                ];
            }
        }

        if (
            $expression instanceof Node\Expr\Closure ||
            $expression instanceof Node\Expr\ArrowFunction
        ) {
            $handler['type'] = 'closure';

            return $handler;
        }

        return $handler;
    }

    private function buildRoute(
        string $framework,
        string $httpMethod,
        ?string $path,
        array $handler,
        Node $node,
        string $file
    ): array {
        $normalizedPath = $this->normalizePath($path);

        return [
            'framework' => $framework,

            'http_method' => $httpMethod,

            'path' => $normalizedPath,

            'parameters' => $this->extractParameters(
                $normalizedPath
            ),

            'handler' => $handler,

            'confidence' =>
                $normalizedPath !== null &&
                $handler['type'] !== 'unresolved'
                    ? 'medium'
                    : 'low',

            'runtime_confirmed' => false,

            'evidence' => [
                'file' => $file,

                'start_line' => $node->getStartLine(),

                'end_line' => $node->getEndLine(),

                'detection_method' =>
                    'ast_route_declaration_candidate',
            ],
        ];
    }

    private function normalizePath(
        ?string $path
    ): ?string {
        if ($path === null) {
            return null;
        }

        $path = trim($path);

        if (
            strlen($path) > 2048 ||
            preg_match('/[\x00-\x1F\x7F]/', $path) === 1 ||
            str_contains($path, '://')
        ) {
            return null;
        }

        return '/' . trim($path, '/');
    }

    private function extractParameters(
        ?string $path
    ): array {
        if ($path === null) {
            return [];
        }

        $parameters = [];

        preg_match_all(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(\?)?\}/',
            $path,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $parameters[] = [
                'name' => $match[1],

                'type' => 'unspecified',

                'optional' =>
                    ($match[2] ?? '') === '?',

                'syntax' => 'named',
            ];
        }

        preg_match_all(
            '/\(:(num|any|segment|alpha|alphanum|hash)\)/i',
            $path,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $index => $match) {
            $parameters[] = [
                'name' => 'param' . ($index + 1),

                'type' => strtolower($match[1]),

                'optional' => false,

                'syntax' => 'codeigniter_placeholder',
            ];
        }

        return $parameters;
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

    private function stringArgument(
        array $arguments,
        int $index
    ): ?string {
        $value = $arguments[$index]->value ?? null;

        return $value instanceof Node\Scalar\String_
            ? $value->value
            : null;
    }

    private function validIdentifier(
        string $value
    ): bool {
        return preg_match(
            '/^[a-zA-Z_][a-zA-Z0-9_]*$/D',
            $value
        ) === 1;
    }

    private function validClassName(
        string $value
    ): bool {
        $parts = explode('\\', ltrim($value, '\\'));

        foreach ($parts as $part) {
            if (!$this->validIdentifier($part)) {
                return false;
            }
        }

        return $parts !== [];
    }
}
