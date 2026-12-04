<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney;

use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Contracts\Multiplier;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;

/**
 * Proxy returned by Money::nullable(). It forwards the dividing operations to the wrapped money
 * and returns null instead of throwing when the result is undefined because of division by zero
 * (any ZeroDivisorException). Other errors, e.g. a currency mismatch or a negative ratio, still throw.
 *
 * Only the dividing operations are available, new dividing operations are added here.
 *
 * @template-covariant TMoney of MoneyContract the class of the wrapped money, also returned by the operations
 */
final class NullableMoney
{
    /**
     * @param TMoney $money
     */
    private function __construct(
        private readonly MoneyContract $money,
    ) {
    }

    /**
     * @internal use Money::nullable()
     *
     * @template T of MoneyContract
     * @param T $money
     * @return self<T>
     */
    public static function of(MoneyContract $money): self
    {
        return new self($money);
    }

    /**
     * @return numeric-string|null null when the given amount is zero
     *
     * @throws MoneyMismatchCurrencyException
     */
    public function ratioOf(MoneyContract $money): ?string
    {
        return self::nullOnZeroDivisor(fn (): string => $this->money->ratioOf($money));
    }

    /**
     * @param int|float|numeric-string $numerator
     * @param int|float|numeric-string $denominator
     * @return bool|null null when the given amount or the denominator is zero
     *
     * @throws InvalidNumberException when the numerator or the denominator is not in decimal notation or is a float NAN or INF
     * @throws MoneyMismatchCurrencyException
     */
    public function isRatioOf(MoneyContract $total, int|float|string $numerator, int|float|string $denominator): ?bool
    {
        return self::nullOnZeroDivisor(fn (): bool => $this->money->isRatioOf($total, $numerator, $denominator));
    }

    /**
     * @param int|float|numeric-string|Multiplier $divisor
     * @return TMoney|null null when the divisor is zero
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation or a float divisor is NAN or INF
     */
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function divide(int|float|string|Multiplier $divisor, RoundMode $mode = RoundMode::HalfUp): ?MoneyContract
    {
        return self::nullOnZeroDivisor(fn (): MoneyContract => $this->money->divide($divisor, $mode));
    }

    /**
     * @return TMoney|null null when the divisor is zero
     *
     * @throws MoneyMismatchCurrencyException
     */
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function mod(MoneyContract $divisor): ?MoneyContract
    {
        return self::nullOnZeroDivisor(fn (): MoneyContract => $this->money->mod($divisor));
    }

    /**
     * @param int<0, max>|float|numeric-string ...$ratios
     * @return non-empty-list<TMoney>|null null when no ratios are given or all ratios are zero
     *
     * @throws InvalidNumberException when a ratio is not in decimal notation or a float ratio is NAN or INF
     * @throws MoneyAllocationException when a ratio is negative or the bound allocator returns invalid parts
     */
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function allocate(int|float|string ...$ratios): ?array
    {
        return self::nullOnZeroDivisor(fn (): array => $this->money->allocate(...$ratios));
    }

    /**
     * @param int<0, max> $n
     * @return non-empty-list<TMoney>|null null when the number of parts is zero
     *
     * @throws MoneyAllocationException when the number of parts is negative or the bound allocator returns invalid parts
     */
    #[\NoDiscard('money is immutable, the operation returns the result')]
    public function allocateTo(int $n): ?array
    {
        // the contract accepts only a positive number of parts, zero parts is the undefined result here
        return $n === 0 ? null : $this->money->allocateTo($n);
    }

    /**
     * @template T
     * @param \Closure(): T $operation
     * @return T|null
     */
    private static function nullOnZeroDivisor(\Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (ZeroDivisorException) {
            return null;
        }
    }
}
