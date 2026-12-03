<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * Runtime checks of the arguments that are repeated across the implementation. An assertion states
 * the valid state and throws an exception that states what is wrong, e.g.
 * Assert::that($money)->hasSameCurrencyAs($other) throws MoneyMismatchCurrencyException::becauseCurrenciesDiffer().
 *
 * Each entry point returns the assertions of one domain (money, an amount, a divisor, JSON data, a cast…),
 * so only the methods that fit the value are offered. Methods is… and has… check the value, or are… and have…
 * the values of a collection as a whole, and return the assertion, so the checks can be chained, value() returns the value as given with the type narrowed
 * by the checks, e.g. Assert::thatDivisor($divisor)->isInDecimalNotation()->isNonZero()->value().
 *
 * @internal
 */
final class Assert
{
    /**
     * @template T of Money
     * @param T $money
     * @return Assertions\Money<T>
     */
    public static function that(Money $money): Assertions\Money
    {
        return new Assertions\Money($money);
    }

    /**
     * @template T
     * @param T&(int|string) $amount
     * @return Assertions\Amount<T&(int|string)>
     */
    public static function thatAmount(int|string $amount): Assertions\Amount
    {
        return new Assertions\Amount($amount);
    }

    /**
     * @template T
     * @param T&(int|string) $multiplier
     * @return Assertions\Multiplier<T&(int|string)>
     */
    public static function thatMultiplier(int|string $multiplier): Assertions\Multiplier
    {
        return new Assertions\Multiplier($multiplier);
    }

    /**
     * @template T
     * @param T&(int|string) $divisor
     * @return Assertions\Divisor<T&(int|string)>
     */
    public static function thatDivisor(int|string $divisor): Assertions\Divisor
    {
        return new Assertions\Divisor($divisor);
    }

    /**
     * @template T
     * @param T&(int|string) $percent
     * @return Assertions\Percent<T&(int|string)>
     */
    public static function thatPercent(int|string $percent): Assertions\Percent
    {
        return new Assertions\Percent($percent);
    }

    /**
     * @template T
     * @param T&(int|string) $numerator
     * @return Assertions\Numerator<T&(int|string)>
     */
    public static function thatNumerator(int|string $numerator): Assertions\Numerator
    {
        return new Assertions\Numerator($numerator);
    }

    /**
     * @template T
     * @param T&(int|string) $denominator
     * @return Assertions\Denominator<T&(int|string)>
     */
    public static function thatDenominator(int|string $denominator): Assertions\Denominator
    {
        return new Assertions\Denominator($denominator);
    }

    /**
     * @template T of float
     * @param T $number
     * @return Assertions\FloatNumber<T>
     */
    public static function thatFloat(float $number): Assertions\FloatNumber
    {
        return new Assertions\FloatNumber($number);
    }

    /**
     * @template T of int|string
     * @param T $cents
     * @return Assertions\Cents<T>
     */
    public static function thatCents(int|string $cents): Assertions\Cents
    {
        return new Assertions\Cents($cents);
    }

    /**
     * @template T of list<int|string>
     * @param T $ratios
     * @return Assertions\Ratios<T>
     */
    public static function thatRatios(array $ratios): Assertions\Ratios
    {
        return new Assertions\Ratios($ratios);
    }

    /**
     * @template T
     * @param T&(int|string) $ratio
     * @return Assertions\Ratio<T&(int|string)>
     */
    public static function thatRatio(int|string $ratio): Assertions\Ratio
    {
        return new Assertions\Ratio($ratio);
    }

    /**
     * @template T of string
     * @param T $rate
     * @return Assertions\Rate<T>
     */
    public static function thatRate(string $rate): Assertions\Rate
    {
        return new Assertions\Rate($rate);
    }

    /**
     * @template T of int
     * @param T $n
     * @return Assertions\NumberOfParts<T>
     */
    public static function thatNumberOfParts(int $n): Assertions\NumberOfParts
    {
        return new Assertions\NumberOfParts($n);
    }

    /**
     * @template T of array<mixed>
     * @param T $parts
     * @return Assertions\AllocatedParts<T>
     */
    public static function thatAllocatedParts(array $parts): Assertions\AllocatedParts
    {
        return new Assertions\AllocatedParts($parts);
    }

    /**
     * @template T of string
     * @param T $code
     * @return Assertions\CurrencyCode<T>
     */
    public static function thatCurrencyCode(string $code): Assertions\CurrencyCode
    {
        return new Assertions\CurrencyCode($code);
    }

    /**
     * @param array<mixed> $data decoded JSON data of money serialized by toJson()
     */
    public static function thatJson(array $data): Assertions\Json
    {
        return new Assertions\Json($data);
    }

    /**
     * @template T
     * @param T $value
     * @return Assertions\Config<T>
     */
    public static function thatConfig(mixed $value): Assertions\Config
    {
        return new Assertions\Config($value);
    }

    /**
     * @template T
     * @param T $value
     * @return Assertions\CastValue<T>
     */
    public static function thatCastValue(mixed $value): Assertions\CastValue
    {
        return new Assertions\CastValue($value);
    }

    /**
     * @template T
     * @param T $currency
     * @return Assertions\CastCurrency<T>
     */
    public static function thatCastCurrency(mixed $currency): Assertions\CastCurrency
    {
        return new Assertions\CastCurrency($currency);
    }

    /**
     * @template T
     * @param T $cents
     * @return Assertions\CastCents<T>
     */
    public static function thatCastCents(mixed $cents): Assertions\CastCents
    {
        return new Assertions\CastCents($cents);
    }

    /**
     * @template T of string
     * @param T $code
     * @return Assertions\CastCurrencyCode<T>
     */
    public static function thatCastCurrencyCode(string $code): Assertions\CastCurrencyCode
    {
        return new Assertions\CastCurrencyCode($code);
    }

    /**
     * @template T of string
     * @param T $column
     * @return Assertions\CastCurrencyColumn<T>
     */
    public static function thatCastCurrencyColumn(string $column): Assertions\CastCurrencyColumn
    {
        return new Assertions\CastCurrencyColumn($column);
    }

    /**
     * @template T of ?string
     * @param T $storage
     * @return Assertions\CastStorage<T>
     */
    public static function thatCastStorage(?string $storage): Assertions\CastStorage
    {
        return new Assertions\CastStorage($storage);
    }

    /**
     * @template T of array<string>
     * @param T $options
     * @return Assertions\CastOptions<T>
     */
    public static function thatCastOptions(array $options): Assertions\CastOptions
    {
        return new Assertions\CastOptions($options);
    }
}
