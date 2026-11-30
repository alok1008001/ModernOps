<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Routes\RouteAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/route-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new RouteAnalyzer();

    $scanResult = $scanner->scan($root);

    $routes = [];
    $paths = [];
    $methods = [];
    $frameworks = [];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $routes = array_merge(
            $routes,
            $result['routes']
        );

        $paths = array_merge(
            $paths,
            $result['paths']
        );

        foreach (
            $result['summary']['http_methods']
            as $method => $count
        ) {
            $methods[$method] =
                ($methods[$method] ?? 0) + $count;
        }

        foreach (
            $result['summary']['frameworks']
            as $framework => $count
        ) {
            $frameworks[$framework] =
                ($frameworks[$framework] ?? 0) + $count;
        }
    }

    $paths = array_values(array_unique($paths));

    sort($paths);
    ksort($methods);
    ksort($frameworks);

    $expectedMethods = [
        'ANY' => 2,
        'DELETE' => 3,
        'GET' => 8,
        'POST' => 3,
        'PUT' => 1,
    ];

    $expectedFrameworks = [
        'codeigniter3_style' => 5,
        'codeigniter4_style' => 5,
        'laravel' => 7,
    ];

    if (
        count($scanResult['files']) !== 3 ||
        count($scanResult['skipped']) !== 0 ||
        count($routes) !== 17 ||
        count($paths) !== 12 ||
        $methods !== $expectedMethods ||
        $frameworks !== $expectedFrameworks
    ) {
        throw new RuntimeException(
            'Route summary validation failed: ' .
            json_encode([
                'routes' => count($routes),
                'paths' => count($paths),
                'methods' => $methods,
                'frameworks' => $frameworks,
            ])
        );
    }

    $namedParameters = 0;

    $placeholderParameters = 0;

    $optionalParameters = 0;

    $closureRoutes = 0;

    $controllerRoutes = 0;

    $forwardedHandlerFound = false;

    foreach ($routes as $route) {
        if (
            $route['runtime_confirmed'] !== false ||
            $route['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Route evidence validation failed.'
            );
        }

        if ($route['handler']['type'] === 'closure') {
            $closureRoutes++;
        }

        if (
            $route['handler']['type']
                === 'controller_action'
        ) {
            $controllerRoutes++;
        }

        foreach ($route['parameters'] as $parameter) {
            if ($parameter['syntax'] === 'named') {
                $namedParameters++;
            }

            if (
                $parameter['syntax']
                    === 'codeigniter_placeholder'
            ) {
                $placeholderParameters++;
            }

            if ($parameter['optional'] === true) {
                $optionalParameters++;
            }
        }

        if (
            $route['framework'] === 'codeigniter4_style' &&
            $route['http_method'] === 'GET' &&
            $route['path'] === '/applications/(:num)' &&
            $route['handler']['controller']
                === 'ApplicationController' &&
            $route['handler']['action'] === 'show'
        ) {
            $forwardedHandlerFound = true;
        }

        if (
            $route['framework'] === 'laravel' &&
            $route['path'] === '/users' &&
            $route['http_method'] === 'GET' &&
            $route['handler']['controller']
                !== 'App\Http\Controllers\UserController'
        ) {
            throw new RuntimeException(
                'Laravel namespace resolution failed.'
            );
        }
    }

    if (
        $namedParameters !== 4 ||
        $placeholderParameters !== 5 ||
        $optionalParameters !== 1 ||
        $closureRoutes !== 1 ||
        $controllerRoutes !== 16 ||
        !$forwardedHandlerFound
    ) {
        throw new RuntimeException(
            'Route detail validation failed.'
        );
    }

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),
            'total_routes' => count($routes),
            'unique_paths' => count($paths),
            'controller_routes' => $controllerRoutes,
            'closure_routes' => $closureRoutes,
            'http_methods' => $methods,
            'frameworks' => $frameworks,
        ],

        'paths' => $paths,

        'routes' => $routes,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Laravel route discovery: PASSED" . PHP_EOL;
    echo "CodeIgniter 3 route discovery: PASSED" . PHP_EOL;
    echo "CodeIgniter 4 route discovery: PASSED" . PHP_EOL;
    echo "HTTP method detection: PASSED" . PHP_EOL;
    echo "Controller resolution: PASSED" . PHP_EOL;
    echo "URL parameter detection: PASSED" . PHP_EOL;
    echo "Closure route detection: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Route intelligence test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Route test failed: " .
        $exception->getMessage() .
        PHP_EOL
    );

    exit(1);
}
