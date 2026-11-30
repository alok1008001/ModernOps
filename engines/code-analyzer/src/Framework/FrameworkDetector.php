<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Framework;

use RuntimeException;

final class FrameworkDetector
{
    private const MAX_METADATA_SIZE = 5 * 1024 * 1024;

    private const PACKAGES = [
        'laravel/framework' => 'Laravel',
        'codeigniter4/framework' => 'CodeIgniter 4',
        'codeigniter/framework' => 'CodeIgniter 3',
        'symfony/framework-bundle' => 'Symfony',
    ];

    public function detect(string $directory): array
    {
        $root = realpath($directory);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException(
                'Invalid project directory.'
            );
        }

        $candidates = [];
        $warnings = [];

        $composer = $this->readJson(
            $root,
            'composer.json',
            $warnings
        );

        $lock = $this->readJson(
            $root,
            'composer.lock',
            $warnings
        );

        $requirements = $composer['require'] ?? [];

        if (!is_array($requirements)) {
            $requirements = [];
        }

        // Detect declared framework dependencies.
        foreach (self::PACKAGES as $package => $framework) {
            if (isset($requirements[$package])) {
                $this->addEvidence(
                    $candidates,
                    $framework,
                    'composer.json',
                    'declared_dependency',
                    $package,
                    3
                );

                if (is_string($requirements[$package])) {
                    $candidates[$framework]['version_constraint'] =
                        $requirements[$package];
                }
            }
        }

        // Detect locked framework versions.
        $packages = $lock['packages'] ?? [];

        if (is_array($packages)) {
            foreach ($packages as $package) {
                if (!is_array($package)) {
                    continue;
                }

                $name = $package['name'] ?? null;

                if (
                    !is_string($name) ||
                    !isset(self::PACKAGES[$name])
                ) {
                    continue;
                }

                $framework = self::PACKAGES[$name];

                $this->addEvidence(
                    $candidates,
                    $framework,
                    'composer.lock',
                    'locked_dependency',
                    $name,
                    5
                );

                if (is_string($package['version'] ?? null)) {
                    $candidates[$framework]['locked_version'] =
                        $package['version'];
                }
            }
        }

        // Detect framework-specific file structures.
        $markers = [
            'Laravel' => [
                'artisan',
                'bootstrap/app.php',
                'routes/web.php',
            ],

            'CodeIgniter 4' => [
                'spark',
                'app/Config/Routes.php',
                'app/Config/Paths.php',
            ],

            'CodeIgniter 3' => [
                'system/core/CodeIgniter.php',
                'application/config/config.php',
                'application/config/routes.php',
            ],

            'Symfony' => [
                'bin/console',
                'config/bundles.php',
                'src/Kernel.php',
            ],
        ];

        foreach ($markers as $framework => $paths) {
            foreach ($paths as $path) {
                if ($this->safeFile($root, $path) !== null) {
                    $this->addEvidence(
                        $candidates,
                        $framework,
                        $path,
                        'framework_file',
                        'Recognized framework file',
                        1
                    );
                }
            }
        }

        // Rank candidates by evidence score.
        $candidates = array_values($candidates);

        usort(
            $candidates,
            static fn(array $a, array $b): int =>
                ($b['score'] <=> $a['score'])
                ?: strcmp($a['name'], $b['name'])
        );

        // Do not assume Core PHP without evidence.
        if ($candidates === []) {
            return [
                'name' => 'Unknown',
                'status' => 'not_detected',
                'confidence' => 'none',
                'version' => null,
                'version_constraint' => null,
                'evidence' => [],
                'candidates' => [],
                'warnings' => $warnings,
            ];
        }

        $best = $candidates[0];

        // Detect conflicting framework evidence.
        $ambiguous = isset($candidates[1])
            && $candidates[1]['score'] >= 3;

        $confidence = match (true) {
            $ambiguous => 'low',
            $best['score'] >= 5 => 'high',
            $best['score'] >= 3 => 'medium',
            default => 'low',
        };

        $status = match (true) {
            $ambiguous => 'ambiguous',
            $best['score'] >= 3 => 'detected',
            default => 'possible',
        };

        return [
            'name' => $ambiguous
                ? 'Unknown'
                : $best['name'],

            'status' => $status,

            'confidence' => $confidence,

            'version' => $ambiguous
                ? null
                : $best['locked_version'],

            'version_constraint' => $ambiguous
                ? null
                : $best['version_constraint'],

            'evidence' => $ambiguous
                ? []
                : $best['evidence'],

            'candidates' => $candidates,

            'warnings' => $warnings,
        ];
    }

    private function addEvidence(
        array &$candidates,
        string $framework,
        string $file,
        string $type,
        string $detail,
        int $weight
    ): void {
        if (!isset($candidates[$framework])) {
            $candidates[$framework] = [
                'name' => $framework,
                'score' => 0,
                'locked_version' => null,
                'version_constraint' => null,
                'evidence' => [],
            ];
        }

        $candidates[$framework]['score'] += $weight;

        $candidates[$framework]['evidence'][] = [
            'file' => $file,
            'type' => $type,
            'detail' => $detail,
            'weight' => $weight,
        ];
    }

    private function safeFile(
        string $root,
        string $relativePath
    ): ?string {
        $path = $root
            . DIRECTORY_SEPARATOR
            . str_replace(
                '/',
                DIRECTORY_SEPARATOR,
                $relativePath
            );

        // Ignore symbolic links.
        if (is_link($path)) {
            return null;
        }

        $resolved = realpath($path);

        if ($resolved === false || !is_file($resolved)) {
            return null;
        }

        $prefix = rtrim($root, '/\\')
            . DIRECTORY_SEPARATOR;

        // Prevent reading files outside the project root.
        $insideRoot = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp(
                $resolved,
                $prefix,
                strlen($prefix)
            ) === 0
            : str_starts_with($resolved, $prefix);

        return $insideRoot ? $resolved : null;
    }

    private function readJson(
        string $root,
        string $relativePath,
        array &$warnings
    ): array {
        $path = $this->safeFile(
            $root,
            $relativePath
        );

        if ($path === null) {
            return [];
        }

        $content = @file_get_contents(
            $path,
            false,
            null,
            0,
            self::MAX_METADATA_SIZE + 1
        );

        if (
            $content === false ||
            strlen($content) > self::MAX_METADATA_SIZE
        ) {
            $warnings[] = [
                'file' => $relativePath,
                'message' => 'Metadata could not be read safely.',
            ];

            return [];
        }

        try {
            $data = json_decode(
                $content,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($data)) {
                throw new RuntimeException(
                    'Invalid metadata structure.'
                );
            }

            return $data;

        } catch (\JsonException | RuntimeException $exception) {
            $warnings[] = [
                'file' => $relativePath,
                'message' => 'Invalid JSON metadata.',
            ];

            return [];
        }
    }
}
