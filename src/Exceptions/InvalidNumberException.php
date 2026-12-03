<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when
 * - an amount, a multiplier, a divisor, a percentage, a ratio or its numerator or denominator or an exchange rate
 *   is a string that is not a number in decimal notation (e.g. "1e2" or " 2"),
 * - an exchange rate is not positive,
 * - a float amount, multiplier, divisor, percentage, ratio or its numerator or denominator is NAN or INF,
 * - a localized amount cannot be parsed,
 * - an amount has non-zero digits beyond the currency precision or cents have a non-zero fractional part,
 * - a value assigned to a money cast is neither money nor a number, or is not money with a currency column,
 * - cents of a money cast are not an integer without a decimal point.
 */
final class InvalidNumberException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseMultiplierIsNotInDecimalNotation(string $multiplier): self
    {
        return new self(self::message('Multiplier', $multiplier));
    }

    /** @internal */
    public static function becauseDivisorIsNotInDecimalNotation(string $divisor): self
    {
        return new self(self::message('Divisor', $divisor));
    }

    /** @internal */
    public static function becauseNumeratorIsNotInDecimalNotation(string $numerator): self
    {
        return new self(self::message('Numerator', $numerator));
    }

    /** @internal */
    public static function becauseDenominatorIsNotInDecimalNotation(string $denominator): self
    {
        return new self(self::message('Denominator', $denominator));
    }

    /** @internal */
    public static function becauseRatioIsNotInDecimalNotation(string $ratio): self
    {
        return new self(self::message('Ratio', $ratio));
    }

    /** @internal */
    public static function becausePercentIsNotInDecimalNotation(string $percent): self
    {
        return new self(self::message('Percentage', $percent));
    }

    /** @internal */
    public static function becauseRateIsNotInDecimalNotation(string $rate): self
    {
        return new self(sprintf('Rate must be a number in decimal notation, "%s" given.', $rate));
    }

    /** @internal */
    public static function becauseRateIsNotPositive(string $rate): self
    {
        return new self(sprintf('Rate must be positive, "%s" given.', $rate));
    }

    /** @internal */
    public static function becauseAmountIsNotInDecimalNotation(string $amount): self
    {
        return new self(self::message('Amount', $amount));
    }

    /** @internal */
    public static function becauseFloatIsNotFinite(float $number): self
    {
        return new self(sprintf('Float must be a finite number, %s given.', var_export($number, return: true)));
    }

    /** @internal */
    public static function becauseCastValueIsNeitherMoneyNorNumber(mixed $value): self
    {
        return new self(sprintf(
            'Value must be a Money instance or a number, %s given.',
            is_string($value) ? '"' . $value . '"' : get_debug_type($value),
        ));
    }

    /**
     * An amount assigned to a money cast with a currency column has no currency, so its precision is unknown.
     *
     * @internal
     */
    public static function becauseCastValueWithCurrencyColumnIsNotMoney(string $key, string $currencyColumn, mixed $value): self
    {
        return new self(sprintf(
            'Value of "%s" must be a Money instance, because its currency is stored in "%s", %s given. Assign e.g. Money::fromDecimal($amount, $currency).',
            $key,
            $currencyColumn,
            match (true) {
                is_string($value) => '"' . $value . '"',
                is_int($value), is_float($value) => var_export($value, return: true),
                default => get_debug_type($value),
            },
        ));
    }

    /**
     * Cents of a money cast, unlike Money::fromCents(), must not have a decimal point (e.g. "150.00").
     *
     * @internal
     */
    public static function becauseCastCentsAreNotInteger(mixed $cents): self
    {
        return new self(sprintf(
            'Cents must be an integer or a numeric-string without a decimal point, "%s" given.',
            match (true) {
                is_string($cents) => $cents,
                is_float($cents) => var_export($cents, return: true),
                default => get_debug_type($cents),
            },
        ));
    }

    /** @internal */
    public static function becauseAmountIsNotInLocaleFormat(string $amount, string $locale): self
    {
        return new self(sprintf('Amount must be a number in the format of the locale "%s", "%s" given.', $locale, $amount));
    }

    /** @internal */
    public static function becauseAmountHasNonZeroDigitsBeyondPrecision(string $amount, int $precision): self
    {
        return new self(sprintf('Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" given.', $precision, $amount));
    }

    /** @internal */
    public static function becauseParsedAmountIsNotInDecimalNotation(string $amount, string $parsed): self
    {
        return new self(sprintf('Amount must be an integer or a number in decimal notation, "%s" parsed from "%s" given.', $parsed, $amount));
    }

    /** @internal */
    public static function becauseParsedAmountHasNonZeroDigitsBeyondPrecision(string $amount, string $parsed, int $precision): self
    {
        return new self(sprintf('Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" parsed from "%s" given.', $precision, $parsed, $amount));
    }

    /** @internal */
    public static function becauseCentsHaveNonZeroFraction(string $cents): self
    {
        return new self(sprintf('Cents must not have a non-zero fractional part, "%s" given.', $cents));
    }

    private static function message(string $name, string $number): string
    {
        return sprintf('%s must be an integer or a number in decimal notation, "%s" given.', $name, $number);
    }
}
