<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Contracts\Multiplier;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Facades\Allocator;
use JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider;
use JosefTraxler\LaravelMoney\NullableMoney;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyCalculator
 */
trait MoneyCalculator
{
    public function add(Money ...$money): static
    {
        Assert::that($this)->hasSameCurrencyAs(...$money);
        return static::fromCents(
            Calculator::add($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    public function subtract(Money ...$money): static
    {
        Assert::that($this)->hasSameCurrencyAs(...$money);
        return static::fromCents(
            Calculator::subtract($this->getCents(), ...array_map(static fn (Money $m): string => $m->getCents(), array_values($money))),
            $this->getCurrency(),
        );
    }

    public static function sum(Money $first, Money ...$money): static
    {
        return self::asStatic($first)->add(...$money);
    }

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

    public static function avg(Money $first, Money ...$money): static
    {
        return self::sum($first, ...$money)->divide(count($money) + 1);
    }

    public function multiply(int|float|string|Multiplier $multiplier, RoundMode $mode = RoundMode::HalfUp): static
    {
        $multiplier = Assert::thatMultiplier(self::multiplierToDecimal($multiplier))->isInDecimalNotation()->value();
        return static::fromCents(
            Calculator::multiply($this->getCents(), (string) $multiplier, $mode),
            $this->getCurrency(),
        );
    }

    public function divide(int|float|string|Multiplier $divisor, RoundMode $mode = RoundMode::HalfUp): static
    {
        $divisor = Assert::thatDivisor(self::multiplierToDecimal($divisor))
            ->isInDecimalNotation()
            ->isNonZero()
            ->value();
        return static::fromCents(
            Calculator::divide($this->getCents(), (string) $divisor, $mode),
            $this->getCurrency(),
        );
    }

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
        $numerator = Assert::thatNumerator(self::floatToDecimal($numerator))->isInDecimalNotation()->value();
        $denominator = Assert::thatDenominator(self::floatToDecimal($denominator))->isInDecimalNotation()->value();
        // the currency is checked before the zeros, so a mismatch throws also through nullable()
        Assert::that($this)->hasSameCurrencyAs($total);
        Assert::that($total)->isNonZeroRatioDenominator();
        Assert::thatDenominator($denominator)->isNonZero();
        return Calculator::isRatio($this->getCents(), $total->getCents(), (string) $numerator, (string) $denominator);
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

    public function allocate(int|float|string ...$ratios): array
    {
        $ratios = Assert::thatRatios(array_map(self::floatToDecimal(...), array_values($ratios)))->areGiven()->value();
        $ratios = array_map(
            static fn (int|string $ratio): string => (string) Assert::thatRatio($ratio)->isInDecimalNotation()->isNonNegative()->value(),
            $ratios,
        );
        Assert::thatRatios($ratios)->areNotAllZero();
        return $this->allocateByAllocator($ratios);
    }

    public function allocateTo(int $n): array
    {
        Assert::thatNumberOfParts($n)->isNonZero()->isNonNegative();
        return $this->allocateByAllocator(array_fill(0, $n, '1'));
    }

    public function convertWithRate(Currencyable|string $currency, string $rate, RoundMode $mode = RoundMode::HalfUp): static
    {
        $rate = Assert::thatRate($rate)->isPositive()->value();
        $currency = Currency::of($currency);
        if ($this->getCurrency()->equals($currency)) {
            return $this;
        }
        return static::fromCents(
            Calculator::convert($this->getCents(), $rate, $this->getCurrency()->getPrecision(), $currency->getPrecision(), $mode),
            $currency,
        );
    }

    public function convertTo(Currencyable|string $currency, ?\DateTimeInterface $date = null): static
    {
        $currency = Currency::of($currency);
        if ($this->getCurrency()->equals($currency)) {
            return $this;
        }
        // the rate is checked here, so that an invalid rate is reported as an error of the provider
        $rate = Assert::thatRate(ExchangeRateProvider::rate($this->getCurrency(), $currency, $date))
            ->isValidRateOfProvider($this->getCurrency(), $currency)
            ->value();
        return $this->convertWithRate($currency, $rate);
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

    public function isSameCurrency(Money ...$money): bool
    {
        foreach ($money as $m) {
            if (! $this->getCurrency()->equals($m->getCurrency())) {
                return false;
            }
        }
        return true;
    }

    public function equals(Money $money): bool
    {
        return $this->isSameCurrency($money) && $this->getDecimal() === $money->getDecimal();
    }

    public function greaterThan(Money $money): bool
    {
        return $this->compare($money) > 0;
    }

    public function greaterThanOrEqual(Money $money): bool
    {
        return $this->compare($money) >= 0;
    }

    public function lessThan(Money $money): bool
    {
        return $this->compare($money) < 0;
    }

    public function lessThanOrEqual(Money $money): bool
    {
        return $this->compare($money) <= 0;
    }

    public function compare(Money $money): int
    {
        Assert::that($this)->hasSameCurrencyAs($money);
        return Calculator::compare($this->getCents(), $money->getCents());
    }

    public function round(RoundMode $mode = RoundMode::HalfUp, RoundUnit $unit = RoundUnit::MajorUnit): static
    {
        return static::fromCents(
            Calculator::roundToUnit($this->getCents(), $unit->toCentsUnit($this->getCurrency()), $mode),
            $this->getCurrency(),
        );
    }

    /**
     * Splits the money by the bound allocator. The allocator may be replaced by the application, so its parts
     * are checked, so that it cannot lose or create money.
     *
     * @param non-empty-list<numeric-string> $ratios validated ratios
     * @return non-empty-list<static>
     *
     * @throws MoneyAllocationException when the allocator does not return a list of integer cents for each ratio
     *                                  that add up to the amount
     */
    private function allocateByAllocator(array $ratios): array
    {
        $parts = Assert::thatAllocatedParts(Allocator::allocate($this->getCents(), $ratios))
            ->areList()
            ->areAsManyAsRatios(count($ratios))
            ->addUpTo($this->getCents())
            ->value();
        return array_map(
            fn (string $cents): static => static::fromCents($cents, $this->getCurrency()),
            $parts,
        );
    }

    private static function asStatic(Money $money): static
    {
        return $money instanceof static ? $money : static::fromCents($money->getCents(), $money->getCurrency());
    }

    /**
     * A float multiplier, divisor or ratio is converted to 15 significant digits without further rounding, unlike
     * a float amount, which is rounded to the currency precision; integers and strings are checked by the callers
     * as given.
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    private static function floatToDecimal(int|float|string $number): int|string
    {
        return is_float($number) ? FloatConverter::toDecimal($number) : $number;
    }

    /**
     * A Multiplier gives its multiplier, which the callers check as a string given to them.
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    private static function multiplierToDecimal(int|float|string|Multiplier $number): int|string
    {
        return $number instanceof Multiplier ? $number->getMultiplier() : self::floatToDecimal($number);
    }
}
