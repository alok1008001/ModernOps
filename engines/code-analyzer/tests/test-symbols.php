<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;

$scanner = new FileScanner();
$parser = new PhpAstParser();
$analyzer = new SymbolAnalyzer();

$projectPath = dirname(__DIR__, 3)
    . '/samples/legacy-php';

try {
    $scan = $scanner->scan($projectPath);

    $report = [];

    $summary = [
        'files' => 0,
        'classes' => 0,
        'interfaces' => 0,
        'traits' => 0,
        'enums' => 0,
        'methods' => 0,
        'functions' => 0,
    ];

    foreach ($scan['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $symbols = $analyzer->analyze(
            $ast,
            $file['relative_path']
        );

        $report[] = [
            'file' => $file['relative_path'],
            'symbols' => $symbols,
        ];

        $summary['files']++;

        foreach ([
            'classes',
            'interfaces',
            'traits',
            'enums',
            'functions',
        ] as $category) {
            $summary[$category] += count(
                $symbols[$category]
            );
        }

        foreach ([
            'classes',
            'interfaces',
            'traits',
            'enums',
        ] as $category) {
            foreach ($symbols[$category] as $symbol) {
                $summary['methods'] += count(
                    $symbol['methods']
                );
            }
        }
    }

    $expected = [
        'files' => 3,
        'classes' => 2,
        'interfaces' => 0,
        'traits' => 0,
        'enums' => 0,
        'methods' => 4,
        'functions' => 2,
    ];

    if ($summary !== $expected) {
        throw new RuntimeException(
            'Unexpected symbol counts.'
        );
    }

    $controller = $report[0]['symbols']['classes'][0];
    $login = $controller['methods'][0];

    if (
        $controller['fully_qualified_name']
            !== 'Legacy\Controllers\UserController' ||

        $login['name'] !== 'login' ||

        $login['visibility'] !== 'public' ||

        count($login['parameters']) !== 2 ||

        $login['parameters'][0]['name'] !== 'email' ||

        $login['parameters'][0]['type'] !== 'string' ||

        $login['evidence']['start_line'] <= 0
    ) {
        throw new RuntimeException(
            'Symbol metadata validation failed.'
        );
    }

    echo "ModernOps Symbol Intelligence" . PHP_EOL;
    echo "=============================" . PHP_EOL;

    echo json_encode(
        [
            'summary' => $summary,
            'files' => $report,
        ],
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;
    echo "Symbol counts: PASSED" . PHP_EOL;
    echo "Parameter detection: PASSED" . PHP_EOL;
    echo "Namespace resolution: PASSED" . PHP_EOL;
    echo "Source evidence: PASSED" . PHP_EOL;
    echo "Symbol intelligence test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Symbol test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
