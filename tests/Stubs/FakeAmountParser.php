<?php

declare(strict_types=1);

namespace Tests\Stubs;

use JosefTraxler\LaravelMoney\Contracts\AmountParser;
use JosefTraxler\LaravelMoney\Contracts\Currency;

/**
 * A parser that returns the given decimal, even an invalid one, and records its calls.
 */
final class FakeAmountParser implements AmountParser
{
    /** @var list<array{string, Currency, string}> */
    public array $calls = [];

    public function __construct(private readonly string $decimal)
    {
    }

    public function parse(string $amount, Currency $currency, string $locale): string
    {
        $this->calls[] = [$amount, $currency, $locale];
        /** @var numeric-string */
        return $this->decimal;
    }
}
