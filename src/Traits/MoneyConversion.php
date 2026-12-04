<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyGettable
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyFactory
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\MoneyConversion
 */
trait MoneyConversion
{
    #[\NoDiscard('money is immutable, the operation returns the result')]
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

    #[\NoDiscard('money is immutable, the operation returns the result')]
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
}
