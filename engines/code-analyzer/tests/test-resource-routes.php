<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\ParentConnectingVisitor;

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Routes\ResourceRouteAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/resource-route-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new ResourceRouteAnalyzer();

    $scan = $scanner->scan($root);

    $routes = [];
    $resources = [];
    $methods = [];
    $resourceCounts = [];

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $traverser = new NodeTraverser();

        $traverser->addVisitor(
            new ParentConnectingVisitor()
        );

        $ast = $traverser->traverse($ast);

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $routes = array_merge(
            $routes,
            $result['routes']
        );

        $resources = array_merge(
            $resources,
            $result['resources']
        );

        unset($ast);
    }

    foreach ($routes as $route) {
        $method = $route['http_method'];

        $methods[$method] =
            ($methods[$method] ?? 0) + 1;

        $name = $route['resource_name'];

        $resourceCounts[$name] =
            ($resourceCounts[$name] ?? 0) + 1;
    }

    ksort($methods);
    ksort($resourceCounts);

    $expectedCounts = [
        'applications' => 8,
        'categories' => 6,
        'orders' => 3,
        'products' => 8,
        'reports' => 2,
        'users' => 6,
    ];

    $expectedMethods = [
        'DELETE' => 4,
        'GET' => 16,
        'PATCH' => 4,
        'POST' => 5,
        'PUT' => 4,
    ];

    if (
        count($scan['files']) !== 2 ||
        count($scan['skipped']) !== 0 ||
        count($resources) !== 6 ||
        count($routes) !== 33 ||
        $resourceCounts !== $expectedCounts ||
        $methods !== $expectedMethods
    ) {
        throw new RuntimeException(
            'Resource summary validation failed: ' .
            json_encode([
                'resources' => count($resources),
                'routes' => count($routes),
                'counts' => $resourceCounts,
                'methods' => $methods,
            ])
        );
    }

    $customParameterFound = false;
    $ci4PlaceholderFound = false;
    $namespaceFound = false;

    foreach ($routes as $route) {
        $name = $route['resource_name'];

        $action = $route['handler']['action'];

        if (
            $route['runtime_confirmed'] !== false ||
            $route['access_control_verified'] !== false ||
            $route['generated_from_resource'] !== true ||
            $route['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Source evidence validation failed.'
            );
        }

        if ($name === 'users') {
            if (
                $route['middleware'] !== ['auth:sanctum'] ||
                in_array($action, ['create', 'edit'], true)
            ) {
                throw new RuntimeException(
                    'API resource validation failed.'
                );
            }

            if (
                $route['handler']['controller'] ===
                'App\Http\Controllers\UserController'
            ) {
                $namespaceFound = true;
            }
        }

        if (
            $name === 'orders' &&
            !in_array(
                $action,
                ['index', 'show', 'store'],
                true
            )
        ) {
            throw new RuntimeException(
                'Only modifier validation failed.'
            );
        }

        if ($name === 'categories') {
            if (in_array(
                $action,
                ['create', 'edit'],
                true
            )) {
                throw new RuntimeException(
                    'Except modifier validation failed.'
                );
            }

            if (
                $route['path'] ===
                '/categories/{category_id}'
            ) {
                $customParameterFound = true;
            }
        }

        if ($name === 'applications') {
            if ($route['filters'] !== ['auth']) {
                throw new RuntimeException(
                    'CI4 filter validation failed.'
                );
            }

            if (
                $route['path'] ===
                '/applications/(:num)'
            ) {
                $ci4PlaceholderFound = true;
            }
        }
    }

    if (
        !$customParameterFound ||
        !$ci4PlaceholderFound ||
        !$namespaceFound
    ) {
        throw new RuntimeException(
            'Resource detail validation failed.'
        );
    }

    echo json_encode([
        'summary' => [
            'resource_declarations' => count($resources),
            'generated_routes' => count($routes),
            'http_methods' => $methods,
            'resource_counts' => $resourceCounts,
        ],

        'resources' => $resources,

        'routes' => $routes,

    ], JSON_PRETTY_PRINT |
       JSON_UNESCAPED_SLASHES |
       JSON_THROW_ON_ERROR) . PHP_EOL;

    echo PHP_EOL;

    echo "Laravel resource routes: PASSED" . PHP_EOL;
    echo "Laravel API resource routes: PASSED" . PHP_EOL;
    echo "CodeIgniter resource routes: PASSED" . PHP_EOL;
    echo "Only modifier: PASSED" . PHP_EOL;
    echo "Except modifier: PASSED" . PHP_EOL;
    echo "Custom parameters: PASSED" . PHP_EOL;
    echo "Middleware detection: PASSED" . PHP_EOL;
    echo "Filter detection: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Resource route intelligence test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Resource route test failed: " .
        $exception->getMessage() .
        PHP_EOL
    );

    exit(1);
}
