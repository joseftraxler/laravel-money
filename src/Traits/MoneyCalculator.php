<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\NullableMoney;
use JosefTraxler\LaravelMoney\Support\Allocator;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyCalculator
 */
trait MoneyCalculator
{
    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function add(Money ...$money): static
    {
        $this->assertSameCurrency(...$money);
        return static::fromCents(
            Calculator::add($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function subtract(Money ...$money): static
    {
        $this->assertSameCurrency(...$money);
        return static::fromCents(
            Calculator::subtract($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public static function sum(Money $first, Money ...$money): static
    {
        return self::asStatic($first)->add(...$money);
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public static function min(Money $first, Money ...$money): static
    {
        $min = $first;
        foreach ($money as $m) {
            // compared from the side of the first amount, so a currency mismatch expects its currency
            if ($min->greaterThan($m)) {
                $min = $m;
            }
        }
        return self::asStatic($min);
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public static function max(Money $first, Money ...$money): static
    {
        $max = $first;
        foreach ($money as $m) {
            if ($max->lessThan($m)) {
                $max = $m;
            }
        }
        return self::asStatic($max);
    }

    /**
     * @param int|numeric-string $multiplier
     *
     * @throws InvalidNumberException
     */
    public function multiply(int|string $multiplier): static
    {
        if (is_string($multiplier) && ! self::isDecimalNotation($multiplier)) {
            throw InvalidNumberException::multiplier($multiplier);
        }
        return static::fromCents(
            Calculator::multiply($this->getCents(), (string) $multiplier),
            $this->getCurrency(),
        );
    }

    /**
     * @param int|numeric-string $divisor
     *
     * @throws InvalidNumberException
     * @throws DivisionByZeroException
     */
    public function divide(int|string $divisor): static
    {
        if (is_string($divisor) && ! self::isDecimalNotation($divisor)) {
            throw InvalidNumberException::divisor($divisor);
        }
        $divisor = (string) $divisor;
        // digits beyond the scale of the calculation are ignored, so they make no divisor non-zero
        if (bccomp($divisor, '0', Calculator::SCALE) === 0) {
            throw DivisionByZeroException::divide();
        }
        return static::fromCents(
            Calculator::divide($this->getCents(), $divisor),
            $this->getCurrency(),
        );
    }

    /**
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException
     */
    public function mod(Money $divisor): static
    {
        $this->assertSameCurrency($divisor);
        if ($divisor->isZero()) {
            throw DivisionByZeroException::mod();
        }
        return static::fromCents(
            Calculator::mod($this->getCents(), $divisor->getCents()),
            $this->getCurrency(),
        );
    }

    /**
     * @throws MoneyMismatchCurrencyException
     * @throws DivisionByZeroException
     */
    public function ratioOf(Money $money): string
    {
        $this->assertSameCurrency($money);
        if ($money->isZero()) {
            throw DivisionByZeroException::ratioOf();
        }
        return bcdiv($this->getCents(), $money->getCents(), Calculator::SCALE);
    }

    public function absolute(): static
    {
        return static::fromCents(
            Calculator::absolute($this->getCents()),
            $this->getCurrency(),
        );
    }

    public function negative(): static
    {
        return static::fromCents(
            Calculator::negative($this->getCents()),
            $this->getCurrency(),
        );
    }

    public function allocate(int ...$ratios): array
    {
        return array_map(
            fn (string $cents): static => static::fromCents($cents, $this->getCurrency()),
            Allocator::allocate($this->getCents(), ...array_values($ratios)),
        );
    }

    public function allocateTo(int $n): array
    {
        return array_map(
            fn (string $cents): static => static::fromCents($cents, $this->getCurrency()),
            Allocator::allocateTo($this->getCents(), $n),
        );
    }

    public function nullable(): NullableMoney
    {
        return NullableMoney::of($this);
    }

    public function isNegative(): bool
    {
        return $this->getDecimal()[0] === '-';
    }

    public function isPositive(): bool
    {
        return ! $this->isNegative() && ! $this->isZero();
    }

    public function isZero(): bool
    {
        return $this->getCents() === '0';
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function equals(Money $money): bool
    {
        $this->assertSameCurrency($money);
        return $this->getDecimal() === $money->getDecimal();
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThan(Money $money): bool
    {
        return $this->compare($money) > 0;
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThanOrEqual(Money $money): bool
    {
        return $this->compare($money) >= 0;
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThan(Money $money): bool
    {
        return $this->compare($money) < 0;
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThanOrEqual(Money $money): bool
    {
        return $this->compare($money) <= 0;
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function compare(Money $money): int
    {
        $this->assertSameCurrency($money);
        return Calculator::compare($this->getCents(), $money->getCents());
    }

    public function round(RoundMode $mode = RoundMode::HalfUp, RoundUnit $unit = RoundUnit::MajorUnit): static
    {
        return static::fromCents(
            Calculator::roundToUnit($this->getCents(), $unit->toCentsUnit($this->getCurrency()), $mode),
            $this->getCurrency(),
        );
    }

    private static function asStatic(Money $money): static
    {
        return $money instanceof static ? $money : static::fromCents($money->getCents(), $money->getCurrency());
    }

    /**
     * Excludes numeric strings that bcmath does not accept, e.g. "1e2" or " 2".
     */
    private static function isDecimalNotation(string $number): bool
    {
        return preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)\z/', $number) === 1;
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    private function assertSameCurrency(Money ...$money): void
    {
        foreach ($money as $m) {
            if (! $this->getCurrency()->equals($m->getCurrency())) {
                throw MoneyMismatchCurrencyException::make(
                    expected: $this->getCurrency(),
                    actual: $m->getCurrency(),
                );
            }
        }
    }
}
