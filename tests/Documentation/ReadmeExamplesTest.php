<?php

declare(strict_types=1);

namespace Tests\Documentation;

use ErrorException;
use JosefTraxler\LaravelMoney\Contracts\Money;
use PhpToken;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * Runs the PHP code blocks of README.md and checks their expected output.
 *
 * A line `expression; // => expected` asserts that the expression equals the expected value written in PHP,
 * where money is written as its decimal amount and currency code, e.g. `-0.05 USD` or `[0.03 USD, 0.07 USD]`,
 * and a string in quotes. A block preceded by `<!-- readme-example: skip -->` is only checked for syntax errors
 * (e.g. it needs a database).
 */
final class ReadmeExamplesTest extends TestCase
{
    private const string README = __DIR__ . '/../../README.md';

    private const string SKIP_MARKER = '<!-- readme-example: skip -->';

    private const string ASSERTION = '~^(?<indent>\s*)(?<actual>\S.*?);\s*// => (?<expected>.+)$~';

    private static int $assertedExamples = 0;

    public function testReadmeExamples(): void
    {
        self::$assertedExamples = 0;

        foreach (self::codeBlocks() as $block) {
            if (!$block['skip']) {
                self::runBlock($block['code'], $block['line']);
            }
        }

        $this->assertGreaterThan(0, self::$assertedExamples, 'README.md has no examples with an expected output.');
    }

    #[DataProvider('dataReadmeCodeBlockIsValidPhpProvider')]
    public function testReadmeCodeBlockIsValidPhp(string $code, int $line): void
    {
        try {
            PhpToken::tokenize("<?php\n" . $code, TOKEN_PARSE);
        } catch (\ParseError $e) {
            $this->fail(sprintf('README.md:%d: %s', $line + $e->getLine() - 1, $e->getMessage()));
        }

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function dataReadmeCodeBlockIsValidPhpProvider(): iterable
    {
        foreach (self::codeBlocks() as $block) {
            yield 'README.md:' . $block['line'] => [$block['code'], $block['line']];
        }
    }

    /**
     * Called by the rewritten assertion lines of the examples.
     */
    public static function assertExample(mixed $actual, mixed $expected, int $line): void
    {
        self::$assertedExamples++;

        self::assertSame(self::normalize($expected), self::normalize($actual), 'README.md:' . $line);
    }

    /**
     * Rewrites money written as `<amount> <currency code>` in the expected value to PHP.
     */
    private static function expectedToPhp(string $expected): string
    {
        $tokens = PhpToken::tokenize('<?php ' . $expected);
        array_shift($tokens);

        $php = '';
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $space = $tokens[$i + 1] ?? null;
            $currency = $tokens[$i + 2] ?? null;

            if (
                $token->is([T_LNUMBER, T_DNUMBER])
                && $space !== null
                && $space->is(T_WHITESPACE)
                && $currency !== null
                && $currency->is(T_STRING)
                && preg_match('~^[A-Z]{3}$~', $currency->text) === 1
            ) {
                $sign = '';

                // the minus sign is a separate token
                if (str_ends_with($php, '-')) {
                    $php = substr($php, 0, -1);
                    $sign = '-';
                }

                $php .= var_export(self::money($sign . $token->text, $currency->text), return: true);
                $i += 2;

                continue;
            }

            $php .= $token->text;
        }

        return $php;
    }

    /**
     * @return array{money: string}
     */
    private static function money(string $amount, string $currency): array
    {
        return ['money' => $amount . ' ' . $currency];
    }

    /**
     * @return list<array{code: string, line: int, skip: bool}> line is the README line of the first line of code
     */
    private static function codeBlocks(): array
    {
        $lines = file(self::README, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        $blocks = [];
        $block = null;
        $previous = '';

        foreach ($lines as $index => $text) {
            if ($block === null) {
                if (rtrim($text) === '```php') {
                    $block = ['code' => [], 'line' => $index + 2, 'skip' => trim($previous) === self::SKIP_MARKER];
                } elseif (trim($text) !== '') {
                    $previous = $text;
                }

                continue;
            }

            if (rtrim($text) === '```') {
                $blocks[] = ['code' => implode("\n", $block['code']), 'line' => $block['line'], 'skip' => $block['skip']];
                $block = null;
                $previous = $text;

                continue;
            }

            $block['code'][] = $text;
        }

        self::assertNull($block, 'README.md has an unclosed code block.');
        self::assertNotEmpty($blocks, 'README.md has no PHP code blocks.');

        return $blocks;
    }

    private static function runBlock(string $code, int $line): void
    {
        $lines = explode("\n", $code);

        foreach ($lines as $index => $text) {
            if (preg_match(self::ASSERTION, $text, $matches) === 1) {
                $lines[$index] = sprintf(
                    '%s\\%s::assertExample((%s), (%s), %d);',
                    $matches['indent'],
                    self::class,
                    $matches['actual'],
                    self::expectedToPhp($matches['expected']),
                    $line + $index,
                );
            }
        }

        $code = implode("\n", $lines);

        // the examples use Money without an import after it is shown once, the import is kept on the first line
        if (preg_match('~^use JosefTraxler\\\\LaravelMoney\\\\Money;$~m', $code) !== 1) {
            $code = 'use JosefTraxler\LaravelMoney\Money; ' . $code;
        }

        set_error_handler(static function (int $severity, string $message, string $file, int $errorLine): never {
            throw new ErrorException($message, code: 0, severity: $severity, filename: $file, line: $errorLine);
        });

        try {
            // a new scope for each block, so that variables do not leak into the next one
            (static function (string $__code): void {
                eval($__code);
            })($code);
        } catch (AssertionFailedError $e) {
            throw $e;
        } catch (Throwable $e) {
            $errorLine = str_contains($e->getFile(), "eval()'d code") ? $line + $e->getLine() - 1 : $line;

            self::fail(sprintf('README.md:%d: %s: %s', $errorLine, $e::class, $e->getMessage()));
        } finally {
            restore_error_handler();
        }
    }

    private static function normalize(mixed $value): mixed
    {
        if ($value instanceof Money) {
            return self::money($value->getDecimal(), $value->getCurrency()->getCode());
        }

        if (is_array($value)) {
            return array_map(self::normalize(...), $value);
        }

        return $value;
    }
}
