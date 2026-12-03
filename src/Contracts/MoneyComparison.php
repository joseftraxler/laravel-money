<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;

interface MoneyComparison
{
    /**
     * Sum of the amounts in the same currency. A list that may be empty can be summed
     * with zero(), e.g. Money::zero($currency)->add(...$amounts).
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function sum(Money $first, Money ...$money): static;

    /**
     * The smallest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function min(Money $first, Money ...$money): static;

    /**
     * The largest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function max(Money $first, Money ...$money): static;

    /**
     * Average of the amounts in the same currency. The sum is divided by the number of amounts
     * as by divide(), so the result is rounded half up to minor units; another mode can be used
     * by Money::sum(...$amounts)->divide(count($amounts), $mode), which gives the same result.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function avg(Money $first, Money ...$money): static;

    public function isNegative(): bool;

    public function isPositive(): bool;

    public function isZero(): bool;

    /**
     * Whether all the given amounts are in the currency of this amount, true when none are given.
     */
    public function isSameCurrency(Money ...$money): bool;

    /**
     * Whether the amount equals another one, false for an amount in another currency.
     */
    public function equals(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThan(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThanOrEqual(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThan(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThanOrEqual(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function compare(Money $money): int;
}
