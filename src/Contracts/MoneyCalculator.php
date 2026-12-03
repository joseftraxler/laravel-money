<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\NullableMoney;

interface MoneyCalculator
{
    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function add(Money ...$money): static;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function subtract(Money ...$money): static;

    /**
     * Sum of the amounts in the same currency. A list that may be empty can be summed
     * with zero(), e.g. Money::zero($currency)->add(...$amounts).
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function sum(Money $first, Money ...$money): static;

    /**
     * The smallest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function min(Money $first, Money ...$money): static;

    /**
     * The largest of the amounts in the same currency, the first one of equal amounts.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function max(Money $first, Money ...$money): static;

    /**
     * Average of the amounts in the same currency. The sum is divided by the number of amounts
     * as by divide(), so the result is rounded half up to minor units; another mode can be used
     * by Money::sum(...$amounts)->divide(count($amounts), $mode), which gives the same result.
     *
     * @throws MoneyMismatchCurrencyException
     */
    public static function avg(Money $first, Money ...$money): static;

    /**
     * The exact product is rounded to minor units by the mode. A float multiplier is used with 15 significant digits,
     * which a double carries reliably, without further rounding (e.g. 1.005, whose binary value is 1.00499…).
     * A Multiplier, e.g. new Percent('21'), is used by its exact multiplier (0.21).
     *
     * @param int|float|numeric-string|Multiplier $multiplier
     *
     * @throws InvalidNumberException when the multiplier is not in decimal notation (e.g. "1e2") or a float multiplier is NAN or INF
     */
    public function multiply(int|float|string|Multiplier $multiplier, RoundMode $mode = RoundMode::HalfUp): static;

    /**
     * The quotient is calculated with 14 decimal places and rounded to minor units by the mode, with further
     * non-zero digits it is rounded as the exact one (e.g. RoundMode::Up rounds any positive quotient up).
     * A float divisor is used with 15 significant digits without further rounding, as in multiply().
     * A Multiplier, e.g. new Percent('121'), is used by its exact multiplier (1.21).
     *
     * @param int|float|numeric-string|Multiplier $divisor
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation (e.g. "1e2") or a float divisor is NAN or INF
     * @throws DivisionByZeroException when the divisor is zero (digits beyond 14 decimal places are ignored)
     */
    public function divide(int|float|string|Multiplier $divisor, RoundMode $mode = RoundMode::HalfUp): static;

    /**
     * Remainder after dividing the amount by another amount in the same currency.
     * The remainder has the sign of the dividend.
     *
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException when the divisor is zero
     */
    public function mod(Money $divisor): static;

    /**
     * Ratio of the amount to another amount in the same currency, rounded half away from zero to 14 decimal places
     * and without trailing zeros (e.g. "0.55", "1", "0.66666666666667").
     *
     * @return numeric-string
     *
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException when the given amount is zero
     */
    public function ratioOf(Money $money): string;

    /**
     * Whether the amount is exactly numerator / denominator of the total in the same currency, e.g.
     * Money::EUR('2.00')->isRatioOf(Money::EUR('3.00'), 2, 3) or Money::EUR('5.50')->isRatioOf(Money::EUR('10.00'), '0.55', 1).
     * The ratio is compared without division and rounding, so also ratios like 2/3 that ratioOf() rounds are compared exactly.
     * A float numerator or denominator is used with 15 significant digits without further rounding, as in multiply().
     *
     * @param int|float|numeric-string $numerator
     * @param int|float|numeric-string $denominator
     *
     * @throws InvalidNumberException when the numerator or the denominator is not in decimal notation (e.g. "1e2")
     *                                or is a float NAN or INF
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException when the total or the denominator is zero
     */
    public function isRatioOf(Money $total, int|float|string $numerator, int|float|string $denominator): bool;

    public function absolute(): static;

    public function negative(): static;

    /**
     * Splits the amount by the given ratios without losing any minor units. A single ratio
     * gets the whole amount; a zero ratio gives a zero part, but at least one ratio must be
     * positive. Decimal ratios are calculated exactly with all their decimal places, a float ratio is used
     * with 15 significant digits without further rounding, as in multiply(). The leftover minor units are given
     * by the bound Allocator, whose parts are checked to add up to the amount.
     *
     * @param int<0, max>|float|numeric-string ...$ratios non-negative integers, floats or numbers in decimal notation
     * @return non-empty-list<static> parts in the order of the ratios
     *
     * @throws NoRatiosException when no ratios are given
     * @throws ZeroRatiosSumException when all ratios are zero
     * @throws InvalidNumberException when a ratio is not in decimal notation (e.g. "1e2") or a float ratio is NAN or INF
     * @throws MoneyAllocationException when the bound allocator returns invalid parts
     */
    public function allocate(int|float|string ...$ratios): array;

    /**
     * Splits the amount into n equal parts without losing any minor units, by the bound Allocator as allocate()
     * with n equal ratios.
     *
     * @param positive-int $n
     * @return non-empty-list<static>
     *
     * @throws ZeroPartsException when the number of parts is zero
     * @throws MoneyAllocationException when the bound allocator returns invalid parts
     */
    public function allocateTo(int $n): array;

    /**
     * Converts the amount to another currency by the given rate of one unit of this currency in the target currency
     * (e.g. Money::EUR('100.00')->convertWithRate('CZK', '25.12') gives 2512.00 CZK). The exact product is rounded
     * to the precision of the target currency by the mode, as in multiply(). An amount in the target currency
     * is returned as it is, the rate is only validated.
     *
     * @param Currencyable|non-empty-string $currency
     * @param numeric-string $rate a positive number in decimal notation
     *
     * @throws InvalidNumberException when the rate is not in decimal notation (e.g. "1e2") or is not positive
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public function convertWithRate(Currencyable|string $currency, string $rate, RoundMode $mode = RoundMode::HalfUp): static;

    /**
     * Converts the amount to another currency by the rate of the bound ExchangeRateProvider on the date (null
     * for the current rate, a provider without historical rates ignores the date), rounded half up as in multiply().
     * For another rounding mode, give the rate of the provider to convertWithRate(). An amount in the target currency
     * is returned as it is without asking the provider. An exception of the provider, e.g. when it knows no rate,
     * is passed through unchanged.
     *
     * @param Currencyable|non-empty-string $currency
     *
     * @throws ExchangeRateException when no provider is bound or the provider returns an invalid rate
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public function convertTo(Currencyable|string $currency, ?\DateTimeInterface $date = null): static;

    /**
     * Proxy for the dividing operations (ratioOf(), isRatioOf(), divide(), mod(), allocate(), allocateTo())
     * that returns null instead of throwing when the result is undefined because of division by zero.
     * Other errors, e.g. a currency mismatch, still throw.
     *
     * @return NullableMoney<static&Money>
     */
    public function nullable(): NullableMoney;

    public function isNegative(): bool;

    public function isPositive(): bool;

    public function isZero(): bool;

    /**
     * Whether all the given amounts are in the currency of this amount, true when none are given.
     */
    public function isSameCurrency(Money ...$money): bool;

    /**
     * Whether the amount equals another one, false for an amount in another currency.
     */
    public function equals(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThan(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThanOrEqual(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThan(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThanOrEqual(Money $money): bool;

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function compare(Money $money): int;

    public function round(
        RoundMode $mode = RoundMode::HalfUp,
        RoundUnit $unit = RoundUnit::MajorUnit
    ): static;
}
