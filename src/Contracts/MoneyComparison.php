<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;

interface MoneyComparison
{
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
