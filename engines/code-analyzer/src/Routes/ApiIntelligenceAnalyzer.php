<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\ParentConnectingVisitor;

final class ApiIntelligenceAnalyzer
{
    private RouteGroupAnalyzer $groupAnalyzer;

    private ResourceRouteAnalyzer $resourceAnalyzer;

    private ControllerMappingAnalyzer $mappingAnalyzer;

    private RequestResponseAnalyzer $contractAnalyzer;

    public function __construct()
    {
        $this->groupAnalyzer =
            new RouteGroupAnalyzer();

        $this->resourceAnalyzer =
            new ResourceRouteAnalyzer();

        $this->mappingAnalyzer =
            new ControllerMappingAnalyzer();

        $this->contractAnalyzer =
            new RequestResponseAnalyzer();
    }

    public function analyzeFile(
        array $ast,
        string $file
    ): array {
        $traverser = new NodeTraverser();

        $traverser->addVisitor(
            new ParentConnectingVisitor()
        );

        $ast = $traverser->traverse($ast);

        $groups = $this->groupAnalyzer->analyze(
            $ast,
            $file
        );

        $resources = $this->resourceAnalyzer->analyze(
            $ast,
            $file
        );

        $contracts = $this->contractAnalyzer->analyze(
            $ast,
            $file
        );

        $routes = $groups['routes'];

        foreach ($resources['routes'] as $route) {
            $route['declared_path'] = $route['path'];

            $route['effective_path'] = $route['path'];

            $route['route_name'] = null;

            $route['group_depth'] = 0;

            $route['group_evidence'] = [];

            $route['namespace_candidates'] = [];

            $route['unresolved_options'][] =
                'resource_group_context_not_verified';

            $routes[] = $route;
        }

        return [
            'file' => $file,

            'routes' => $routes,

            'groups' => $groups['groups'],

            'resources' => $resources['resources'],

            'contracts' => $contracts['contracts'],
        ];
    }

    public function buildReport(
        array $analyses,
        array $files
    ): array {
        $routes = [];
        $groups = [];
        $resources = [];
        $contracts = [];

        foreach ($analyses as $analysis) {
            foreach ($analysis['routes'] as $route) {
                $routes[] = $route;
            }

            foreach ($analysis['groups'] as $group) {
                $groups[] = $group;
            }

            foreach ($analysis['resources'] as $resource) {
                $resources[] = $resource;
            }

            foreach ($analysis['contracts'] as $contract) {
                $contracts[] = $contract;
            }
        }

        $mappingReport =
            $this->mappingAnalyzer->analyze(
                $routes,
                $files
            );

        $contractIndex =
            $this->buildContractIndex($contracts);

        $endpoints = [];

        $methods = [];
        $frameworks = [];
        $middleware = [];
        $filters = [];
        $paths = [];

        $summary = [
            'total_endpoints' => count($routes),

            'total_groups' => count($groups),

            'resource_declarations' =>
                count($resources),

            'resource_endpoints' => 0,

            'named_endpoints' => 0,

            'resolved_handlers' => 0,

            'unresolved_handlers' => 0,

            'closure_handlers' => 0,

            'method_contracts' => count($contracts),

            'endpoints_with_contracts' => 0,

            'endpoints_with_access_control_candidates' => 0,

            'request_input_references' => 0,

            'validation_field_references' => 0,

            'response_candidate_references' => 0,

            'duplicate_route_candidates' => 0,
        ];

        foreach ($routes as $index => $route) {
            $mapping =
                $mappingReport['mappings'][$index];

            $contract = $this->resolveContract(
                $mapping,
                $contractIndex
            );

            $endpoint = [
                'id' => $this->endpointId($route),

                'framework' => $route['framework'],

                'http_method' => $route['http_method'],

                'declared_path' =>
                    $route['declared_path']
                    ?? $route['path']
                    ?? null,

                'effective_path' =>
                    array_key_exists('effective_path', $route)
                        ? $route['effective_path']
                        : ($route['path'] ?? null),

                'route_name' =>
                    $route['route_name'] ?? null,

                'generated_from_resource' =>
                    $route['generated_from_resource']
                    ?? false,

                'group_depth' =>
                    $route['group_depth'] ?? 0,

                'middleware' =>
                    $route['middleware'] ?? [],

                'filters' =>
                    $route['filters'] ?? [],

                'handler' =>
                    $route['handler'] ?? [],

                'controller_mapping' => $mapping,

                'contract_status' =>
                    $contract['status'],

                'request_response_contract' =>
                    $contract['contract'],

                'unresolved_options' =>
                    $route['unresolved_options'] ?? [],

                'duplicate_candidate' => false,

                'runtime_confirmed' => false,

                'access_control_verified' => false,

                'evidence' => $route['evidence'],

                'group_evidence' =>
                    $route['group_evidence'] ?? [],
            ];

            $method = $endpoint['http_method'];

            $framework = $endpoint['framework'];

            $methods[$method] =
                ($methods[$method] ?? 0) + 1;

            $frameworks[$framework] =
                ($frameworks[$framework] ?? 0) + 1;

            if ($endpoint['effective_path'] !== null) {
                $paths[] = $endpoint['effective_path'];
            }

            if ($endpoint['route_name'] !== null) {
                $summary['named_endpoints']++;
            }

            if ($endpoint['generated_from_resource']) {
                $summary['resource_endpoints']++;
            }

            if ($mapping['status'] === 'resolved') {
                $summary['resolved_handlers']++;
            } elseif ($mapping['status'] === 'closure') {
                $summary['closure_handlers']++;
            } else {
                $summary['unresolved_handlers']++;
            }

            if (
                $endpoint['middleware'] !== [] ||
                $endpoint['filters'] !== []
            ) {
                $summary[
                    'endpoints_with_access_control_candidates'
                ]++;
            }

            foreach ($endpoint['middleware'] as $item) {
                $middleware[] = $item;
            }

            foreach ($endpoint['filters'] as $item) {
                $filters[] = $item;
            }

            if ($contract['contract'] !== null) {
                $summary['endpoints_with_contracts']++;

                $summary['request_input_references'] +=
                    count($contract['contract']['inputs']);

                $summary['validation_field_references'] +=
                    count($contract['contract']['validation']);

                $summary['response_candidate_references'] +=
                    count($contract['contract']['responses']);
            }

            $endpoints[] = $endpoint;
        }

        $duplicates = $this->detectDuplicates(
            $endpoints
        );

        foreach ($duplicates as $duplicate) {
            foreach ($duplicate['indexes'] as $index) {
                $endpoints[$index]['duplicate_candidate'] =
                    true;

                $summary['duplicate_route_candidates']++;
            }
        }

        ksort($methods);
        ksort($frameworks);

        $middleware = $this->uniqueSorted($middleware);
        $filters = $this->uniqueSorted($filters);
        $paths = $this->uniqueSorted($paths);

        $summary['unique_paths'] = count($paths);

        $summary['middleware_types'] =
            count($middleware);

        $summary['filter_types'] =
            count($filters);

        $summary['http_methods'] = $methods;

        $summary['frameworks'] = $frameworks;

        return [
            'summary' => $summary,

            'middleware' => $middleware,

            'filters' => $filters,

            'paths' => $paths,

            'groups' => $groups,

            'resources' => $resources,

            'contracts' => $contracts,

            'duplicate_candidates' => $duplicates,

            'controller_mapping_summary' =>
                $mappingReport['summary'],

            'endpoints' => $endpoints,

            'limitations' => [
                'Static analysis only.',
                'Runtime routes are not verified.',
                'Resource group context is not resolved.',
                'Inherited controller methods are not resolved.',
                'Global middleware is not evaluated.',
                'Duplicate candidates may belong to separate applications.',
                'Contract references may repeat across endpoints.',
                'Response schemas are not runtime verified.',
            ],
        ];
    }

