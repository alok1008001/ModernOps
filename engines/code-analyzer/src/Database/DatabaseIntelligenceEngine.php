<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Database;

final class DatabaseIntelligenceEngine
{
    private DatabaseAnalyzer $databaseAnalyzer;

    private QueryAnalyzer $queryAnalyzer;

    private RelationshipAnalyzer $relationshipAnalyzer;

    private JoinAnalyzer $joinAnalyzer;

    private SchemaAnalyzer $schemaAnalyzer;

    public function __construct()
    {
        $this->databaseAnalyzer =
            new DatabaseAnalyzer();

        $this->queryAnalyzer =
            new QueryAnalyzer();

        $this->relationshipAnalyzer =
            new RelationshipAnalyzer();

        $this->joinAnalyzer =
            new JoinAnalyzer();

        $this->schemaAnalyzer =
            new SchemaAnalyzer();
    }

    public function analyze(
        array $ast,
        string $file
    ): array {
        return [
            'database' =>
                $this->databaseAnalyzer->analyze(
                    $ast,
                    $file
                ),

            'queries' =>
                $this->queryAnalyzer->analyze(
                    $ast,
                    $file
                ),

            'relationships' =>
                $this->relationshipAnalyzer->analyze(
                    $ast,
                    $file
                ),

            'joins' =>
                $this->joinAnalyzer->analyze(
                    $ast,
                    $file
                ),

            'schema' =>
                $this->schemaAnalyzer->analyze(
                    $ast,
                    $file
                ),
        ];
    }

    public function aggregate(
        array $results
    ): array {
        $tables = [];

        $models = [];

        $modelMappings = [];

        $queryCandidates = [];

        $queryCalls = [];

        $relationships = [];

        $joins = [];

        $schemaDefinitions = [];

        $sqlOperations = [];

        $queryOperations = [];

        $relationshipTypes = [];

        $joinTypes = [];

        $schemaOperations = [];

        $columnCount = 0;

        $foreignKeyCount = 0;

        $indexCount = 0;

        foreach ($results as $result) {
            $database = $result['database'];

            $query = $result['queries'];

            $relationship = $result['relationships'];

            $join = $result['joins'];

            $schema = $result['schema'];

            // Collect discovered table references.
            foreach ([
                $database['tables'],
                $query['tables'],
                $join['tables'],
                $schema['tables'],
            ] as $tableList) {
                foreach ($tableList as $table) {
                    $tables[$table] = true;
                }
            }

            foreach (
                $database['model_mappings']
                as $mapping
            ) {
                $modelMappings[] = $mapping;

                $models[$mapping['model']] = true;
            }

            foreach (
                $database['query_candidates']
                as $candidate
            ) {
                $queryCandidates[] = $candidate;
            }

            foreach ($query['queries'] as $call) {
                $queryCalls[] = $call;
            }

            foreach (
                $relationship['models']
                as $model
            ) {
                $models[$model] = true;
            }

            foreach (
                $relationship['relationships']
                as $item
            ) {
                $relationships[] = $item;

                if ($item['pivot_table'] !== null) {
                    $tables[$item['pivot_table']] = true;
                }

                if ($item['through_model'] !== null) {
                    $models[$item['through_model']] = true;
                }
            }

            foreach ($join['joins'] as $item) {
                $joins[] = $item;
            }

            foreach (
                $schema['definitions']
                as $definition
            ) {
                $schemaDefinitions[] = $definition;

                foreach (
                    $definition['foreign_keys']
                    as $foreignKey
                ) {
                    $referencedTable =
                        $foreignKey['referenced_table'];

                    if ($referencedTable !== null) {
                        $tables[$referencedTable] = true;
                    }
                }
            }

            $columnCount +=
                $schema['summary']['column_definitions'];

            $foreignKeyCount +=
                $schema['summary']['foreign_keys'];

            $indexCount +=
                $schema['summary']['indexes'];

            $this->mergeCounts(
                $sqlOperations,
                $database['summary']['operations']
            );

            $this->mergeCounts(
                $queryOperations,
                $query['summary']['operations']
            );

            $this->mergeCounts(
                $relationshipTypes,
                $relationship['summary']['relationship_types']
            );

            $this->mergeCounts(
                $joinTypes,
                $join['summary']['join_types']
            );

            $this->mergeCounts(
                $schemaOperations,
                $schema['summary']['operations']
            );
        }

        $tables = array_keys($tables);

        $models = array_keys($models);

        sort($tables, SORT_STRING);

        sort($models, SORT_STRING);

        ksort($sqlOperations);

        ksort($queryOperations);

        ksort($relationshipTypes);

        ksort($joinTypes);

        ksort($schemaOperations);

        return [
            'summary' => [
                'analyzed_files' => count($results),

                'total_tables' => count($tables),

                'total_models' => count($models),

                'model_mappings' =>
                    count($modelMappings),

                'sql_string_candidates' =>
                    count($queryCandidates),

                'database_call_candidates' =>
                    count($queryCalls),

                'relationship_candidates' =>
                    count($relationships),

                'join_candidates' =>
                    count($joins),

                'schema_operations' =>
                    count($schemaDefinitions),

                'column_definitions' => $columnCount,

                'foreign_keys' => $foreignKeyCount,

                'indexes' => $indexCount,
            ],

            'tables' => $tables,

            'models' => $models,

            'model_mappings' => $modelMappings,

            'sql' => [
                'operations' => $sqlOperations,

                'candidates' => $queryCandidates,
            ],

            'queries' => [
                'operations' => $queryOperations,

                'calls' => $queryCalls,
            ],

            'relationships' => [
                'types' => $relationshipTypes,

                'items' => $relationships,
            ],

            'joins' => [
                'types' => $joinTypes,

                'items' => $joins,
            ],

            'schema' => [
                'operations' => $schemaOperations,

                'definitions' => $schemaDefinitions,
            ],

            'limitations' => [
                'Static analysis only.',
                'Database execution is not confirmed.',
                'Table references may not exist at runtime.',
                'SQL strings and call findings may overlap.',
                'Schema findings include rollback operations.',
                'Dynamic expressions may remain unresolved.',
            ],
        ];
    }

    private function mergeCounts(
        array &$target,
        array $source
    ): void {
        foreach ($source as $key => $count) {
            $target[$key] =
                ($target[$key] ?? 0) + $count;
        }
    }
}
