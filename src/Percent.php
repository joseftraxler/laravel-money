<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * A percentage to multiply or divide money by, e.g. Money::EUR('100.00')->multiply(new Percent('21')) gives 21.00 EUR.
 * Its multiplier is exact (e.g. "0.081" for 8.1 %), so the result is rounded only once to minor units.
 * Zero and negative percentages are accepted as multipliers are, dividing by zero percent throws as by zero.
 */
final class Percent implements Contracts\Multiplier
{
    /** @var numeric-string */
    private readonly string $percent;

    /** @var numeric-string */
    private readonly string $multiplier;

    /**
     * @param int|float|numeric-string $percent a float is used with 15 significant digits, as in Money::multiply()
     *
     * @throws InvalidNumberException when the percentage is not in decimal notation (e.g. "1e2") or a float percentage
     *                                is NAN or INF
     */
    public function __construct(int|float|string $percent)
    {
        $percent = Assert::thatPercent(is_float($percent) ? FloatConverter::toDecimal($percent) : $percent)
            ->isInDecimalNotation()
            ->value();
        $this->percent = Calculator::normalizeDecimal((string) $percent);
        $this->multiplier = Calculator::percentToMultiplier($this->percent);
    }

    /**
     * The percentage in decimal notation with the decimal places as given (e.g. "8.1", "21.00", "0.5" for ".5"),
     * a float with 15 significant digits (e.g. "8.1" for 8.1).
     *
     * @return numeric-string
     */
    public function getPercent(): string
    {
        return $this->percent;
    }

    public function getMultiplier(): string
    {
        return $this->multiplier;
    }
}
