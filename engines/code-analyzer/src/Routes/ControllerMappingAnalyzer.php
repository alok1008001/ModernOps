<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Routes;

final class ControllerMappingAnalyzer
{
    public function analyze(
        array $routes,
        array $files
    ): array {
        $index = $this->buildClassIndex($files);

        $mappings = [];

        $statuses = [
            'resolved' => 0,
            'controller_not_found' => 0,
            'method_not_found' => 0,
            'method_not_public' => 0,
            'method_abstract' => 0,
            'ambiguous_controller' => 0,
            'ambiguous_method' => 0,
            'closure' => 0,
            'unresolved_handler' => 0,
        ];

        foreach ($routes as $route) {
            $mapping = $this->resolveRoute(
                $route,
                $index
            );

            $mappings[] = $mapping;

            $statuses[$mapping['status']]++;
        }

        return [
            'summary' => [
                'total_routes' => count($routes),

                'indexed_classes' =>
                    $index['class_count'],

                'resolved_handlers' =>
                    $statuses['resolved'],

                'unresolved_handlers' =>
                    count($routes)
                    - $statuses['resolved']
                    - $statuses['closure'],

                'statuses' => $statuses,
            ],

            'mappings' => $mappings,

            'limitations' => [
                'Static source resolution only.',
                'Inherited methods are not resolved.',
                'Trait methods are not resolved.',
                'Runtime controller aliases are not resolved.',
                'Short class names may be ambiguous.',
                'Missing findings do not prove runtime failure.',
            ],
        ];
    }

    private function buildClassIndex(
        array $files
    ): array {
        $qualified = [];

        $shortNames = [];

        $classCount = 0;

        foreach ($files as $file) {
            $classes =
                $file['symbols']['classes'] ?? [];

            foreach ($classes as $class) {
                $name = $class['name'];

                $qualifiedName =
                    $class['fully_qualified_name'];

                $qualifiedKey = $this->normalize(
                    $qualifiedName
                );

                $shortKey = $this->normalize(
                    $name
                );

                $entry = [
                    'name' => $name,

                    'fully_qualified_name' =>
                        $qualifiedName,

                    'file' => $file['file'],

                    'abstract' =>
                        $class['abstract'] ?? false,

                    'extends' =>
                        $class['extends'] ?? null,

                    'methods' =>
                        $class['methods'] ?? [],

                    'evidence' =>
                        $class['evidence'],
                ];

                $qualified[$qualifiedKey][] =
                    $entry;

                $shortNames[$shortKey][] =
                    $entry;

                $classCount++;
            }
        }

        return [
            'qualified' => $qualified,

            'short_names' => $shortNames,

            'class_count' => $classCount,
        ];
    }

    private function resolveRoute(
        array $route,
        array $index
    ): array {
        $handler = $route['handler'] ?? [];

        $controller =
            $handler['controller'] ?? null;

        $action =
            $handler['action'] ?? null;

        $mapping = [
            'framework' => $route['framework'],

            'http_method' =>
                $route['http_method'],

            'path' =>
                array_key_exists('effective_path', $route)
                    ? $route['effective_path']
                    : ($route['path'] ?? null),

            'route_name' =>
                $route['route_name'] ?? null,

            'declared_controller' =>
                $controller,

            'declared_action' =>
                $action,

            'status' =>
                'unresolved_handler',

            'resolution_method' => null,

            'confidence' => 'none',

            'controller' => null,

            'method' => null,

            'candidates' => [],

            'warnings' => [],

            'runtime_confirmed' => false,

            'route_evidence' =>
                $route['evidence'],
        ];

        if (($handler['type'] ?? null) === 'closure') {
            $mapping['status'] = 'closure';

            return $mapping;
        }

        if (
            !is_string($controller) ||
            $controller === '' ||
            !is_string($action) ||
            $action === ''
        ) {
            return $mapping;
        }

        $key = $this->normalize($controller);

        $matches = [];

        $resolutionMethod = null;

        // Explicit qualified class names must match
        // exactly. Do not fall back to another namespace.
        if (str_contains($controller, '\\')) {
            $matches =
                $index['qualified'][$key] ?? [];

            $resolutionMethod = 'qualified_name';
        } else {
            // First consider declared namespace context.
            foreach (
                $route['namespace_candidates'] ?? []
                as $namespace
            ) {
                $qualifiedName = $this->normalize(
                    trim($namespace, '\\')
                    . '\\'
                    . $controller
                );

                foreach (
                    $index['qualified'][$qualifiedName] ?? []
                    as $candidate
                ) {
                    $matches[] = $candidate;
                }
            }

            if ($matches !== []) {
                $resolutionMethod =
                    'declared_namespace';
            } else {
                $matches =
                    $index['short_names'][$key] ?? [];

                $resolutionMethod =
                    'short_class_name';
            }
        }

        $mapping['resolution_method'] =
            $resolutionMethod;

        if ($matches === []) {
            $mapping['status'] =
                'controller_not_found';

            return $mapping;
        }

        if (count($matches) > 1) {
            $mapping['status'] =
                'ambiguous_controller';

            foreach ($matches as $candidate) {
                $mapping['candidates'][] = [
                    'fully_qualified_name' =>
                        $candidate['fully_qualified_name'],

                    'file' =>
                        $candidate['file'],

                    'evidence' =>
                        $candidate['evidence'],
                ];
            }

            return $mapping;
        }

        $class = $matches[0];

        $mapping['controller'] = [
            'name' => $class['name'],

            'fully_qualified_name' =>
                $class['fully_qualified_name'],

            'file' => $class['file'],

            'abstract' => $class['abstract'],

            'extends' => $class['extends'],

            'evidence' => $class['evidence'],
        ];

        $mapping['confidence'] =
            $resolutionMethod === 'qualified_name'
                ? 'high'
                : 'medium';

        if ($class['abstract']) {
            $mapping['warnings'][] =
                'Controller class is abstract.';
        }

        $methodMatches = [];

        foreach ($class['methods'] as $method) {
            if (
                strcasecmp(
                    $method['name'],
                    $action
                ) === 0
            ) {
                $methodMatches[] = $method;
            }
        }

        if ($methodMatches === []) {
            $mapping['status'] =
                'method_not_found';

            $mapping['warnings'][] =
                'Method may be inherited or supplied by a trait.';

            return $mapping;
        }

        if (count($methodMatches) > 1) {
            $mapping['status'] =
                'ambiguous_method';

            return $mapping;
        }

        $method = $methodMatches[0];

        $mapping['method'] = [
            'name' => $method['name'],

            'visibility' =>
                $method['visibility'],

            'static' =>
                $method['static'] ?? false,

            'abstract' =>
                $method['abstract'] ?? false,

            'parameters' =>
                $method['parameters'] ?? [],

            'parameter_count' =>
                count($method['parameters'] ?? []),

            'return_type' =>
                $method['return_type'] ?? null,

            'evidence' =>
                $method['evidence'],
        ];

        if ($method['visibility'] !== 'public') {
            $mapping['status'] =
                'method_not_public';

            return $mapping;
        }

        if ($method['abstract'] ?? false) {
            $mapping['status'] =
                'method_abstract';

            return $mapping;
        }

        $mapping['status'] = 'resolved';

        return $mapping;
    }

    private function normalize(
        string $value
    ): string {
        return strtolower(
            ltrim($value, '\\')
        );
    }
}
