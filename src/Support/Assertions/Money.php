<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on money, created by Assert::that(). Methods is… and has… check the money and return the assertion,
 * value() returns the money as given.
 *
 * @template-covariant T of MoneyContract
 *
 * @internal
 */
final class Money
{
    /**
     * @param T $money
     */
    public function __construct(
        private readonly MoneyContract $money,
    ) {
    }

    /**
     * @return self<T>
     *
     * @throws MoneyMismatchCurrencyException when any of the given money is in another currency,
     *                                        the currency of the asserted money is the expected one
     */
    public function hasSameCurrencyAs(MoneyContract ...$money): self
    {
        foreach ($money as $m) {
            (new self($m))->hasCurrency($this->money->getCurrency());
        }
        return $this;
    }

    /**
     * @param non-empty-string|Currencyable $currency
     * @return self<T>
     *
     * @throws MoneyMismatchCurrencyException when the money is in another currency
     */
    public function hasCurrency(string|Currencyable $currency): self
    {
        if (! $this->money->getCurrency()->equals($currency)) {
            throw MoneyMismatchCurrencyException::becauseCurrenciesDiffer(
                expected: $currency,
                actual: $this->money->getCurrency(),
            );
        }
        return $this;
    }

    /**
     * The money is the divisor of mod(), whose remainder is calculated.
     *
     * @return self<T>
     *
     * @throws DivisionByZeroException when the money is zero
     */
    public function isNonZeroRemainderDivisor(): self
    {
        if ($this->money->isZero()) {
            throw DivisionByZeroException::becauseRemainderDivisorIsZero();
        }
        return $this;
    }

    /**
     * The money is the amount to which ratioOf() relates another one.
     *
     * @return self<T>
     *
     * @throws DivisionByZeroException when the money is zero
     */
    public function isNonZeroRatioDenominator(): self
    {
        if ($this->money->isZero()) {
            throw DivisionByZeroException::becauseRatioDenominatorIsZero();
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): MoneyContract
    {
        return $this->money;
    }
}
