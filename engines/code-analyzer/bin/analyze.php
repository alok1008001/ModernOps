<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;
use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Analyzer\SymbolAnalyzer;
use ModernOps\Analyzer\Report\ReportBuilder;
use ModernOps\Analyzer\Framework\FrameworkDetector;
use ModernOps\Analyzer\Architecture\ArchitectureAnalyzer;
use ModernOps\Analyzer\Database\DatabaseIntelligenceEngine;
use ModernOps\Analyzer\Routes\ApiIntelligenceAnalyzer;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

if ($argc !== 2) {
    fwrite(
        STDERR,
        "ModernOps PHP Analyzer v0.5.0"
        . PHP_EOL
        . "Usage: php bin/analyze.php <project-directory>"
        . PHP_EOL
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

    $architectureAnalyzer =
        new ArchitectureAnalyzer();

    $databaseEngine =
        new DatabaseIntelligenceEngine();

    $apiEngine =
        new ApiIntelligenceAnalyzer();

    // Detect the application framework.
    $framework = $frameworkDetector->detect(
        $projectDirectory
    );

    // Discover PHP source files.
    $scanResult = $scanner->scan(
        $projectDirectory
    );

    $files = [];

    $errors = [];

    $databaseResults = [];

    $apiResults = [];

    foreach ($scanResult['files'] as $file) {
        try {
            $relativePath =
                $file['relative_path'];

            // Parse PHP without executing it.
            $ast = $parser->parse(
                $file['absolute_path']
            );

            // Extract classes, methods and functions.
            $symbols = $symbolAnalyzer->analyze(
                $ast,
                $relativePath
            );

            // Analyze database usage.
            $databaseResult =
                $databaseEngine->analyze(
                    $ast,
                    $relativePath
                );

            // Analyze routes and API contracts.
            $apiResult =
                $apiEngine->analyzeFile(
                    $ast,
                    $relativePath
                );

            // Store results only after all per-file
            // analysis stages complete successfully.
            $files[] = [
                'file' => $relativePath,

                'size_bytes' =>
                    $file['size_bytes'],

                'symbols' => $symbols,
            ];

            $databaseResults[] = $databaseResult;

            $apiResults[] = $apiResult;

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

        } finally {
            unset(
                $ast,
                $symbols,
                $databaseResult,
                $apiResult
            );
        }
    }

    // Build application architecture inventory.
    $architecture =
        $architectureAnalyzer->analyze($files);

    // Aggregate database intelligence.
    $database =
        $databaseEngine->aggregate(
            $databaseResults
        );

    unset($databaseResults);

    // Resolve routes against the complete class index.
    $api = $apiEngine->buildReport(
        $apiResults,
        $files
    );

    unset($apiResults);

    // Generate the complete application report.
    $report = $reportBuilder->build(
        $files,
        $errors,
        $scanResult['skipped'],
        $startedAt,
        $framework,
        $architecture,
        $database,
        $api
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
        "ModernOps analysis failed. "
        . "Check the project directory and configuration."
        . PHP_EOL
    );

    exit(1);
}
