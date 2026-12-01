<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * Runtime checks of the arguments that are repeated across the implementation. An assertion states
 * the valid state and throws an exception that states what is wrong, e.g.
 * Assert::that($money)->hasSameCurrencyAs($other) throws MoneyMismatchCurrencyException::becauseCurrenciesDiffer().
 *
 * Each entry point returns the assertions of one domain (money and numbers, JSON data, the configuration, a cast…),
 * so only the methods that fit the value are offered. Methods is… and has… only check the value, methods as… check
 * it and return it with the narrowed type.
 *
 * @internal
 */
final class Assert
{
    /**
     * Returns the assertions on money or on a number given as an integer or a string.
     *
     * @return ($value is Money ? MoneyAssertion : NumberAssertion)
     */
    public static function that(Money|int|string $value): MoneyAssertion|NumberAssertion
    {
        return $value instanceof Money ? new MoneyAssertion($value) : new NumberAssertion($value);
    }

    /**
     * @param list<int|string> $ratios
     */
    public static function ratios(array $ratios): RatiosAssertion
    {
        return new RatiosAssertion($ratios);
    }

    public static function numberOfParts(int $n): NumberOfPartsAssertion
    {
        return new NumberOfPartsAssertion($n);
    }

    public static function currencyCode(string $code): CurrencyCodeAssertion
    {
        return new CurrencyCodeAssertion($code);
    }

    /**
     * @param array<mixed> $data decoded JSON data of money serialized by toJson()
     */
    public static function json(array $data): JsonAssertion
    {
        return new JsonAssertion($data);
    }

    public static function config(mixed $value): ConfigAssertion
    {
        return new ConfigAssertion($value);
    }

    public static function castValue(mixed $value): CastValueAssertion
    {
        return new CastValueAssertion($value);
    }

    public static function castCurrency(mixed $currency): CastCurrencyAssertion
    {
        return new CastCurrencyAssertion($currency);
    }

    public static function castCents(mixed $cents): CastCentsAssertion
    {
        return new CastCentsAssertion($cents);
    }
}
