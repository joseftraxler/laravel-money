<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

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
    private function __construct()
    {
    }

    /**
     * Splits the amount by the given ratios. Leftover cents go one by one to the parts
     * with the largest fractions cut off by rounding down, on equal fractions to the first ones.
     * A single ratio gets the whole amount. A zero ratio gives a zero part, but at least one
     * ratio must be positive. Negative amounts are split symmetrically to positive ones
     * (e.g. -5 / 3 => -2, -2, -1).
     *
     * @param numeric-string $cents
     * @param int ...$ratios
     * @return non-empty-list<numeric-string> parts in cents, in the order of the ratios
     *
     * @throws NoRatiosException when no ratios are given
     * @throws ZeroRatiosSumException when all ratios are zero
     * @throws MoneyAllocationException when a ratio is negative
     */
    public static function allocate(string $cents, int ...$ratios): array
    {
        if ($ratios === []) {
            throw NoRatiosException::make();
        }
        foreach ($ratios as $ratio) {
            if ($ratio < 0) {
                throw MoneyAllocationException::negativeRatio($ratio);
            }
        }
        if (max($ratios) === 0) {
            throw ZeroRatiosSumException::make();
        }
        if (count($ratios) === 1) {
            return [$cents];
        }
        if ($cents === '0') {
            return array_fill(0, count($ratios), '0');
        }
        // sums of large ratios would overflow int, so all calculations are done in bcmath
        $ratios = array_map(static fn (int $ratio): string => (string) $ratio, $ratios);
        $total = self::sum(...$ratios);

        $negative = bccomp($cents, '0', 0) < 0;

        if ($negative) {
            $cents = bcsub('0', $cents, 0);
        }

        $parts = [];
        $fractions = [];
        foreach ($ratios as $key => $ratio) {
            $product = bcmul($cents, $ratio, 0);
            $parts[$key] = bcdiv($product, $total, 0);
            $fractions[$key] = bcmod($product, $total, 0);
        }

        // uasort is stable, so on equal fractions the first parts keep precedence
        $leftover = (int) bcsub($cents, self::sum(...$parts), 0);
        uasort($fractions, static fn (string $a, string $b): int => bccomp($b, $a, 0));
        foreach (array_slice(array_keys($fractions), 0, $leftover) as $key) {
            $parts[$key] = bcadd($parts[$key], '1', 0);
        }

        if ($negative) {
            $parts = array_map(
                static fn (string $part): string => bcsub('0', $part, 0),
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
     * @param numeric-string ...$numbers
     * @return numeric-string
     */
    private static function sum(string ...$numbers): string
    {
        return array_reduce(
            $numbers,
            static fn (string $sum, string $number): string => bcadd($sum, $number, 0),
            '0',
        );
    }
}
