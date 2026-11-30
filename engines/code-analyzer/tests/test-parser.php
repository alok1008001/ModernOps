<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Parser\PhpAstParser;
use ModernOps\Analyzer\Scanner\FileScanner;
use PhpParser\NodeFinder;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;

$scanner = new FileScanner();
$parser = new PhpAstParser();
$finder = new NodeFinder();

$projectPath = dirname(__DIR__, 3)
    . '/samples/legacy-php';

try {
    $result = $scanner->scan($projectPath);

    $totalClasses = 0;
    $totalMethods = 0;
    $totalFunctions = 0;
    $parsedFiles = 0;

    echo "ModernOps AST Parser" . PHP_EOL;
    echo "====================" . PHP_EOL;

    foreach ($result['files'] as $file) {
        $ast = $parser->parse(
            $file['absolute_path']
        );

        $classes = $finder->findInstanceOf(
            $ast,
            Class_::class
        );

        $methods = $finder->findInstanceOf(
            $ast,
            ClassMethod::class
        );

        $functions = $finder->findInstanceOf(
            $ast,
            Function_::class
        );

        $totalClasses += count($classes);
        $totalMethods += count($methods);
        $totalFunctions += count($functions);
        $parsedFiles++;

        echo PHP_EOL;
        echo "File: "
            . $file['relative_path'] . PHP_EOL;

        foreach ($classes as $class) {
            $name = isset($class->namespacedName)
                ? $class->namespacedName->toString()
                : ($class->name?->toString()
                    ?? 'Anonymous');

            echo "  Class: " . $name . PHP_EOL;
        }

        foreach ($methods as $method) {
            echo "  Method: "
                . $method->name->toString()
                . PHP_EOL;
        }

        foreach ($functions as $function) {
            echo "  Function: "
                . $function->name->toString()
                . PHP_EOL;
        }
    }

    echo PHP_EOL;
    echo "Analysis Summary" . PHP_EOL;
    echo "================" . PHP_EOL;

    echo "Parsed files: "
        . $parsedFiles . PHP_EOL;

    echo "Classes: "
        . $totalClasses . PHP_EOL;

    echo "Methods: "
        . $totalMethods . PHP_EOL;

    echo "Functions: "
        . $totalFunctions . PHP_EOL;

    if (
        $parsedFiles !== 3 ||
        $totalClasses !== 2 ||
        $totalMethods !== 4 ||
        $totalFunctions !== 2
    ) {
        throw new RuntimeException(
            'AST analysis results do not match expectations.'
        );
    }

    echo "AST parser test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "AST parser test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
