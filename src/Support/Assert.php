<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Support\Assertions\AmountAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\CastCentsAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\CastCurrencyAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\CastValueAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\CentsAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\ConfigAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\CurrencyCodeAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\DivisorAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\JsonAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\MoneyAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\MultiplierAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\NumberOfPartsAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\RatioAssertion;
use JosefTraxler\LaravelMoney\Support\Assertions\RatiosAssertion;

/**
 * Runtime checks of the arguments that are repeated across the implementation. An assertion states
 * the valid state and throws an exception that states what is wrong, e.g.
 * Assert::that($money)->hasSameCurrencyAs($other) throws MoneyMismatchCurrencyException::becauseCurrenciesDiffer().
 *
 * Each entry point returns the assertions of one domain (money, an amount, a divisor, JSON data, a cast…),
 * so only the methods that fit the value are offered. Methods is… and has… check the value and return
 * the assertion, so the checks can be chained, value() returns the value as given with the type narrowed
 * by the checks, e.g. Assert::thatDivisor($divisor)->isInDecimalNotation()->isNonZero()->value().
 *
 * @internal
 */
final class Assert
{
    /**
     * @template T of Money
     * @param T $money
     * @return MoneyAssertion<T>
     */
    public static function that(Money $money): MoneyAssertion
    {
        return new MoneyAssertion($money);
    }

    /**
     * @template T
     * @param T&(int|string) $amount
     * @return AmountAssertion<T&(int|string)>
     */
    public static function thatAmount(int|string $amount): AmountAssertion
    {
        return new AmountAssertion($amount);
    }

    /**
     * @template T
     * @param T&(int|string) $multiplier
     * @return MultiplierAssertion<T&(int|string)>
     */
    public static function thatMultiplier(int|string $multiplier): MultiplierAssertion
    {
        return new MultiplierAssertion($multiplier);
    }

    /**
     * @template T
     * @param T&(int|string) $divisor
     * @return DivisorAssertion<T&(int|string)>
     */
    public static function thatDivisor(int|string $divisor): DivisorAssertion
    {
        return new DivisorAssertion($divisor);
    }

    /**
     * @template T of int|string
     * @param T $cents
     * @return CentsAssertion<T>
     */
    public static function thatCents(int|string $cents): CentsAssertion
    {
        return new CentsAssertion($cents);
    }

    /**
     * @template T of list<int|string>
     * @param T $ratios
     * @return RatiosAssertion<T>
     */
    public static function thatRatios(array $ratios): RatiosAssertion
    {
        return new RatiosAssertion($ratios);
    }

    /**
     * @template T
     * @param T&(int|string) $ratio
     * @return RatioAssertion<T&(int|string)>
     */
    public static function thatRatio(int|string $ratio): RatioAssertion
    {
        return new RatioAssertion($ratio);
    }

    /**
     * @template T of int
     * @param T $n
     * @return NumberOfPartsAssertion<T>
     */
    public static function thatNumberOfParts(int $n): NumberOfPartsAssertion
    {
        return new NumberOfPartsAssertion($n);
    }

    /**
     * @template T of string
     * @param T $code
     * @return CurrencyCodeAssertion<T>
     */
    public static function thatCurrencyCode(string $code): CurrencyCodeAssertion
    {
        return new CurrencyCodeAssertion($code);
    }

    /**
     * @param array<mixed> $data decoded JSON data of money serialized by toJson()
     */
    public static function thatJson(array $data): JsonAssertion
    {
        return new JsonAssertion($data);
    }

    /**
     * @template T
     * @param T $value
     * @return ConfigAssertion<T>
     */
    public static function thatConfig(mixed $value): ConfigAssertion
    {
        return new ConfigAssertion($value);
    }

    /**
     * @template T
     * @param T $value
     * @return CastValueAssertion<T>
     */
    public static function thatCastValue(mixed $value): CastValueAssertion
    {
        return new CastValueAssertion($value);
    }

    /**
     * @template T
     * @param T $currency
     * @return CastCurrencyAssertion<T>
     */
    public static function thatCastCurrency(mixed $currency): CastCurrencyAssertion
    {
        return new CastCurrencyAssertion($currency);
    }

    /**
     * @template T
     * @param T $cents
     * @return CastCentsAssertion<T>
     */
    public static function thatCastCents(mixed $cents): CastCentsAssertion
    {
        return new CastCentsAssertion($cents);
    }
}
