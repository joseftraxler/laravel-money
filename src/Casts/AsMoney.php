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
     * @return ($currency is null ? MoneyCastBuilder : CastsAttributes<Contracts\Money,Contracts\Money>&\Stringable)
     */
    public static function inDecimal(
        null|string|Contracts\Currencyable $currency = null,
    ): MoneyCastBuilder|CastsAttributes {
        $builder = new MoneyCastBuilder(
            getMoney: function ($value, Contracts\Currencyable $currency): Contracts\Money {
                /** @var int|float|numeric-string $value */
                return Money::fromDecimal($value, $currency);
            },
            setMoney: function (Contracts\Money $money) {
                return $money->getDecimal();
            },
            // with a fixed currency, a float is rounded to its precision by Money::fromDecimal()
            normalizeValue: function (int|float|string $value): int|float|string {
                if (is_float($value)) {
                    return Assert::thatFloat($value)->isFinite()->value();
                }
                return Assert::thatAmount($value)->isInDecimalNotation()->value();
            },
            storage: 'decimal',
        );
        return is_null($currency) ? $builder : $builder->withCurrency($currency);
    }

    /**
     * @param null|non-empty-string|Contracts\Currencyable $currency
     *
     * @return ($currency is null ? MoneyCastBuilder : CastsAttributes<Contracts\Money,Contracts\Money>&\Stringable)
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
            normalizeValue: fn (int|float|string $value): string => self::cents($value),
            storage: 'cents',
        );
        return is_null($currency) ? $builder : $builder->withCurrency($currency);
    }

    /**
     * Cents stored in an integer column, unlike Money::fromCents() without a decimal point (e.g. not "150.00").
     * A float is not accepted, like by Money::fromCents(), a number assigned to the cast is cents, not an amount.
     *
     * @return numeric-string
     *
     * @throws InvalidNumberException when the cents are not an integer or an integer numeric-string (e.g. a float)
     */
    private static function cents(mixed $value): string
    {
        return bcadd((string) Assert::thatCastCents($value)->isInteger()->value(), '0', scale: 0);
    }
}
