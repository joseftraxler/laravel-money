<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\NullableMoney;
use JosefTraxler\LaravelMoney\Support\Allocator;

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
            self::toMoneyPhp($this)->add(...array_map(self::toMoneyPhp(...), $money))->getAmount(),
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
            self::toMoneyPhp($this)->subtract(...array_map(self::toMoneyPhp(...), $money))->getAmount(),
            $this->getCurrency(),
        );
    }

    /**
     * @param int|numeric-string $multiplier
     */
    public function multiply(int|string $multiplier): static
    {
        return static::fromCents(
            self::toMoneyPhp($this)->multiply($multiplier)->getAmount(),
            $this->getCurrency(),
        );
    }

    /**
     * @param int|numeric-string $divisor
     *
     * @throws DivisionByZeroException
     */
    public function divide(int|string $divisor): static
    {
        // moneyphp ignores digits beyond its scale of 14 decimal places when checking for zero
        if (bccomp((string) $divisor, '0', 14) === 0) {
            throw DivisionByZeroException::divide();
        }
        return static::fromCents(
            self::toMoneyPhp($this)->divide($divisor)->getAmount(),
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
            self::toMoneyPhp($this)->mod(self::toMoneyPhp($divisor))->getAmount(),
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
        // computed directly, the result of moneyphp depends on its globally registered calculator
        return bcdiv($this->getCents(), $money->getCents(), 14);
    }

    public function absolute(): static
    {
        return static::fromCents(
            self::toMoneyPhp($this)->absolute()->getAmount(),
            $this->getCurrency(),
        );
    }

    public function negative(): static
    {
        return static::fromCents(
            self::toMoneyPhp($this)->negative()->getAmount(),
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
        $this->assertSameCurrency($money);
        return self::toMoneyPhp($this)->greaterThan(self::toMoneyPhp($money));
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function greaterThanOrEqual(Money $money): bool
    {
        $this->assertSameCurrency($money);
        return self::toMoneyPhp($this)->greaterThanOrEqual(self::toMoneyPhp($money));
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThan(Money $money): bool
    {
        $this->assertSameCurrency($money);
        return self::toMoneyPhp($this)->lessThan(self::toMoneyPhp($money));
    }

    /**
     * @throws MoneyMismatchCurrencyException
     */
    public function lessThanOrEqual(Money $money): bool
    {
        $this->assertSameCurrency($money);
        return self::toMoneyPhp($this)->lessThanOrEqual(self::toMoneyPhp($money));
    }

    public function compare(Money $money): int
    {
        $this->assertSameCurrency($money);
        return self::toMoneyPhp($this)->compare(self::toMoneyPhp($money));
    }

    public function round(RoundMode $mode = RoundMode::HalfUp, RoundUnit $unit = RoundUnit::MajorUnit): static
    {
        return static::fromCents(
            self::toMoneyPhp($this)->roundToUnit(
                $unit->toCentsUnit($this->getCurrency()),
                $mode->value,
            )->getAmount(),
            $this->getCurrency(),
        );
    }

    private static function toMoneyPhp(Money $money): \Money\Money
    {
        return new \Money\Money(
            $money->getCents(),
            new \Money\Currency($money->getCurrency()->getCode()),
        );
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
