<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ModernOps\Analyzer\Scanner\FileScanner;

$scanner = new FileScanner();

$projectPath = dirname(__DIR__, 3)
    . '/samples/legacy-php';

try {
    $result = $scanner->scan($projectPath);

    $expected = [
        'controllers/UserController.php',
        'helpers/common.php',
        'models/UserModel.php',
    ];

    $actual = array_column(
        $result['files'],
        'relative_path'
    );

    if ($actual !== $expected) {
        throw new RuntimeException(
            'Unexpected file discovery results.'
        );
    }

    if (count($result['skipped']) !== 0) {
        throw new RuntimeException(
            'Unexpected skipped files.'
        );
    }

    echo "ModernOps File Scanner" . PHP_EOL;
    echo "======================" . PHP_EOL;

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    echo PHP_EOL;
    echo "Discovered PHP files: "
        . count($result['files']) . PHP_EOL;

    echo "Skipped files: "
        . count($result['skipped']) . PHP_EOL;

    echo "Vendor exclusion: PASSED" . PHP_EOL;

    echo "Scanner test: PASSED" . PHP_EOL;

    exit(0);

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Scanner test failed: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}
