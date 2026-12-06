<?php

declare(strict_types=1);

namespace Tests\Stubs;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;

/**
 * An exchange rate provider that returns the given rate, even an invalid one, and records its calls.
 */
final class FakeExchangeRateProvider implements ExchangeRateProvider
{
    /** @var list<array{string, string, ?\DateTimeInterface}> */
    public array $calls = [];

    public function __construct(private readonly string $rate)
    {
    }

    public function rate(Currency $from, Currency $to, ?\DateTimeInterface $date = null): string
    {
        $this->calls[] = [$from->getCode(), $to->getCode(), $date];
        /** @var numeric-string */
        return $this->rate;
    }
}
