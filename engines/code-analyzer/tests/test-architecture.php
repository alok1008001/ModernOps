<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;
use ModernOps\Analyzer\Architecture\ArchitectureAnalyzer;

try {
    $root = dirname(__DIR__, 3)
        . '/samples/legacy-php';

    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $symbolAnalyzer = new SymbolAnalyzer();

    $architectureAnalyzer =
        new ArchitectureAnalyzer();

    $scanResult = $scanner->scan($root);

    $files = [];

    foreach ($scanResult['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $symbols = $symbolAnalyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $files[] = [
            'file' => $file['relative_path'],

            'size_bytes' => $file['size_bytes'],

            'symbols' => $symbols,
        ];
    }

    $result = $architectureAnalyzer->analyze(
        $files
    );

    echo "ModernOps Architecture Intelligence"
        . PHP_EOL;

    echo "==================================="
        . PHP_EOL;

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    $summary = $result['summary'];

    $roles = $summary['roles'];

    if (
        $summary['total_components'] !== 4 ||
        $summary['classified_components'] !== 4 ||
        $summary['unclassified_components'] !== 0 ||
        $roles['controller'] !== 1 ||
        $roles['model'] !== 1 ||
        $roles['helper'] !== 2
    ) {
        throw new RuntimeException(
            'Architecture summary test failed.'
        );
    }

    $expected = [
        'UserController' => 'controller',
        'UserModel' => 'model',
        'formatDate' => 'helper',
        'calculateTotal' => 'helper',
    ];

    foreach ($result['components'] as $component) {
        $name = $component['name'];

        if (
            !isset($expected[$name]) ||
            $component['role'] !== $expected[$name]
        ) {
            throw new RuntimeException(
                'Component classification failed: '
                . $name
            );
        }

        if (
            empty($component['classification_evidence']) ||
            $component['source_evidence']['start_line'] < 1
        ) {
            throw new RuntimeException(
                'Missing component evidence: '
                . $name
            );
        }

        unset($expected[$name]);

        echo $name
            . ': '
            . $component['role']
            . ' - PASSED'
            . PHP_EOL;
    }

    if ($expected !== []) {
        throw new RuntimeException(
            'Expected components were not found.'
        );
    }

    echo PHP_EOL;

    echo "Architecture summary: PASSED"
        . PHP_EOL;

    echo "Component classification: PASSED"
        . PHP_EOL;

    echo "Source evidence: PASSED"
        . PHP_EOL;

    echo "Architecture intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Architecture test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
