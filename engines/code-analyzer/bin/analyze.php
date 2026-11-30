<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;
use ModernOps\Analyzer\Report\ReportBuilder;
use ModernOps\Analyzer\Framework\FrameworkDetector;
use ModernOps\Analyzer\Architecture\ArchitectureAnalyzer;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

if ($argc !== 2) {
    fwrite(
        STDERR,
        "ModernOps PHP Analyzer" . PHP_EOL .
        "Usage: php bin/analyze.php <project-directory>" .
        PHP_EOL
    );

    exit(1);
}

$projectDirectory = $argv[1];

$startedAt = microtime(true);

try {
    $scanner = new FileScanner();

    $parser = new PhpAstParser();

    $symbolAnalyzer = new SymbolAnalyzer();

    $reportBuilder = new ReportBuilder();

    $frameworkDetector = new FrameworkDetector();

    $architectureAnalyzer = new ArchitectureAnalyzer();

    // Phase 1: Framework discovery.
    $framework = $frameworkDetector->detect(
        $projectDirectory
    );

    // Phase 2: Source file discovery.
    $scanResult = $scanner->scan(
        $projectDirectory
    );

    $files = [];

    $errors = [];

    // Phase 3: AST and symbol analysis.
    foreach ($scanResult['files'] as $file) {
        try {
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

            unset($ast);

        } catch (\PhpParser\Error $exception) {
            $errors[] = [
                'file' => $file['relative_path'],

                'error_type' => 'syntax_error',

                'line' => $exception->getStartLine(),

                'message' =>
                    'Unable to parse PHP source file.',
            ];

        } catch (Throwable $exception) {
            $errors[] = [
                'file' => $file['relative_path'],

                'error_type' => 'analysis_error',

                'message' =>
                    'Unable to analyze source file.',
            ];
        }
    }

    // Phase 4: Architecture intelligence.
    $architecture = $architectureAnalyzer->analyze(
        $files
    );

    // Phase 5: Unified report generation.
    $report = $reportBuilder->build(
        $files,
        $errors,
        $scanResult['skipped'],
        $startedAt,
        $framework,
        $architecture
    );

    echo json_encode(
        $report,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    $exitCode = match (
        $report['analysis']['status']
    ) {
        'completed' => 0,

        'completed_with_warnings' => 2,

        default => 3,
    };

    exit($exitCode);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "ModernOps analysis failed. " .
        "Check the project directory and configuration." .
        PHP_EOL
    );

    exit(1);
}
