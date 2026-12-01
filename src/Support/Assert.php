<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * Runtime checks of the arguments that are repeated across the implementation. An assertion states
 * the valid state and throws an exception that states what is wrong, e.g.
 * Assert::that($money)->hasSameCurrencyAs($other) throws MoneyMismatchCurrencyException::becauseCurrenciesDiffer().
 *
 * @internal
 */
final class Assert
{
    /**
     * Returns the assertions that fit the type of the value.
     *
     * @return ($value is Money ? MoneyAssertion : NumberAssertion)
     */
    public static function that(Money|int|string $value): MoneyAssertion|NumberAssertion
    {
        return $value instanceof Money ? new MoneyAssertion($value) : new NumberAssertion($value);
    }
}
