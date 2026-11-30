<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Scanner;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveCallbackFilterIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class FileScanner
{
    private const EXCLUDED_DIRECTORIES = [
        '.git',
        'vendor',
        'node_modules',
        'storage',
        'cache',
        'uploads',
        'logs',
        'artifacts',
    ];

    private const MAX_FILE_SIZE = 2 * 1024 * 1024;

    private const MAX_FILES = 10000;

    public function scan(string $directory): array
    {
        $root = realpath($directory);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException(
                'Invalid project directory.'
            );
        }

        if (!is_readable($root)) {
            throw new RuntimeException(
                'Project directory is not readable.'
            );
        }

        $files = [];
        $skipped = [];

        $iterator = new RecursiveDirectoryIterator(
            $root,
            FilesystemIterator::SKIP_DOTS
        );

        $filter = new RecursiveCallbackFilterIterator(
            $iterator,
            static function ($current): bool {
                if ($current->isLink()) {
                    return false;
                }

                if ($current->isDir()) {
                    return !in_array(
                        strtolower($current->getFilename()),
                        self::EXCLUDED_DIRECTORIES,
                        true
                    );
                }

                return true;
            }
        );

        $recursive = new RecursiveIteratorIterator($filter);

        $prefix = rtrim($root, '/\\')
            . DIRECTORY_SEPARATOR;

        foreach ($recursive as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }

            if (strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $path = $file->getRealPath();

            if ($path === false) {
                continue;
            }

            $insideRoot = PHP_OS_FAMILY === 'Windows'
                ? strncasecmp(
                    $path,
                    $prefix,
                    strlen($prefix)
                ) === 0
                : str_starts_with($path, $prefix);

            if (!$insideRoot) {
                continue;
            }

            $relativePath = str_replace(
                '\\',
                '/',
                substr($path, strlen($prefix))
            );

            $size = $file->getSize();

            if ($size > self::MAX_FILE_SIZE) {
                $skipped[] = [
                    'file' => $relativePath,
                    'reason' => 'File exceeds size limit',
                ];

                continue;
            }

            if (count($files) >= self::MAX_FILES) {
                throw new RuntimeException(
                    'Project exceeds maximum supported file count.'
                );
            }

            $files[] = [
                'absolute_path' => $path,
                'relative_path' => $relativePath,
                'size_bytes' => $size,
            ];
        }

        usort(
            $files,
            static fn(array $a, array $b): int =>
                strcmp(
                    $a['relative_path'],
                    $b['relative_path']
                )
        );

        return [
            'files' => $files,
            'skipped' => $skipped,
        ];
    }
}
