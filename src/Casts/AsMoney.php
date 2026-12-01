<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use JosefTraxler\LaravelMoney\Builders\MoneyCastBuilder;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;

final class AsMoney
{
    /**
     * @param null|non-empty-string|Contracts\Currencyable $currency
     *
     * @return ($currency is null ? MoneyCastBuilder : CastsAttributes<Contracts\Money,Contracts\Money>)
     */
    public static function inDecimal(
        null|string|Contracts\Currencyable $currency = null,
    ): MoneyCastBuilder|CastsAttributes {
        $builder = new MoneyCastBuilder(
            getMoney: function ($value, Contracts\Currencyable $currency): Contracts\Money {
                /** @var numeric-string $value */
                return Money::fromDecimal($value, $currency);
            },
            setMoney: function (Contracts\Money $money) {
                return $money->getDecimal();
            },
            normalizeValue: function (int|string $value): int|string {
                Assert::that($value)->isAmountInDecimalNotation();
                return $value;
            },
        );
        return is_null($currency) ? $builder : $builder->withCurrency($currency);
    }

    /**
     * @param null|non-empty-string|Contracts\Currencyable $currency
     *
     * @return ($currency is null ? MoneyCastBuilder : CastsAttributes<Contracts\Money,Contracts\Money>)
     */
    public static function inCents(
        null|string|Contracts\Currencyable $currency = null,
    ): MoneyCastBuilder|CastsAttributes {
        $builder = new MoneyCastBuilder(
            getMoney: function ($value, Contracts\Currencyable $currency): Contracts\Money {
                return Money::fromCents(self::cents($value), $currency);
            },
            setMoney: function (Contracts\Money $money) {
                return $money->getCents();
            },
            // cents do not depend on the currency precision
            normalizeValue: fn (int|string $value): string => self::cents($value),
        );
        return is_null($currency) ? $builder : $builder->withCurrency($currency);
    }

    /**
     * Cents stored in an integer column, unlike Money::fromCents() without a decimal point (e.g. not "150.00").
     *
     * @return numeric-string
     *
     * @throws InvalidNumberException when the cents are not an integer or an integer numeric-string
     */
    private static function cents(mixed $value): string
    {
        if (! is_int($value) && ! is_string($value)) {
            throw InvalidNumberException::becauseCastCentsAreNotInteger($value);
        }
        return bcadd(Assert::that($value)->asCentsInIntegerNotation(), '0', scale: 0);
    }
}
