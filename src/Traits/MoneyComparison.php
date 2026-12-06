<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\MoneyInstance;

/**
 * sum() and avg() add and divide the amounts by MoneyArithmetic.
 *
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyComparison
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyArithmetic
 */
trait MoneyComparison
{
    /**
     * Sum of the amounts in the same currency. A list that may be empty can be summed
     * with zero(), e.g. Money::zero($currency)->add(...$amounts).
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function sum(Money $first, Money ...$money): static
    {
        return MoneyInstance::of(static::class, $first)->add(...$money);
    }

    /**
     * The smallest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function min(Money $first, Money ...$money): static
    {
        $min = $first;
        foreach ($money as $m) {
            // compared from the side of the first amount, so a currency mismatch expects its currency
            if ($min->greaterThan($m)) {
                $min = $m;
            }
        }
        return MoneyInstance::of(static::class, $min);
    }

    /**
     * The largest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function max(Money $first, Money ...$money): static
    {
        $max = $first;
        foreach ($money as $m) {
            if ($max->lessThan($m)) {
                $max = $m;
            }
        }
        return MoneyInstance::of(static::class, $max);
    }

    /**
     * Average of the amounts in the same currency. The sum is divided by the number of amounts
     * as by divide(), so the result is rounded half up to minor units; another mode can be used
     * by Money::sum(...$amounts)->divide(count($amounts), $mode), which gives the same result.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function avg(Money $first, Money ...$money): static
    {
        return self::sum($first, ...$money)->divide(count($money) + 1);
    }

    public function isNegative(): bool
    {
        return $this->getDecimal()[0] === '-';
    }

    public function isPositive(): bool
    {
        return ! $this->isNegative() && ! $this->isZero();
    }

    public function isZero(): bool
    {
        return $this->getCents() === '0';
    }

    public function isSameCurrency(Money ...$money): bool
    {
        foreach ($money as $m) {
            if (! $this->getCurrency()->equals($m->getCurrency())) {
                return false;
            }
        }
        return true;
    }

    public function equals(Money $money): bool
    {
        return $this->isSameCurrency($money) && $this->getDecimal() === $money->getDecimal();
    }

    public function greaterThan(Money $money): bool
    {
        return $this->compare($money) > 0;
    }

    public function greaterThanOrEqual(Money $money): bool
    {
        return $this->compare($money) >= 0;
    }

    public function lessThan(Money $money): bool
    {
        return $this->compare($money) < 0;
    }

    public function lessThanOrEqual(Money $money): bool
    {
        return $this->compare($money) <= 0;
    }

    public function compare(Money $money): int
    {
        Assert::that($this)->hasSameCurrencyAs($money);
        return Calculator::compare($this->getCents(), $money->getCents());
    }
}
