<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;

interface MoneyAllocation
{
    /**
     * Splits the amount by the given ratios without losing any minor units. A single ratio
     * gets the whole amount; a zero ratio gives a zero part, but at least one ratio must be
     * positive. Decimal ratios are calculated exactly with all their decimal places, a float ratio is used
     * with 15 significant digits without further rounding, as in multiply(). The leftover minor units are given
     * by the bound Allocator, whose parts are checked to add up to the amount.
     *
     * @param int<0, max>|float|numeric-string ...$ratios non-negative integers, floats or numbers in decimal notation
     * @return non-empty-list<static> parts in the order of the ratios
     *
     * @throws NoRatiosException when no ratios are given
     * @throws ZeroRatiosSumException when all ratios are zero
     * @throws InvalidNumberException when a ratio is not in decimal notation (e.g. "1e2") or a float ratio is NAN or INF
     * @throws MoneyAllocationException when the bound allocator returns invalid parts
     */
    public function allocate(int|float|string ...$ratios): array;

    /**
     * Splits the amount into n equal parts without losing any minor units, by the bound Allocator as allocate()
     * with n equal ratios.
     *
     * @param positive-int $n
     * @return non-empty-list<static>
     *
     * @throws ZeroPartsException when the number of parts is zero
     * @throws MoneyAllocationException when the bound allocator returns invalid parts
     */
    public function allocateTo(int $n): array;
}
