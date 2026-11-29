<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\NullableMoney;

interface MoneyCalculator
{
    /**
     * @return static&Money
     */
    public function add(Money ...$money): Money;

    /**
     * @return static&Money
     */
    public function subtract(Money ...$money): Money;

    /**
     * @param int|numeric-string $multiplier
     * @return static&Money
     */
    public function multiply(int|string $multiplier): Money;

    /**
     * @param int|numeric-string $divisor
     * @return static&Money
     *
     * @throws DivisionByZeroException when the divisor is zero (digits beyond 14 decimal places are ignored)
     */
    public function divide(int|string $divisor): Money;

    /**
     * Remainder after dividing the amount by another amount in the same currency.
     * The remainder has the sign of the dividend.
     *
     * @return static&Money
     *
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException when the divisor is zero
     */
    public function mod(Money $divisor): Money;

    /**
     * Ratio of the amount to another amount in the same currency, truncated to 14 decimal places.
     *
     * @return numeric-string
     *
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException when the given amount is zero
     */
    public function ratioOf(Money $money): string;

    /**
     * @return static&Money
     */
    public function absolute(): Money;

    /**
     * @return static&Money
     */
    public function negative(): Money;

    /**
     * Splits the amount by the given ratios without losing any minor units. A single ratio
     * gets the whole amount; a zero ratio gives a zero part, but at least one ratio must be
     * positive.
     *
     * @param int<0, max> ...$ratios
     * @return non-empty-list<static&Money> parts in the order of the ratios
     *
     * @throws NoRatiosException when no ratios are given
     * @throws ZeroRatiosSumException when all ratios are zero
     */
    public function allocate(int ...$ratios): array;

    /**
     * Splits the amount into n equal parts without losing any minor units.
     *
     * @param positive-int $n
     * @return non-empty-list<static&Money>
     *
     * @throws ZeroPartsException when the number of parts is zero
     */
    public function allocateTo(int $n): array;

    /**
     * Proxy for the dividing operations (ratioOf(), divide(), mod(), allocate(), allocateTo())
     * that returns null instead of throwing when the result is undefined because of division by zero.
     * Other errors, e.g. a currency mismatch, still throw.
     *
     * @return NullableMoney<static&Money>
     */
    public function nullable(): NullableMoney;

    public function isNegative(): bool;

    public function isPositive(): bool;

    public function isZero(): bool;

    public function equals(Money $money): bool;

    public function greaterThan(Money $money): bool;

    public function greaterThanOrEqual(Money $money): bool;

    public function lessThan(Money $money): bool;

    public function lessThanOrEqual(Money $money): bool;

    public function compare(Money $money): int;

    /**
     * @return static&Money
     */
    public function round(
        RoundMode $mode = RoundMode::HalfUp,
        RoundUnit $unit = RoundUnit::MajorUnit
    ): Money;
}
