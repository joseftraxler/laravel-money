<?php

declare(strict_types=1);

namespace Tests\Documentation;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds the Markdown documents of the package checked by the documentation tests.
 */
final class Documents
{
    public const string ROOT = __DIR__ . '/../..';

    /**
     * @return list<string> the given documents in the root and all documents in docs/, relative to the root
     */
    public static function find(string ...$rootDocuments): array
    {
        $documents = [];

        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::ROOT . '/docs', FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'md') {
                $documents[] = substr($file->getPathname(), strlen(self::ROOT) + 1);
            }
        }

        sort($documents);

        return [...array_values($rootDocuments), ...$documents];
    }

    /**
     * @return list<string>
     */
    public static function lines(string $document): array
    {
        $lines = file(self::ROOT . '/' . $document, FILE_IGNORE_NEW_LINES);

        if ($lines === false) {
            throw new \RuntimeException(sprintf('%s cannot be read.', $document));
        }

        return $lines;
    }
}
