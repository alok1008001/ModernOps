<?php

declare(strict_types=1);

namespace ModernOps\Analyzer\Parser;

use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use RuntimeException;

final class PhpAstParser
{
    private Parser $parser;

    private const MAX_FILE_SIZE = 2 * 1024 * 1024;

    public function __construct()
    {
        $this->parser = (new ParserFactory())
            ->createForNewestSupportedVersion();
    }

    public function parse(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new RuntimeException(
                'Source file does not exist.'
            );
        }

        if (!is_readable($filePath)) {
            throw new RuntimeException(
                'Source file is not readable.'
            );
        }

        $source = file_get_contents(
            $filePath,
            false,
            null,
            0,
            self::MAX_FILE_SIZE + 1
        );

        if ($source === false) {
            throw new RuntimeException(
                'Unable to read source file.'
            );
        }

        if (strlen($source) > self::MAX_FILE_SIZE) {
            throw new RuntimeException(
                'Source file exceeds maximum size.'
            );
        }

        $ast = $this->parser->parse($source) ?? [];

        $traverser = new NodeTraverser();

        $traverser->addVisitor(
            new NameResolver()
        );

        return $traverser->traverse($ast);
    }
}
