<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Report;

final class ReportBuilder
{
    private const ENGINE_VERSION = '0.4.0';

    private const SCHEMA_VERSION = '1.3';

    public function build(
        array $files,
        array $errors,
        array $skipped,
        float $startedAt,
        array $framework = [],
        array $architecture = [],
        array $database = []
    ): array {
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
        ];

        $namespaces = [];

        $categories = [
            'classes',
            'interfaces',
            'traits',
            'enums',
        ];

        foreach ($files as $file) {
            $symbols = $file['symbols'];

            $summary['total_source_bytes'] +=
                $file['size_bytes'];

            foreach (
                $symbols['namespaces']
                as $namespace
            ) {
                $namespaces[] = $namespace;
            }

            foreach ($categories as $category) {
                $summary[$category] += count(
                    $symbols[$category]
                );

                foreach (
                    $symbols[$category]
                    as $symbol
                ) {
                    $summary['methods'] += count(
                        $symbol['methods']
                    );
                }
            }

            $summary['functions'] += count(
                $symbols['functions']
            );
        }

        $namespaces = array_values(
            array_unique($namespaces)
        );

        sort($namespaces);

        $summary['namespaces'] =
            count($namespaces);

        $frameworkWarnings =
            $framework['warnings'] ?? [];

        $status = match (true) {
            count($files) === 0 =>
                'no_files_analyzed',

            count($errors) > 0 ||
            count($skipped) > 0 ||
            count($frameworkWarnings) > 0 =>
                'completed_with_warnings',

            default => 'completed',
        };

        return [
            'engine' => [
                'name' => 'ModernOps PHP Analyzer',

                'version' => self::ENGINE_VERSION,

                'schema_version' =>
                    self::SCHEMA_VERSION,
            ],

            'analysis' => [
                'type' => 'static_analysis',

                'language' => 'PHP',

                'status' => $status,

                'generated_at' => gmdate('c'),

                'duration_ms' => round(
                    (microtime(true) - $startedAt)
                    * 1000,
                    2
                ),
            ],

            'framework' => $framework,

            'summary' => $summary,

            'architecture' => $architecture,

            'database' => $database,

            'namespaces' => $namespaces,

            'files' => $files,

            'errors' => $errors,

            'skipped' => $skipped,
        ];
    }
}
