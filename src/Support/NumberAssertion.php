<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;

/**
 * Assertions on a number given as an integer or a string, created by Assert::that(). Methods is… and has… only check
 * the number, methods as… check it and return it with the narrowed type (a numeric-string). The notation is named
 * by the role of the number, because each role has its own exception and amounts do not accept a decimal point
 * without digits on both sides (e.g. ".5" or "5.").
 *
 * @internal
 */
final class NumberAssertion
{
    private readonly string $number;

    public function __construct(int|string $number)
    {
        // integers are converted exactly and are always in decimal notation
        $this->number = (string) $number;
    }

    /**
     * An integer or a decimal number with digits on both sides of the decimal point (not e.g. ".5", "5.", "1e2" or " 2").
     *
     * @return numeric-string
     *
     * @throws InvalidNumberException when the amount is not in decimal notation
     */
    public function asAmountInDecimalNotation(): string
    {
        $amount = $this->number;
        if (! Calculator::isAmountNotation($amount)) {
            throw InvalidNumberException::becauseAmountIsNotInDecimalNotation($amount);
        }
        return $amount;
    }

    /**
     * Checks the notation of an amount whose original type is kept, see asAmountInDecimalNotation().
     *
     * @throws InvalidNumberException when the amount is not in decimal notation
     */
    public function isAmountInDecimalNotation(): void
    {
        $this->asAmountInDecimalNotation();
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the multiplier is not in decimal notation
     */
    public function asMultiplierInDecimalNotation(): string
    {
        $multiplier = $this->number;
        if (! Calculator::isDecimalNotation($multiplier)) {
            throw InvalidNumberException::becauseMultiplierIsNotInDecimalNotation($multiplier);
        }
        return $multiplier;
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation
     */
    public function asDivisorInDecimalNotation(): string
    {
        $divisor = $this->number;
        if (! Calculator::isDecimalNotation($divisor)) {
            throw InvalidNumberException::becauseDivisorIsNotInDecimalNotation($divisor);
        }
        return $divisor;
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the ratio is not in decimal notation
     */
    public function asRatioInDecimalNotation(): string
    {
        $ratio = $this->number;
        if (! Calculator::isDecimalNotation($ratio)) {
            throw InvalidNumberException::becauseRatioIsNotInDecimalNotation($ratio);
        }
        return $ratio;
    }

    /**
     * The notation of the ratio is asserted first, so any string can be given.
     *
     * @throws InvalidNumberException when the ratio is not in decimal notation
     * @throws MoneyAllocationException when the ratio is negative
     */
    public function isNonNegativeRatio(): void
    {
        $ratio = $this->asRatioInDecimalNotation();
        // compared with all decimal places of the ratio, so e.g. "-0.00" is not negative
        if (str_starts_with($ratio, '-') && bccomp($ratio, '0', strlen($ratio)) !== 0) {
            throw MoneyAllocationException::becauseRatioIsNegative($ratio);
        }
    }

    /**
     * The sum of the ratios scaled to integers.
     *
     * @throws ZeroRatiosSumException when the sum is zero, i.e. all ratios are zero
     */
    public function isNonZeroSumOfRatios(): void
    {
        if ($this->number === '0') {
            throw ZeroRatiosSumException::becauseAllRatiosAreZero();
        }
    }

    /**
     * The divisor is not zero within the scale of the calculation, digits beyond it are ignored by the division,
     * so they make no divisor non-zero. The notation of the divisor is asserted first, so any string can be given.
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation
     * @throws DivisionByZeroException when the divisor is zero
     */
    public function isNonZeroDivisor(): void
    {
        if (bccomp($this->asDivisorInDecimalNotation(), '0', Calculator::SCALE) === 0) {
            throw DivisionByZeroException::becauseDivisorIsZero();
        }
    }

    /**
     * Zeros beyond the precision (e.g. "0.9900" for 2 places) do not change the amount, other digits would be lost.
     *
     * @param string|null $givenAs the original form of the amount reported by the exception, e.g. as the user typed it
     *
     * @throws InvalidNumberException when the amount has non-zero digits beyond the precision
     */
    public function hasNoNonZeroDigitsBeyond(int $precision, ?string $givenAs = null): void
    {
        if (Calculator::hasDigitsBeyond($this->number, $precision)) {
            throw InvalidNumberException::becauseAmountHasNonZeroDigitsBeyondPrecision($givenAs ?? $this->number, $precision);
        }
    }

    /**
     * Zeros in the fraction (e.g. "150.00") do not change the cents, other digits would be lost.
     *
     * @throws InvalidNumberException when the cents have a non-zero fractional part
     */
    public function isWholeNumberOfCents(): void
    {
        if (Calculator::hasDigitsBeyond($this->number, decimalPlaces: 0)) {
            throw InvalidNumberException::becauseCentsHaveNonZeroFraction($this->number);
        }
    }
}
