<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;

interface MoneyArithmetic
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

    public function round(
        RoundMode $mode = RoundMode::HalfUp,
        RoundUnit $unit = RoundUnit::MajorUnit
    ): static;
}
