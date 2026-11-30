<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Report;

final class ReportBuilder
{
    private const ENGINE_VERSION = '0.5.0';

    private const SCHEMA_VERSION = '1.4';

    public function build(
        array $files,
        array $errors,
        array $skipped,
        float $startedAt,
        array $framework = [],
        array $architecture = [],
        array $database = [],
        array $api = []
    ): array {
        $namespaces = [];

        $summary = [
            'discovered_files' =>
                count($files)
                + count($errors)
                + count($skipped),

            'analyzed_files' => count($files),

            'failed_files' => count($errors),

            'skipped_files' => count($skipped),

            'total_source_bytes' => 0,

            'classes' => 0,

            'interfaces' => 0,

            'traits' => 0,

            'enums' => 0,

            'methods' => 0,

            'functions' => 0,

            'namespaces' => 0,
        ];

        foreach ($files as $file) {
            $summary['total_source_bytes'] +=
                $file['size_bytes'] ?? 0;

            $symbols = $file['symbols'] ?? [];

            foreach ([
                'classes',
                'interfaces',
                'traits',
                'enums',
                'functions',
            ] as $type) {
                $summary[$type] +=
                    count($symbols[$type] ?? []);
            }

            foreach ([
                'classes',
                'interfaces',
                'traits',
                'enums',
            ] as $type) {
                foreach ($symbols[$type] ?? [] as $symbol) {
                    $summary['methods'] +=
                        count($symbol['methods'] ?? []);
                }
            }

            foreach ($symbols['namespaces'] ?? [] as $namespace) {
                if (is_string($namespace)) {
                    $namespaces[] = $namespace;
                }
            }
        }

        $namespaces = array_values(
            array_unique($namespaces)
        );

        sort($namespaces, SORT_STRING);

        $summary['namespaces'] = count($namespaces);

        $status = 'completed';

        if ($files === []) {
            $status = 'no_files_analyzed';
        } elseif (
            $errors !== [] ||
            $skipped !== [] ||
            ($framework['warnings'] ?? []) !== []
        ) {
            $status = 'completed_with_warnings';
        }

        return [
            'engine' => [
                'name' => 'ModernOps PHP Analyzer',

                'version' => self::ENGINE_VERSION,

                'schema_version' => self::SCHEMA_VERSION,
            ],

            'analysis' => [
                'type' => 'static_analysis',

                'language' => 'PHP',

                'status' => $status,

                'generated_at' => gmdate('c'),

                'duration_ms' => round(
                    (microtime(true) - $startedAt) * 1000,
                    2
                ),

                'runtime_verified' => false,
            ],

            'framework' => $framework,

            'summary' => $summary,

            'architecture' => $architecture,

            'database' => $database,

            'api' => $api,

            'namespaces' => $namespaces,

            'files' => $files,

            'errors' => $errors,

            'skipped' => $skipped,
        ];
    }
}
