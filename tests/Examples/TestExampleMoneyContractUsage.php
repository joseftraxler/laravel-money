<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * Code typed only to the contract, analysed by PHPStan, so that it fails when the contract
 * stops providing the JSON serialization or the conversion to a string.
 */
final class TestExampleMoneyContractUsage
{
    /**
     * @param class-string<Money> $class
     */
    public static function fromJson(string $class, string $json): Money
    {
        return $class::fromJson($json);
    }

    public static function toJson(Money $money): string
    {
        return $money->toJson();
    }

    /**
     * @return array{decimal: numeric-string, currency: non-empty-string}
     */
    public static function jsonSerialize(Money $money): array
    {
        return $money->jsonSerialize();
    }

    public static function toString(Money $money): string
    {
        return (string) $money;
    }
}
