<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;

/**
 * Assertions on money, created by Assert::that(). Methods is… and has… only check the money,
 * unlike methods as… of other assertions, which also return the checked value with the narrowed type.
 *
 * @internal
 */
final class MoneyAssertion
{
    public function __construct(
        private readonly Money $money,
    ) {
    }

    /**
     * @throws MoneyMismatchCurrencyException when any of the given money is in another currency,
     *                                        the currency of the asserted money is the expected one
     */
    public function hasSameCurrencyAs(Money ...$money): void
    {
        foreach ($money as $m) {
            (new self($m))->hasCurrency($this->money->getCurrency());
        }
    }

    /**
     * @param non-empty-string|Currencyable $currency
     *
     * @throws MoneyMismatchCurrencyException when the money is in another currency
     */
    public function hasCurrency(string|Currencyable $currency): void
    {
        if (! $this->money->getCurrency()->equals($currency)) {
            throw MoneyMismatchCurrencyException::becauseCurrenciesDiffer(
                expected: $currency,
                actual: $this->money->getCurrency(),
            );
        }
    }

    /**
     * The money is the divisor of mod(), whose remainder is calculated.
     *
     * @throws DivisionByZeroException when the money is zero
     */
    public function isNonZeroRemainderDivisor(): void
    {
        if ($this->money->isZero()) {
            throw DivisionByZeroException::becauseRemainderDivisorIsZero();
        }
    }

    /**
     * The money is the amount to which ratioOf() relates another one.
     *
     * @throws DivisionByZeroException when the money is zero
     */
    public function isNonZeroRatioDenominator(): void
    {
        if ($this->money->isZero()) {
            throw DivisionByZeroException::becauseRatioDenominatorIsZero();
        }
    }
}
