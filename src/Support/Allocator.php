<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;

/**
 * Splits an amount in cents into parts that always add up exactly to the original
 * amount. All calculations are done in exact integer arithmetic using bcmath.
 *
 * Input is validated here at runtime, so it accepts wider types than the public API
 * (e.g. int instead of int<0, max>) to keep the checks meaningful for static analysis.
 *
 * @internal
 */
final class Allocator
{
    /**
     * Splits the amount by the given ratios. Leftover cents go one by one to the parts
     * with the largest fractions cut off by rounding down, on equal fractions to the first ones.
     * A single ratio gets the whole amount. A zero ratio gives a zero part, but at least one
     * ratio must be positive. Negative amounts are split symmetrically to positive ones
     * (e.g. -5 / 3 => -2, -2, -1). Decimal ratios are calculated exactly with all their decimal places.
     *
     * @param numeric-string $cents
     * @param int|string ...$ratios integers or numbers in decimal notation
     * @return non-empty-list<numeric-string> parts in cents, in the order of the ratios
     *
     * @throws NoRatiosException when no ratios are given
     * @throws ZeroRatiosSumException when all ratios are zero
     * @throws InvalidNumberException when a ratio is not in decimal notation
     * @throws MoneyAllocationException when a ratio is negative
     */
    public static function allocate(string $cents, int|string ...$ratios): array
    {
        if ($ratios === []) {
            throw NoRatiosException::make();
        }
        $ratios = self::integerRatios(array_values($ratios));
        $total = self::sum(...$ratios);
        if ($total === '0') {
            throw ZeroRatiosSumException::make();
        }
        if (count($ratios) === 1) {
            return [$cents];
        }
        if ($cents === '0') {
            return array_fill(0, count($ratios), '0');
        }

        $negative = bccomp($cents, '0', scale: 0) < 0;

        if ($negative) {
            $cents = bcsub('0', $cents, scale: 0);
        }

        $parts = [];
        $fractions = [];
        foreach ($ratios as $key => $ratio) {
            $product = bcmul($cents, $ratio, scale: 0);
            $parts[$key] = bcdiv($product, $total, scale: 0);
            $fractions[$key] = bcmod($product, $total, scale: 0);
        }

        // uasort is stable, so on equal fractions the first parts keep precedence
        $leftover = (int) bcsub($cents, self::sum(...$parts), scale: 0);
        uasort($fractions, static fn (string $a, string $b): int => bccomp($b, $a, scale: 0));
        foreach (array_slice(array_keys($fractions), 0, $leftover) as $key) {
            $parts[$key] = bcadd($parts[$key], '1', scale: 0);
        }

        if ($negative) {
            $parts = array_map(
                static fn (string $part): string => bcsub('0', $part, scale: 0),
                $parts,
            );
        }

        return array_values($parts);
    }

    /**
     * Splits the amount into n equal parts, leftover cents go to the first parts.
     *
     * @param numeric-string $cents
     * @return non-empty-list<numeric-string> parts in cents
     *
     * @throws ZeroPartsException when the number of parts is zero
     * @throws MoneyAllocationException when the number of parts is negative
     */
    public static function allocateTo(string $cents, int $n): array
    {
        if ($n === 0) {
            throw ZeroPartsException::make();
        }
        if ($n < 0) {
            throw MoneyAllocationException::invalidNumberOfParts($n);
        }
        return self::allocate($cents, ...array_fill(0, $n, 1));
    }

    /**
     * Validates the ratios and scales them to integers with the same proportions, e.g. 1.5 and 0.25
     * to 150 and 25. All calculations are done in bcmath, so sums of large ratios do not overflow int.
     *
     * @param non-empty-list<int|string> $ratios
     * @return non-empty-list<numeric-string>
     *
     * @throws InvalidNumberException when a ratio is not in decimal notation
     * @throws MoneyAllocationException when a ratio is negative
     */
    private static function integerRatios(array $ratios): array
    {
        $decimalPlaces = 0;
        $numbers = [];
        foreach ($ratios as $ratio) {
            $number = (string) $ratio;
            if (! Calculator::isDecimalNotation($number)) {
                throw InvalidNumberException::ratio($number);
            }
            /** @var numeric-string $number */
            if (str_starts_with($number, '-') && bccomp($number, '0', strlen($number)) !== 0) {
                throw MoneyAllocationException::negativeRatio($ratio);
            }
            $decimalPlaces = max($decimalPlaces, strlen(explode('.', $number, limit: 2)[1] ?? ''));
            $numbers[] = $number;
        }
        $factor = bcpow('10', (string) $decimalPlaces, scale: 0);
        return array_map(static fn (string $number): string => bcmul($number, $factor, scale: 0), $numbers);
    }

    /**
     * @param numeric-string ...$numbers
     * @return numeric-string
     */
    private static function sum(string ...$numbers): string
    {
        return array_reduce(
            $numbers,
            static fn (string $sum, string $number): string => bcadd($sum, $number, scale: 0),
            '0',
        );
    }
}
