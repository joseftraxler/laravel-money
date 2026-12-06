<?php

declare(strict_types=1);

namespace Tests\Documentation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Checks that the relative links of README.md, CONTRIBUTING.md, UPGRADE.md and the documents in docs/ lead
 * to an existing file and an existing heading. External URLs are not checked.
 */
final class DocumentationLinksTest extends TestCase
{
    // the target of a link or an image `[text](target)` or `[text](target "title")`
    private const string LINK = '~\]\((?<target>[^)\s]+)(?:\s+"[^"]*")?\)~';

    private const string HEADING = '~^#{1,6}\s+(?<text>.+?)(?:\s+#+)?\s*\z~';

    private const string FENCE = '/^\s*(?<fence>```|~~~)/';

    // a URL with a scheme (https:, mailto:…) or a protocol-relative URL
    private const string EXTERNAL = '~^(?:[a-z][a-z0-9+.-]*:|//)~i';

    #[DataProvider('dataRelativeLinkLeadsToExistingFileAndHeadingProvider')]
    public function testRelativeLinkLeadsToExistingFileAndHeading(string $document, string $target): void
    {
        [$path, $anchor] = self::splitTarget($target);

        $targetDocument = $path === ''
            ? $document
            : self::normalizePath(dirname($document) . '/' . $path);

        $this->assertFileExists(Documents::ROOT . '/' . $targetDocument, sprintf('%s: %s', $document, $target));

        if ($anchor !== null) {
            $this->assertContains(
                $anchor,
                self::anchors($targetDocument),
                sprintf('%s: %s has no heading with the anchor #%s.', $document, $targetDocument, $anchor),
            );
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dataRelativeLinkLeadsToExistingFileAndHeadingProvider(): iterable
    {
        $links = 0;

        foreach (Documents::find('README.md', 'CONTRIBUTING.md', 'UPGRADE.md') as $document) {
            foreach (self::linkTargets($document) as $line => $targets) {
                foreach (array_unique($targets) as $target) {
                    if (preg_match(self::EXTERNAL, $target) !== 1) {
                        $links++;

                        yield sprintf('%s:%d %s', $document, $line, $target) => [$document, $target];
                    }
                }
            }
        }

        self::assertGreaterThan(0, $links, 'The documentation has no relative links.');
    }

    #[TestWith(['Basic usage', 'basic-usage'])]
    #[TestWith(['Using custom currency class/enum', 'using-custom-currency-classenum'])]
    #[TestWith(['`fromDecimal()` and `RoundMode::Up`', 'fromdecimal-and-roundmodeup'])]
    #[TestWith(['Snake_case and kebab-case', 'snake_case-and-kebab-case'])]
    #[TestWith(['Upgrade 1.x → 2.x', 'upgrade-1x--2x'])]
    public function testSlugsHeadingAsGitHub(string $heading, string $expected): void
    {
        $this->assertSame($expected, self::slug($heading));
    }

    /**
     * @param array{string, ?string} $expected
     */
    #[TestWith(['#p%C5%99%C3%ADklad', ['', 'příklad']])]
    #[TestWith(['getting-started.md#currency-precision', ['getting-started.md', 'currency-precision']])]
    #[TestWith(['formatting.md', ['formatting.md', null]])]
    #[TestWith(['my%20notes.md', ['my notes.md', null]])]
    public function testSplitsTargetIntoDecodedPathAndAnchor(string $target, array $expected): void
    {
        $this->assertSame($expected, self::splitTarget($target));
    }

    public function testNumbersDuplicateAnchorsAsGitHub(): void
    {
        $this->assertSame(['notes', 'notes-1', 'notes-2'], self::anchorsOfHeadings(['Notes', 'Notes', 'Notes']));
    }

    /**
     * @return array{string, ?string} the URL-decoded path and anchor of a link target, the anchor is null without #
     */
    private static function splitTarget(string $target): array
    {
        $parts = explode('#', $target, limit: 2);

        return [rawurldecode($parts[0]), isset($parts[1]) ? rawurldecode($parts[1]) : null];
    }

    /**
     * @return array<int, list<string>> the link targets by the line number, without code blocks and code spans
     */
    private static function linkTargets(string $document): array
    {
        $targets = [];

        foreach (self::linesOutsideCodeBlocks($document) as $index => $text) {
            $text = (string) preg_replace('~`[^`]*`~', '', $text);

            if (preg_match_all(self::LINK, $text, $matches) > 0) {
                $targets[$index + 1] = $matches['target'];
            }
        }

        return $targets;
    }

    /**
     * @return list<string>
     */
    private static function anchors(string $document): array
    {
        $headings = [];

        foreach (self::linesOutsideCodeBlocks($document) as $text) {
            if (preg_match(self::HEADING, $text, $matches) === 1) {
                $headings[] = $matches['text'];
            }
        }

        return self::anchorsOfHeadings($headings);
    }

    /**
     * @return array<int, string> the lines outside fenced code blocks by their index
     */
    private static function linesOutsideCodeBlocks(string $document): array
    {
        $lines = [];
        $fence = null;

        foreach (Documents::lines($document) as $index => $text) {
            if (preg_match(self::FENCE, $text, $matches) === 1) {
                if ($fence === null) {
                    $fence = $matches['fence'];
                } elseif ($fence === $matches['fence']) {
                    $fence = null;
                }

                continue;
            }

            if ($fence === null) {
                $lines[$index] = $text;
            }
        }

        return $lines;
    }

    /**
     * Numbers the repeated anchors of the headings with -1, -2… as GitHub does.
     *
     * @param list<string> $headings
     * @return list<string>
     */
    private static function anchorsOfHeadings(array $headings): array
    {
        $anchors = [];
        $counts = [];

        foreach ($headings as $heading) {
            $slug = self::slug($heading);
            $count = $counts[$slug] ?? 0;
            $counts[$slug] = $count + 1;
            $anchors[] = $count === 0 ? $slug : $slug . '-' . $count;
        }

        return $anchors;
    }

    /**
     * The anchor of a heading as GitHub creates it: lower case, punctuation except - and _ removed, spaces as -.
     */
    private static function slug(string $heading): string
    {
        $slug = (string) preg_replace('~[^\p{L}\p{M}\p{N}\p{Pc}\- ]~u', '', mb_strtolower(trim($heading)));

        return str_replace(' ', '-', $slug);
    }

    private static function normalizePath(string $path): string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
            } elseif ($part === '..') {
                // a path out of the root is kept, so the file is not found
                $parts[] = $part;
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }
}
