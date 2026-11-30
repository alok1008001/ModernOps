<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;
use ModernOps\Analyzer\Routes\ApiIntelligenceAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/unified-api-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $symbolAnalyzer = new SymbolAnalyzer();

    $apiAnalyzer = new ApiIntelligenceAnalyzer();

    $scan = $scanner->scan($root);

    $files = [];

    $analyses = [];

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $relativePath = $file['relative_path'];

        $files[] = [
            'file' => $relativePath,

            'size_bytes' => $file['size_bytes'],

            'symbols' => $symbolAnalyzer->analyze(
                $ast,
                $relativePath
            ),
        ];

        $analyses[] = $apiAnalyzer->analyzeFile(
            $ast,
            $relativePath
        );

        unset($ast);
    }

    $report = $apiAnalyzer->buildReport(
        $analyses,
        $files
    );

    $summary = $report['summary'];

    $expected = [
        'total_endpoints' => 13,

        'total_groups' => 1,

        'resource_declarations' => 1,

        'resource_endpoints' => 6,

        'resolved_handlers' => 11,

        'unresolved_handlers' => 1,

        'closure_handlers' => 1,

        'method_contracts' => 6,

        'endpoints_with_contracts' => 11,

        'endpoints_with_access_control_candidates' => 3,

        'duplicate_route_candidates' => 2,
    ];

    foreach ($expected as $key => $value) {
        if ($summary[$key] !== $value) {
            throw new RuntimeException(
                "Summary mismatch: {$key}. "
                . "Expected {$value}, "
                . "received {$summary[$key]}"
            );
        }
    }

    $expectedMethods = [
        'DELETE' => 1,
        'GET' => 7,
        'PATCH' => 1,
        'POST' => 3,
        'PUT' => 1,
    ];

    if ($summary['http_methods'] !== $expectedMethods) {
        throw new RuntimeException(
            'HTTP method distribution mismatch.'
        );
    }

    $authenticatedEndpointFound = false;

    $validationContractFound = false;

    $ci4ContractFound = false;

    $missingHandlerFound = false;

    $resourceContractFound = false;

    $ids = [];

    foreach ($report['endpoints'] as $endpoint) {
        $ids[] = $endpoint['id'];

        if (
            $endpoint['runtime_confirmed'] !== false ||
            $endpoint['access_control_verified'] !== false
        ) {
            throw new RuntimeException(
                'Unexpected runtime confirmation.'
            );
        }

        if (
            $endpoint['effective_path'] === '/api/users' &&
            $endpoint['http_method'] === 'GET' &&
            $endpoint['middleware'] === ['auth:sanctum'] &&
            $endpoint['contract_status'] === 'resolved'
        ) {
            $authenticatedEndpointFound = true;
        }

        if (
            $endpoint['effective_path'] === '/api/users' &&
            $endpoint['http_method'] === 'POST'
        ) {
            $contract =
                $endpoint['request_response_contract'];

            if (
                $contract !== null &&
                count($contract['validation']) === 2 &&
                $contract['responses'][0]['status_code'] === 201
            ) {
                $validationContractFound = true;
            }
        }

        if (
            $endpoint['effective_path'] === '/applications' &&
            $endpoint['framework'] === 'codeigniter4_style' &&
            $endpoint['filters'] === ['auth']
        ) {
            $contract =
                $endpoint['request_response_contract'];

            if (
                $contract !== null &&
                count($contract['inputs']) === 2 &&
                $contract['responses'][0]['status_code'] === 201
            ) {
                $ci4ContractFound = true;
            }
        }

        if (
            $endpoint['effective_path'] === '/missing' &&
            $endpoint['controller_mapping']['status']
                === 'method_not_found' &&
            $endpoint['request_response_contract'] === null
        ) {
            $missingHandlerFound = true;
        }

        if (
            $endpoint['generated_from_resource'] &&
            $endpoint['http_method'] === 'PATCH' &&
            $endpoint['contract_status'] === 'resolved'
        ) {
            $resourceContractFound = true;
        }
    }

    if (
        count($scan['files']) !== 4 ||
        count($scan['skipped']) !== 0 ||
        count(array_unique($ids)) !== count($ids) ||
        !$authenticatedEndpointFound ||
        !$validationContractFound ||
        !$ci4ContractFound ||
        !$missingHandlerFound ||
        !$resourceContractFound
    ) {
        throw new RuntimeException(
            'API integration validation failed.'
        );
    }

    if (
        count($report['duplicate_candidates']) !== 1 ||
        $report['duplicate_candidates'][0]['path']
            !== '/duplicate' ||
        $report['duplicate_candidates'][0]['count'] !== 2
    ) {
        throw new RuntimeException(
            'Duplicate route validation failed.'
        );
    }

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Route aggregation: PASSED" . PHP_EOL;

    echo "Resource route integration: PASSED" . PHP_EOL;

    echo "Controller mapping integration: PASSED" . PHP_EOL;

    echo "Request contract integration: PASSED" . PHP_EOL;

    echo "Response contract integration: PASSED" . PHP_EOL;

    echo "Middleware and filter integration: PASSED" . PHP_EOL;

    echo "Missing handler detection: PASSED" . PHP_EOL;

    echo "Duplicate route detection: PASSED" . PHP_EOL;

    echo "Endpoint identity generation: PASSED" . PHP_EOL;

    echo "Unified API intelligence test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "API intelligence test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
