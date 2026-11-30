<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Framework\FrameworkDetector;

$detector = new FrameworkDetector();

$root = dirname(__DIR__, 3) . '/samples';

$tests = [
    [
        'path' => 'frameworks/laravel',
        'name' => 'Laravel',
        'version' => 'v12.0.0',
        'confidence' => 'high',
    ],
    [
        'path' => 'frameworks/ci4',
        'name' => 'CodeIgniter 4',
        'version' => 'v4.5.7',
        'confidence' => 'high',
    ],
    [
        'path' => 'frameworks/ci3',
        'name' => 'CodeIgniter 3',
        'version' => null,
        'confidence' => 'medium',
    ],
    [
        'path' => 'frameworks/symfony',
        'name' => 'Symfony',
        'version' => null,
        'confidence' => 'high',
    ],
    [
        'path' => 'legacy-php',
        'name' => 'Unknown',
        'version' => null,
        'confidence' => 'none',
    ],
];

try {
    echo "ModernOps Framework Intelligence" . PHP_EOL;
    echo "================================" . PHP_EOL;

    $passed = 0;

    foreach ($tests as $test) {
        $result = $detector->detect(
            $root . '/' . $test['path']
        );

        if (
            $result['name'] !== $test['name'] ||
            $result['version'] !== $test['version'] ||
            $result['confidence'] !== $test['confidence']
        ) {
            throw new RuntimeException(
                'Detection failed: ' . $test['path']
            );
        }

        echo PHP_EOL;

        echo "Project: "
            . $test['path']
            . PHP_EOL;

        echo "Framework: "
            . $result['name']
            . PHP_EOL;

        echo "Version: "
            . ($result['version'] ?? 'Unknown')
            . PHP_EOL;

        echo "Confidence: "
            . $result['confidence']
            . PHP_EOL;

        echo "Evidence: "
            . count($result['evidence'])
            . PHP_EOL;

        echo "Result: PASSED" . PHP_EOL;

        $passed++;
    }

    echo PHP_EOL;

    echo "Tests passed: "
        . $passed
        . PHP_EOL;

    echo "Framework intelligence test: PASSED"
        . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Framework test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
