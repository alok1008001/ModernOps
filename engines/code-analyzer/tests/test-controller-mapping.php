<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;
use ModernOps\Analyzer\Routes\RouteAnalyzer;
use ModernOps\Analyzer\Routes\ControllerMappingAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/controller-mapping-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $symbolAnalyzer = new SymbolAnalyzer();

    $routeAnalyzer = new RouteAnalyzer();

    $mappingAnalyzer =
        new ControllerMappingAnalyzer();

    $scan = $scanner->scan($root);

    $files = [];

    $routes = [];

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $relativePath =
            $file['relative_path'];

        $symbols = $symbolAnalyzer->analyze(
            $ast,
            $relativePath
        );

        $files[] = [
            'file' => $relativePath,

            'size_bytes' =>
                $file['size_bytes'],

            'symbols' => $symbols,
        ];

        $result = $routeAnalyzer->analyze(
            $ast,
            $relativePath
        );

        $routes = array_merge(
            $routes,
            $result['routes']
        );

        unset($ast);
    }

    $report = $mappingAnalyzer->analyze(
        $routes,
        $files
    );

    $summary = $report['summary'];

    $expectedStatuses = [
        'resolved' => 8,

        'controller_not_found' => 1,

        'method_not_found' => 2,

        'method_not_public' => 1,

        'method_abstract' => 0,

        'ambiguous_controller' => 1,

        'ambiguous_method' => 0,

        'closure' => 1,

        'unresolved_handler' => 0,
    ];

    if (
        count($scan['files']) !== 6 ||
        count($scan['skipped']) !== 0 ||
        $summary['total_routes'] !== 14 ||
        $summary['indexed_classes'] !== 4 ||
        $summary['resolved_handlers'] !== 8 ||
        $summary['unresolved_handlers'] !== 5 ||
        $summary['statuses'] !== $expectedStatuses
    ) {
        throw new RuntimeException(
            'Mapping summary validation failed: '
            . json_encode($summary)
        );
    }

    $parameterFound = false;

    $ambiguousFound = false;

    $privateMethodFound = false;

    $ci4HandlerFound = false;

    foreach ($report['mappings'] as $mapping) {
        if ($mapping['runtime_confirmed'] !== false) {
            throw new RuntimeException(
                'Unexpected runtime confirmation.'
            );
        }

        if (
            $mapping['route_evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Invalid route evidence.'
            );
        }

        if ($mapping['status'] === 'resolved') {
            if (
                $mapping['controller']['evidence']['start_line'] < 1 ||
                $mapping['method']['evidence']['start_line'] < 1
            ) {
                throw new RuntimeException(
                    'Invalid controller source evidence.'
                );
            }
        }

        if (
            $mapping['path'] === '/users/{id}' &&
            $mapping['http_method'] === 'GET' &&
            $mapping['status'] === 'resolved'
        ) {
            $parameters =
                $mapping['method']['parameters'];

            if (
                $mapping['controller']['fully_qualified_name']
                    === 'App\Http\Controllers\UserController' &&
                count($parameters) === 1 &&
                $parameters[0]['name'] === 'id' &&
                $parameters[0]['type'] === 'int' &&
                $mapping['method']['return_type'] === 'array'
            ) {
                $parameterFound = true;
            }
        }

        if (
            $mapping['path'] === '/ambiguous' &&
            $mapping['status'] === 'ambiguous_controller' &&
            count($mapping['candidates']) === 2
        ) {
            $ambiguousFound = true;
        }

        if (
            $mapping['path'] === '/internal' &&
            $mapping['status'] === 'method_not_public' &&
            $mapping['method']['visibility'] === 'private'
        ) {
            $privateMethodFound = true;
        }

        if (
            $mapping['path'] === '/applications/(:num)' &&
            $mapping['http_method'] === 'GET' &&
            $mapping['status'] === 'resolved' &&
            $mapping['method']['name'] === 'show'
        ) {
            $ci4HandlerFound = true;
        }
    }

    if (
        !$parameterFound ||
        !$ambiguousFound ||
        !$privateMethodFound ||
        !$ci4HandlerFound
    ) {
        throw new RuntimeException(
            'Mapping detail validation failed.'
        );
    }

    // An explicitly qualified missing class must not
    // accidentally resolve to a similarly named class.
    $negativeRoute = [
        'framework' => 'laravel',

        'http_method' => 'GET',

        'path' => '/negative-test',

        'handler' => [
            'type' => 'controller_action',

            'controller' =>
                'Missing\Namespace\UserController',

            'action' => 'index',
        ],

        'evidence' => [
            'file' => 'synthetic.php',

            'start_line' => 1,

            'end_line' => 1,
        ],
    ];

    $negative = $mappingAnalyzer->analyze(
        [$negativeRoute],
        $files
    );

    if (
        $negative['mappings'][0]['status']
            !== 'controller_not_found'
    ) {
        throw new RuntimeException(
            'Qualified namespace isolation failed.'
        );
    }

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Controller indexing: PASSED" . PHP_EOL;

    echo "Laravel handler resolution: PASSED" . PHP_EOL;

    echo "CodeIgniter handler resolution: PASSED" . PHP_EOL;

    echo "Missing controller detection: PASSED" . PHP_EOL;

    echo "Missing method detection: PASSED" . PHP_EOL;

    echo "Method visibility detection: PASSED" . PHP_EOL;

    echo "Ambiguous controller detection: PASSED" . PHP_EOL;

    echo "Parameter extraction: PASSED" . PHP_EOL;

    echo "Namespace isolation: PASSED" . PHP_EOL;

    echo "Source evidence: PASSED" . PHP_EOL;

    echo "Controller mapping intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Controller mapping test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
