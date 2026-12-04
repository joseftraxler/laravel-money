<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Contracts\Multiplier;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyArithmetic
 */
trait MoneyArithmetic
{
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function add(Money ...$money): static
    {
        Assert::that($this)->hasSameCurrencyAs(...$money);
        return static::fromCents(
            Calculator::add($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function subtract(Money ...$money): static
    {
        Assert::that($this)->hasSameCurrencyAs(...$money);
        return static::fromCents(
            Calculator::subtract($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function multiply(int|float|string|Multiplier $multiplier, RoundMode $mode = RoundMode::HalfUp): static
    {
        $multiplier = Assert::thatMultiplier(FloatConverter::multiplierToDecimal($multiplier))
            ->isInDecimalNotation()
            ->value();
        return static::fromCents(
            Calculator::multiply($this->getCents(), (string) $multiplier, $mode),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function divide(int|float|string|Multiplier $divisor, RoundMode $mode = RoundMode::HalfUp): static
    {
        $divisor = Assert::thatDivisor(FloatConverter::multiplierToDecimal($divisor))
            ->isInDecimalNotation()
            ->isNonZero()
            ->value();
        return static::fromCents(
            Calculator::divide($this->getCents(), (string) $divisor, $mode),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function mod(Money $divisor): static
    {
        Assert::that($this)->hasSameCurrencyAs($divisor);
        Assert::that($divisor)->isNonZeroRemainderDivisor();
        return static::fromCents(
            Calculator::mod($this->getCents(), $divisor->getCents()),
            $this->getCurrency(),
        );
    }

    public function ratioOf(Money $money): string
    {
        Assert::that($this)->hasSameCurrencyAs($money);
        Assert::that($money)->isNonZeroRatioDenominator();
        return Calculator::ratio($this->getCents(), $money->getCents());
    }

    public function isRatioOf(Money $total, int|float|string $numerator, int|float|string $denominator): bool
    {
        $numerator = Assert::thatNumerator(FloatConverter::floatToDecimal($numerator))
            ->isInDecimalNotation()
            ->value();
        $denominator = Assert::thatDenominator(FloatConverter::floatToDecimal($denominator))
            ->isInDecimalNotation()
            ->value();
        // the currency is checked before the zeros, so a mismatch throws also through nullable()
        Assert::that($this)->hasSameCurrencyAs($total);
        Assert::that($total)->isNonZeroRatioDenominator();
        Assert::thatDenominator($denominator)->isNonZero();
        return Calculator::isRatio($this->getCents(), $total->getCents(), (string) $numerator, (string) $denominator);
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function absolute(): static
    {
        return static::fromCents(
            Calculator::absolute($this->getCents()),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function negative(): static
    {
        return static::fromCents(
            Calculator::negative($this->getCents()),
            $this->getCurrency(),
        );
    }

    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function round(RoundMode $mode = RoundMode::HalfUp, RoundUnit $unit = RoundUnit::MajorUnit): static
    {
        return static::fromCents(
            Calculator::roundToUnit($this->getCents(), $unit->toCentsUnit($this->getCurrency()), $mode),
            $this->getCurrency(),
        );
    }
}