    private function buildContractIndex(
        array $contracts
    ): array {
        $index = [];

        foreach ($contracts as $contract) {
            $key = $this->methodKey(
                $contract['controller'],
                $contract['method']
            );

            $index[$key][] = $contract;
        }

        return $index;
    }

    private function resolveContract(
        array $mapping,
        array $index
    ): array {
        if ($mapping['status'] !== 'resolved') {
            return [
                'status' => 'handler_not_resolved',
                'contract' => null,
            ];
        }

        $key = $this->methodKey(
            $mapping['controller']['fully_qualified_name'],
            $mapping['method']['name']
        );

        $candidates = $index[$key] ?? [];

        $matches = [];

        foreach ($candidates as $candidate) {
            if (
                $candidate['evidence']['file'] ===
                $mapping['method']['evidence']['file'] &&

                $candidate['evidence']['start_line'] ===
                $mapping['method']['evidence']['start_line']
            ) {
                $matches[] = $candidate;
            }
        }

        if ($matches === []) {
            return [
                'status' => 'no_contract_detected',
                'contract' => null,
            ];
        }

        if (count($matches) !== 1) {
            return [
                'status' => 'ambiguous_contract',
                'contract' => null,
            ];
        }

        return [
            'status' => 'resolved',
            'contract' => $matches[0],
        ];
    }

    private function detectDuplicates(
        array $endpoints
    ): array {
        $index = [];

        foreach ($endpoints as $position => $endpoint) {
            if ($endpoint['effective_path'] === null) {
                continue;
            }

            if (
                in_array(
                    'resource_group_context_not_verified',
                    $endpoint['unresolved_options'],
                    true
                )
            ) {
                continue;
            }

            $key = json_encode([
                $endpoint['framework'],
                $endpoint['http_method'],
                $endpoint['effective_path'],
            ], JSON_THROW_ON_ERROR);

            $index[$key][] = $position;
        }

        $duplicates = [];

        foreach ($index as $positions) {
            if (count($positions) < 2) {
                continue;
            }

            $first = $endpoints[$positions[0]];

            $duplicates[] = [
                'framework' => $first['framework'],

                'http_method' => $first['http_method'],

                'path' => $first['effective_path'],

                'count' => count($positions),

                'indexes' => $positions,

                'runtime_confirmed' => false,
            ];
        }

        return $duplicates;
    }

    private function endpointId(array $route): string
    {
        $identity = [
            $route['framework'],

            $route['http_method'],

            $route['path'] ?? null,

            $route['effective_path'] ?? null,

            $route['handler'] ?? [],

            $route['evidence']['file'],

            $route['evidence']['start_line'],

            $route['evidence']['end_line'],
        ];

        return 'ep_' . substr(
            hash(
                'sha256',
                json_encode(
                    $identity,
                    JSON_INVALID_UTF8_SUBSTITUTE |
                    JSON_THROW_ON_ERROR
                )
            ),
            0,
            32
        );
    }

    private function methodKey(
        string $controller,
        string $method
    ): string {
        return strtolower(
            ltrim($controller, '\\')
            . '::'
            . $method
        );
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
