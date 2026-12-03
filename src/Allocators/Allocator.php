<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Allocators;

/**
 * The default allocator of Money::allocate() and allocateTo(). It splits an amount in cents into parts
 * that always add up exactly to the original amount. All calculations are done in exact integer arithmetic
 * using bcmath.
 *
 * Leftover cents go one by one to the parts with the largest fractions cut off by rounding down, on equal fractions
 * to the first ones. A single ratio gets the whole amount, a zero ratio gives a zero part. Negative amounts are split
 * symmetrically to positive ones (e.g. -5 / 3 => -2, -2, -1). Decimal ratios are calculated exactly with all their
 * decimal places.
 *
 * A subclass may change the amount, the ratios or the parts around allocate().
 */
class Allocator implements \JosefTraxler\LaravelMoney\Contracts\Allocator
{
    /**
     * @param numeric-string $cents
     * @param non-empty-list<numeric-string> $ratios validated non-negative ratios in decimal notation, at least one positive
     * @return non-empty-list<numeric-string> parts in cents, in the order of the ratios
     */
    public function allocate(string $cents, array $ratios): array
    {
        $ratios = self::integerRatios($ratios);
        $total = self::sum(...$ratios);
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
     * Scales the ratios to integers with the same proportions, e.g. 1.5 and 0.25 to 150 and 25. All calculations
     * are done in bcmath, so sums of large ratios do not overflow int.
     *
     * @param non-empty-list<numeric-string> $ratios
     * @return non-empty-list<numeric-string>
     */
    private static function integerRatios(array $ratios): array
    {
        $decimalPlaces = 0;
        foreach ($ratios as $ratio) {
            $decimalPlaces = max($decimalPlaces, strlen(explode('.', $ratio, limit: 2)[1] ?? ''));
        }
        $factor = bcpow('10', (string) $decimalPlaces, scale: 0);
        return array_map(static fn (string $ratio): string => bcmul($ratio, $factor, scale: 0), $ratios);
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
