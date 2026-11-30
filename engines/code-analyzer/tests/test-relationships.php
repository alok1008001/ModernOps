<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Database\RelationshipAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/relationship-php';

    $scanner = new FileScanner();
    $parser = new PhpAstParser();
    $analyzer = new RelationshipAnalyzer();

    $scanResult = $scanner->scan($root);

    $relationships = [];
    $models = [];
    $types = [];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $result = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $relationships = array_merge(
            $relationships,
            $result['relationships']
        );

        $models = array_merge(
            $models,
            $result['models']
        );

        foreach (
            $result['summary']['relationship_types']
            as $type => $count
        ) {
            $types[$type] =
                ($types[$type] ?? 0) + $count;
        }
    }

    $models = array_values(array_unique($models));

    sort($models);
    ksort($types);

    $expectedTypes = [
        'inverse' => 3,
        'many_to_many' => 2,
        'one_to_many' => 2,
        'one_to_one' => 1,
    ];

    if (
        count($scanResult['files']) !== 5 ||
        count($scanResult['skipped']) !== 0 ||
        count($relationships) !== 8 ||
        count($models) !== 5 ||
        $types !== $expectedTypes
    ) {
        throw new RuntimeException(
            'Relationship summary validation failed.'
        );
    }

    $expected = [
        'Sample\Models\User::posts' => [
            'Sample\Models\Post',
            'one_to_many',
            'user_id',
        ],
        'Sample\Models\User::profile' => [
            'Sample\Models\Profile',
            'one_to_one',
            'user_id',
        ],
        'Sample\Models\User::roles' => [
            'Sample\Models\Role',
            'many_to_many',
            null,
        ],
        'Sample\Models\Post::user' => [
            'Sample\Models\User',
            'inverse',
            'user_id',
        ],
        'Sample\Models\Post::comments' => [
            'Sample\Models\Comment',
            'one_to_many',
            'post_id',
        ],
        'Sample\Models\Profile::user' => [
            'Sample\Models\User',
            'inverse',
            'user_id',
        ],
        'Sample\Models\Role::users' => [
            'Sample\Models\User',
            'many_to_many',
            null,
        ],
        'Sample\Models\Comment::post' => [
            'Sample\Models\Post',
            'inverse',
            'post_id',
        ],
    ];

    foreach ($relationships as $relationship) {
        $key = $relationship['source_model']
            . '::'
            . $relationship['source_method'];

        $actual = [
            $relationship['target_model'],
            $relationship['relationship_type'],
            $relationship['foreign_key'],
        ];

        if (
            !isset($expected[$key]) ||
            $actual !== $expected[$key]
        ) {
            throw new RuntimeException(
                'Incorrect relationship: ' . $key
            );
        }

        if (
            $relationship['runtime_confirmed'] !== false ||
            $relationship['evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Relationship evidence validation failed.'
            );
        }

        if (
            $relationship['relationship_type']
                === 'many_to_many'
        ) {
            if (
                $relationship['pivot_table'] !== 'role_user'
            ) {
                throw new RuntimeException(
                    'Pivot table detection failed.'
                );
            }

            $expectedPivotKeys =
                $relationship['source_model']
                    === 'Sample\Models\User'
                    ? ['user_id', 'role_id']
                    : ['role_id', 'user_id'];

            if ([
                $relationship['foreign_pivot_key'],
                $relationship['related_pivot_key'],
            ] !== $expectedPivotKeys) {
                throw new RuntimeException(
                    'Pivot key detection failed.'
                );
            }
        }

        unset($expected[$key]);
    }

    if ($expected !== []) {
        throw new RuntimeException(
            'Expected relationships are missing.'
        );
    }

    $report = [
        'summary' => [
            'files' => count($scanResult['files']),
            'total_models' => count($models),
            'total_relationships' =>
                count($relationships),
            'relationship_types' => $types,
        ],

        'models' => $models,

        'relationships' => $relationships,
    ];

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;

    echo "Model discovery: PASSED" . PHP_EOL;
    echo "Relationship detection: PASSED" . PHP_EOL;
    echo "Target model resolution: PASSED" . PHP_EOL;
    echo "Foreign key detection: PASSED" . PHP_EOL;
    echo "Pivot table detection: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Relationship intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Relationship test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
