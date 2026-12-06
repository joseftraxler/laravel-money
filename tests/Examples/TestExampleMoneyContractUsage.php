<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Contracts\Money;

/**
 * Code typed only to the contract, analysed by PHPStan, so that it fails when the contract
 * stops providing the static factories the package creates any implementation by, the JSON serialization
 * or the conversion to a string or accepting floats as multipliers, divisors and ratios.
 */
final class TestExampleMoneyContractUsage
{
    /**
     * @param class-string<Money> $class
     * @param numeric-string $decimal
     * @param non-empty-string $currency
     */
    public static function fromDecimal(string $class, string $decimal, string $currency): Money
    {
        return $class::fromDecimal($decimal, $currency);
    }

    /**
     * @param class-string<Money> $class
     * @param numeric-string $cents
     * @param non-empty-string $currency
     */
    public static function fromCents(string $class, string $cents, string $currency): Money
    {
        return $class::fromCents($cents, $currency);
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

    public static function multiplyByFloat(Money $money, float $multiplier): Money
    {
        return $money->multiply($multiplier);
    }

    public static function divideByFloat(Money $money, float $divisor): Money
    {
        return $money->nullable()->divide($divisor) ?? $money->divide($divisor);
    }

    public static function isRatioOfFloats(Money $money, Money $total, float $numerator, float $denominator): bool
    {
        return $money->nullable()->isRatioOf($total, $numerator, $denominator) ?? $money->isRatioOf($total, $numerator, $denominator);
    }

    /**
     * @param list<float> $ratios
     * @return non-empty-list<Money>
     */
    public static function allocateByFloats(Money $money, array $ratios): array
    {
        return $money->nullable()->allocate(...$ratios) ?? $money->allocate(...$ratios);
    }
}
