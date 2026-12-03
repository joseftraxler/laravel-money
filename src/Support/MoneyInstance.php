<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * @internal
 */
final class MoneyInstance
{
    /**
     * Returns the money as an instance of the class, e.g. of the class a static method of money is called on;
     * money of another class is created by fromCents() of the class.
     *
     * @template T of Money
     * @param class-string<T> $class
     * @return T
     */
    public static function of(string $class, Money $money): Money
    {
        return $money instanceof $class ? $money : $class::fromCents($money->getCents(), $money->getCurrency());
    }
}
