<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\ParentConnectingVisitor;

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Routes\RouteGroupAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/route-group-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $analyzer = new RouteGroupAnalyzer();

    $scan = $scanner->scan($root);

    $routes = [];

    $groups = [];

    $middleware = [];

    $filters = [];

    $groupedRoutes = 0;

    $namedRoutes = 0;

    $accessControlCandidates = 0;

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        // Connect AST parent nodes so fluent route
        // modifiers can be discovered.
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

        $groups = array_merge(
            $groups,
            $result['groups']
        );

        $middleware = array_merge(
            $middleware,
            $result['middleware']
        );

        $filters = array_merge(
            $filters,
            $result['filters']
        );

        $groupedRoutes +=
            $result['summary']['grouped_routes'];

        $namedRoutes +=
            $result['summary']['named_routes'];

        $accessControlCandidates +=
            $result['summary']['access_control_candidates'];

        unset($ast);
    }

    $middleware = array_values(
        array_unique($middleware)
    );

    $filters = array_values(
        array_unique($filters)
    );

    sort($middleware);

    sort($filters);

    if (
        count($scan['files']) !== 2 ||
        count($scan['skipped']) !== 0 ||
        count($routes) !== 11 ||
        count($groups) !== 5 ||
        $groupedRoutes !== 9 ||
        $namedRoutes !== 7 ||
        count($middleware) !== 5 ||
        count($filters) !== 4 ||
        $accessControlCandidates !== 9
    ) {
        throw new RuntimeException(
            'Route group summary validation failed.'
        );
    }

    $expected = [
        'laravel:GET:/api/users' => [
            'middleware' => ['auth:sanctum'],
            'filters' => [],
            'name' => 'api.users.index',
            'depth' => 1,
        ],

        'laravel:POST:/api/users' => [
            'middleware' => [
                'auth:sanctum',
                'permission:create',
            ],
            'filters' => [],
            'name' => 'api.users.store',
            'depth' => 1,
        ],

        'laravel:GET:/api/admin/reports' => [
            'middleware' => [
                'auth:sanctum',
                'admin',
            ],
            'filters' => [],
            'name' => 'api.admin.reports.index',
            'depth' => 2,
        ],

        'laravel:DELETE:/api/admin/users/{id}' => [
            'middleware' => [
                'auth:sanctum',
                'admin',
                'permission:delete',
            ],
            'filters' => [],
            'name' => 'api.admin.users.destroy',
            'depth' => 2,
        ],

        'laravel:GET:/public/status' => [
            'middleware' => ['throttle:60,1'],
            'filters' => [],
            'name' => 'public.status',
            'depth' => 1,
        ],

        'laravel:GET:/health' => [
            'middleware' => [],
            'filters' => [],
            'name' => 'health',
            'depth' => 0,
        ],

        'codeigniter4_style:GET:/api/applications' => [
            'middleware' => [],
            'filters' => ['auth'],
            'name' => 'applications.index',
            'depth' => 1,
        ],

        'codeigniter4_style:POST:/api/applications' => [
            'middleware' => [],
            'filters' => [
                'auth',
                'permission:create',
            ],
            'name' => null,
            'depth' => 1,
        ],

        'codeigniter4_style:GET:/api/admin/reports' => [
            'middleware' => [],
            'filters' => ['auth', 'admin'],
            'name' => null,
            'depth' => 2,
        ],

        'codeigniter4_style:DELETE:/api/admin/applications/(:num)' => [
            'middleware' => [],
            'filters' => [
                'auth',
                'admin',
                'permission:delete',
            ],
            'name' => null,
            'depth' => 2,
        ],

        'codeigniter4_style:GET:/health' => [
            'middleware' => [],
            'filters' => [],
            'name' => null,
            'depth' => 0,
        ],
    ];

    foreach ($routes as $route) {
        $key = $route['framework']
            . ':'
            . $route['http_method']
            . ':'
            . $route['effective_path'];

        if (!isset($expected[$key])) {
            throw new RuntimeException(
                'Unexpected route: ' . $key
            );
        }

        $target = $expected[$key];

        if (
            $route['middleware'] !== $target['middleware'] ||
            $route['filters'] !== $target['filters'] ||
            $route['route_name'] !== $target['name'] ||
            $route['group_depth'] !== $target['depth']
        ) {
            throw new RuntimeException(
                'Route context validation failed: '
                . $key
            );
        }

        if (
            $route['access_control_verified'] !== false ||
            $route['runtime_confirmed'] !== false ||
            $route['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Evidence validation failed: ' . $key
            );
        }

        unset($expected[$key]);
    }

    if ($expected !== []) {
        throw new RuntimeException(
            'Some expected routes were not detected.'
        );
    }

    $report = [
        'summary' => [
            'total_routes' => count($routes),
            'total_groups' => count($groups),
            'grouped_routes' => $groupedRoutes,
            'named_routes' => $namedRoutes,
            'middleware_types' => count($middleware),
            'filter_types' => count($filters),
            'access_control_candidates' =>
                $accessControlCandidates,
        ],

        'middleware' => $middleware,

        'filters' => $filters,

        'groups' => $groups,

        'routes' => $routes,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Laravel route groups: PASSED" . PHP_EOL;

    echo "CodeIgniter route groups: PASSED" . PHP_EOL;

    echo "Nested route prefixes: PASSED" . PHP_EOL;

    echo "Middleware inheritance candidates: PASSED"
        . PHP_EOL;

    echo "Filter inheritance candidates: PASSED"
        . PHP_EOL;

    echo "Route name resolution: PASSED" . PHP_EOL;

    echo "Source evidence: PASSED" . PHP_EOL;

    echo "Route group intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Route group test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
