<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Architecture;

final class ArchitectureAnalyzer
{
    private const ROLES = [
        'controller' => [
            'controller',
            'controllers',
        ],
        'model' => [
            'model',
            'models',
        ],
        'service' => [
            'service',
            'services',
        ],
        'repository' => [
            'repository',
            'repositories',
        ],
        'middleware' => [
            'middleware',
        ],
        'helper' => [
            'helper',
            'helpers',
        ],
        'entity' => [
            'entity',
            'entities',
        ],
        'command' => [
            'command',
            'commands',
        ],
        'job' => [
            'job',
            'jobs',
        ],
        'event' => [
            'event',
            'events',
        ],
        'listener' => [
            'listener',
            'listeners',
        ],
        'policy' => [
            'policy',
            'policies',
        ],
    ];

    private const FRAMEWORK_BASE_CLASSES = [
        'illuminate\routing\controller' => 'controller',
        'illuminate\database\eloquent\model' => 'model',
        'illuminate\console\command' => 'command',
        'codeigniter\controller' => 'controller',
        'codeigniter\model' => 'model',
        'codeigniter\entity\entity' => 'entity',
        'ci_controller' => 'controller',
        'ci_model' => 'model',
        'symfony\bundle\frameworkbundle\controller\abstractcontroller'
            => 'controller',
        'symfony\component\console\command\command'
            => 'command',
    ];

    private const FRAMEWORK_INTERFACES = [
        'codeigniter\filters\filterinterface'
            => 'middleware',
        'illuminate\contracts\queue\shouldqueue'
            => 'job',
    ];

    public function analyze(array $files): array
    {
        $components = [];

        $summary = array_fill_keys(
            array_keys(self::ROLES),
            0
        );

        $summary['unknown'] = 0;

        foreach ($files as $file) {
            $symbols = $file['symbols'];

            foreach ($symbols['classes'] as $class) {
                $component = $this->classifyClass(
                    $class,
                    $file['file']
                );

                $components[] = $component;

                $summary[$component['role']]++;
            }

            foreach ($symbols['functions'] as $function) {
                $component = $this->classifyFunction(
                    $function,
                    $file['file']
                );

                $components[] = $component;

                $summary[$component['role']]++;
            }
        }

        return [
            'summary' => [
                'total_components' => count($components),

                'classified_components' =>
                    count($components)
                    - $summary['unknown'],

                'unclassified_components' =>
                    $summary['unknown'],

                'roles' => $summary,
            ],

            'components' => $components,
        ];
    }

    private function classifyClass(
        array $class,
        string $file
    ): array {
        $scores = [];
        $evidence = [];

        $name = $class['name'];

        $fullyQualifiedName =
            $class['fully_qualified_name'];

        $parent = strtolower(
            ltrim($class['extends'] ?? '', '\\')
        );

        // Detect known framework inheritance.
        if (isset(self::FRAMEWORK_BASE_CLASSES[$parent])) {
            $this->addEvidence(
                $scores,
                $evidence,
                self::FRAMEWORK_BASE_CLASSES[$parent],
                'framework_inheritance',
                $class['extends'],
                5
            );
        }

        // Detect known framework interfaces.
        foreach ($class['implements'] ?? [] as $interface) {
            $normalized = strtolower(
                ltrim($interface, '\\')
            );

            if (isset(self::FRAMEWORK_INTERFACES[$normalized])) {
                $this->addEvidence(
                    $scores,
                    $evidence,
                    self::FRAMEWORK_INTERFACES[$normalized],
                    'framework_interface',
                    $interface,
                    4
                );
            }
        }

        $normalizedName = strtolower($name);

        $namespaceParts = explode(
            '\\',
            strtolower($fullyQualifiedName)
        );

        array_pop($namespaceParts);

        $pathParts = explode(
            '/',
            strtolower(
                str_replace('\\', '/', $file)
            )
        );

        array_pop($pathParts);

        foreach (self::ROLES as $role => $keywords) {

            // Class naming convention.
            if (str_ends_with($normalizedName, $role)) {
                $this->addEvidence(
                    $scores,
                    $evidence,
                    $role,
                    'class_name',
                    $name,
                    2
                );
            }

            // Namespace convention.
            if (array_intersect($keywords, $namespaceParts)) {
                $this->addEvidence(
                    $scores,
                    $evidence,
                    $role,
                    'namespace',
                    $fullyQualifiedName,
                    2
                );
            }

            // Directory convention.
            if (array_intersect($keywords, $pathParts)) {
                $this->addEvidence(
                    $scores,
                    $evidence,
                    $role,
                    'file_path',
                    $file,
                    1
                );
            }
        }

        return $this->buildComponent(
            $name,
            $fullyQualifiedName,
            'class',
            $file,
            $class['evidence'],
            $scores,
            $evidence
        );
    }

    private function classifyFunction(
        array $function,
        string $file
    ): array {
        $scores = [];
        $evidence = [];

        $parts = explode(
            '/',
            strtolower(
                str_replace('\\', '/', $file)
            )
        );

        $filename = array_pop($parts);

        if (
            in_array('helpers', $parts, true) ||
            in_array('helper', $parts, true) ||
            str_ends_with($filename, '_helper.php') ||
            $filename === 'helpers.php'
        ) {
            $this->addEvidence(
                $scores,
                $evidence,
                'helper',
                'file_path',
                $file,
                3
            );
        }

        return $this->buildComponent(
            $function['name'],
            $function['fully_qualified_name'],
            'function',
            $file,
            $function['evidence'],
            $scores,
            $evidence
        );
    }

    private function addEvidence(
        array &$scores,
        array &$evidence,
        string $role,
        string $type,
        string $detail,
        int $weight
    ): void {
        $scores[$role] =
            ($scores[$role] ?? 0) + $weight;

        $evidence[] = [
            'role' => $role,
            'type' => $type,
            'detail' => $detail,
            'weight' => $weight,
        ];
    }

    private function buildComponent(
        string $name,
        string $fullyQualifiedName,
        string $symbolType,
        string $file,
        array $sourceEvidence,
        array $scores,
        array $evidence
    ): array {
        arsort($scores);

        $roles = array_keys($scores);

        $bestRole = $roles[0] ?? 'unknown';

        $bestScore = $scores[$bestRole] ?? 0;

        $ambiguous = isset($roles[1])
            && $scores[$roles[1]] === $bestScore;

        $role = $ambiguous
            ? 'unknown'
            : $bestRole;

        $confidence = match (true) {
            $ambiguous => 'low',
            $bestScore >= 5 => 'high',
            $bestScore >= 3 => 'medium',
            $bestScore > 0 => 'low',
            default => 'none',
        };

        return [
            'name' => $name,

            'fully_qualified_name' =>
                $fullyQualifiedName,

            'symbol_type' => $symbolType,

            'role' => $role,

            'confidence' => $confidence,

            'score' => $bestScore,

            'ambiguous' => $ambiguous,

            'file' => $file,

            'source_evidence' => $sourceEvidence,

            'classification_evidence' => $evidence,

            'candidate_scores' => $scores,
        ];
    }
}
