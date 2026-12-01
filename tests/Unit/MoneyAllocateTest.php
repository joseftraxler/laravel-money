<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyAllocateTest extends TestCase
{
    public function testAllocatesMoneyByRatios(): void
    {
        $this->assertSame(['0.03', '0.07'], self::decimals(Money::USD('0.10')->allocate(1, 2)));
        $this->assertSame(['0.02', '0.03'], self::decimals(Money::USD('0.05')->allocate(3, 7)));
        $this->assertSame(['70.00', '30.00'], self::decimals(Money::USD('100')->allocate(70, 30)));
        $this->assertSame(['0.50', '0.25', '0.25'], self::decimals(Money::USD('1')->allocate(50, 25, 25)));
    }

    public function testAllocatesMoneyByDecimalRatios(): void
    {
        $this->assertSame(['0.03', '0.07'], self::decimals(Money::USD('0.10')->allocate('0.25', '0.75')));
        $this->assertSame(['50.00', '25.00', '25.00'], self::decimals(Money::USD('100')->allocate(1, '0.5', '0.50')));
        // e.g. cubic metres of water read from meters
        $this->assertSame(['61.73', '38.27'], self::decimals(Money::USD('100')->allocate('12.345', '7.655')));
        $this->assertSame(['0.25', '0.75'], self::decimals(Money::USD('1')->allocate('0.000000000000000001', '0.000000000000000003')));
        $this->assertSame(['0.25', '0.50', '0.25'], self::decimals(Money::USD('1')->allocate('.5', '1.', '+0.5')));
    }

    public function testAllocatesByDecimalRatiosAsByIntegerRatiosInTheSameProportion(): void
    {
        $this->assertSame(
            self::decimals(Money::USD('999.99')->allocate(1, 2, 7)),
            self::decimals(Money::USD('999.99')->allocate('0.1', '0.2', '0.7')),
        );
    }

    public function testAllocatesMoneyByFloatRatios(): void
    {
        // e.g. cubic metres of water read from meters through a float cast
        $this->assertSame(['61.73', '38.27'], self::decimals(Money::USD('100')->allocate(12.345, 7.655)));
        $this->assertSame(['50.00', '25.00', '25.00'], self::decimals(Money::USD('100')->allocate(1, 0.5, '0.5')));
        $this->assertSame(['0.25', '0.75'], self::decimals(Money::USD('1')->allocate(1e-18, 3e-18)));
        $this->assertSame(['0.50', '0.50'], self::decimals(Money::USD('1')->allocate(1.2345678901234567e14, 1.2345678901234567e14)));
        $this->assertSame(['0.00', '10.00'], self::decimals(Money::USD('10')->allocate(-0.0, 1.0)));
    }

    public function testAllocatesByFloatRatiosWithFifteenSignificantDigits(): void
    {
        // the shortest decimal of 0.1 + 0.2 is 0.30000000000000004, but it is the same ratio as 0.3,
        // so it does not get the leftover cent before 0.3
        $this->assertSame(['0.01', '0.00'], self::decimals(Money::USD('0.01')->allocate(0.3, 0.1 + 0.2)));
        $this->assertSame(['0.00', '0.01'], self::decimals(Money::USD('0.01')->allocate(0.3, 0.30000000000001)));
        $this->assertSame(
            self::decimals(Money::USD('999.99')->allocate(1, 2, 7)),
            self::decimals(Money::USD('999.99')->allocate(0.1, 0.2, 0.7)),
        );
    }

    public function testThrowsExceptionForANegativeFloatRatio(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -0.5 given.');

        Money::USD('10')->allocate(1, -0.5);
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith([' 1'], 'leading whitespace')]
    #[TestWith(["1\n"], 'trailing newline')]
    #[TestWith([''], 'empty string')]
    public function testThrowsExceptionForARatioNotInDecimalNotation(string $ratio): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Ratio must be an integer or a number in decimal notation, \"{$ratio}\" given.");

        Money::USD('10')->allocate(1, $ratio);
    }

    public function testThrowsExceptionForANegativeDecimalRatio(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -0.5 given.');

        Money::USD('10')->allocate('1', '-0.5');
    }

    public function testTreatsANegativeZeroRatioAsZero(): void
    {
        $this->assertSame(['0.00', '10.00'], self::decimals(Money::USD('10')->allocate('-0.0', 1)));
    }

    public function testAllocatesMoneyByVeryLargeRatios(): void
    {
        $this->assertSame(['0.50', '0.50'], self::decimals(Money::USD('1')->allocate(PHP_INT_MAX, PHP_INT_MAX)));
        $this->assertSame(['1.00', '0.00'], self::decimals(Money::USD('1')->allocate(PHP_INT_MAX, 1)));
    }

    public function testAllocatesAmountsBeyondTheIntRange(): void
    {
        $this->assertSame(
            ['666666666666666666.67', '333333333333333333.34'],
            self::decimals(Money::USD('1000000000000000000.01')->allocate(2, 1)),
        );
    }

    public function testAllocatesMoneyIntoEqualParts(): void
    {
        $this->assertSame(['0.02', '0.02', '0.01'], self::decimals(Money::USD('0.05')->allocateTo(3)));
        $this->assertSame(['2.50', '2.50', '2.50', '2.50'], self::decimals(Money::USD('10')->allocateTo(4)));
        $this->assertSame(['0.05'], self::decimals(Money::USD('0.05')->allocateTo(1)));
        $this->assertSame(['34', '33', '33'], self::decimals(Money::JPY('100')->allocateTo(3)));
    }

    public function testAllocatesNegativeAmountsSymmetricallyToPositiveOnes(): void
    {
        $this->assertSame(['-0.02', '-0.02', '-0.01'], self::decimals(Money::USD('-0.05')->allocateTo(3)));
        $this->assertSame(['-0.03', '-0.07'], self::decimals(Money::USD('-0.10')->allocate(1, 2)));
    }

    public function testAllocatesZeroAmountIntoZeroParts(): void
    {
        $this->assertSame(['0.00', '0.00', '0.00'], self::decimals(Money::USD('0')->allocateTo(3)));
        $this->assertSame(['0.00', '0.00'], self::decimals(Money::USD('0')->allocate(1, 2)));
    }

    /**
     * @param numeric-string $amount
     * @param non-empty-list<int<0, max>> $ratios
     */
    #[TestWith(['0.05', [1, 1, 1]])]
    #[TestWith(['0.01', [1, 1, 1, 1]])]
    #[TestWith(['100.00', [1, 1, 1]])]
    #[TestWith(['-0.05', [1, 1, 1]])]
    #[TestWith(['-100.01', [3, 5, 7]])]
    #[TestWith(['999.99', [1, 2, 7]])]
    #[TestWith(['0', [1, 2, 3]])]
    #[TestWith(['12345678901234567890.99', [1, 3, 9, 27]])]
    public function testAllocatesPartsThatAddUpExactlyToTheOriginalAmount(string $amount, array $ratios): void
    {
        $money = Money::USD($amount);

        $this->assertSame($money->getDecimal(), self::sum($money, $money->allocate(...$ratios)));
        $this->assertSame($money->getDecimal(), self::sum($money, $money->allocateTo(count($ratios))));
    }

    public function testKeepsTheCurrencyOfTheOriginalAmount(): void
    {
        $parts = [...Money::EUR('10')->allocate(1, 2), ...Money::EUR('10')->allocateTo(3)];

        $this->assertContainsOnlyInstancesOf(Money::class, $parts);
        foreach ($parts as $part) {
            $this->assertSame('EUR', $part->getCurrency()->getCode());
        }
    }

    public function testReturnsThePartsInTheOrderOfTheRatios(): void
    {
        [$first, $second] = Money::USD('0.10')->allocate(1, 2);

        $this->assertSame('0.03', $first->getDecimal());
        $this->assertSame('0.07', $second->getDecimal());
        $this->assertSame(['0.03', '0.07'], self::decimals(Money::USD('0.10')->allocate(...[1, 2])));
    }

    public function testAllowsToKeepTheKeysOfTheRatiosByCombiningThemWithTheResult(): void
    {
        // the example from docs/arithmetic.md: string keys are unpacked as named arguments into the variadic parameter
        $ratios = ['alice' => 1, 'bob' => 2];
        $parts = array_combine(array_keys($ratios), Money::USD('0.10')->allocate(...$ratios));

        $this->assertSame(['alice' => '0.03', 'bob' => '0.07'], self::decimals($parts));
    }

    public function testGivesAZeroPartForAZeroRatio(): void
    {
        $this->assertSame(['0.03', '0.00', '0.02'], self::decimals(Money::USD('0.05')->allocate(1, 0, 1)));
        $this->assertSame(['0.00', '-0.05'], self::decimals(Money::USD('-0.05')->allocate(0, 1)));
    }

    /**
     * @param int<0, max> $ratio
     */
    #[TestWith([1])]
    #[TestWith([7])]
    #[TestWith([PHP_INT_MAX])]
    public function testGivesTheWholeAmountToASingleRatio(int $ratio): void
    {
        $this->assertSame(['-12.34'], self::decimals(Money::USD('-12.34')->allocate($ratio)));
    }

    /**
     * @param numeric-string $amount
     * @param list<int<0, max>> $ratios
     */
    #[TestWith(['10', [0]], 'single zero ratio')]
    #[TestWith(['10', [0, 0, 0]], 'several zero ratios')]
    #[TestWith(['-10', [0, 0]], 'negative amount')]
    #[TestWith(['0', [0, 0]], 'zero amount')]
    public function testThrowsExceptionWhenAllRatiosAreZero(string $amount, array $ratios): void
    {
        $this->expectException(ZeroRatiosSumException::class);
        $this->expectExceptionMessage('Cannot allocate money when all ratios are zero.');

        Money::USD($amount)->allocate(...$ratios);
    }

    /**
     * @param list<int> $ratios
     */
    #[TestWith([[-1]], 'single negative ratio')]
    #[TestWith([[1, -1, 2]], 'negative ratio among others')]
    public function testThrowsExceptionForANegativeRatio(array $ratios): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -1 given.');

        Money::USD('10')->allocate(...$ratios);
    }

    public function testThrowsExceptionWhenCalledWithoutRatios(): void
    {
        $this->expectException(NoRatiosException::class);
        $this->expectExceptionMessage('Cannot allocate money without any ratios.');

        Money::USD('10')->allocate(...[]);
    }

    public function testThrowsExceptionForZeroParts(): void
    {
        $this->expectException(ZeroPartsException::class);
        $this->expectExceptionMessage('Cannot allocate money into zero parts.');

        Money::USD('10')->allocateTo(0);
    }

    #[TestWith([-1])]
    #[TestWith([PHP_INT_MIN])]
    public function testThrowsExceptionForANegativeNumberOfParts(int $n): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage("Number of parts must be zero or positive, {$n} given.");

        Money::USD('10')->allocateTo($n);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataThrowsExceptionsCatchableAsZeroDivisorAndAllocationExceptionProvider(): iterable
    {
        yield 'no ratios' => [static fn () => Money::USD('10')->allocate()];
        yield 'zero ratios' => [static fn () => Money::USD('10')->allocate(0, 0)];
        yield 'zero decimal ratios' => [static fn () => Money::USD('10')->allocate('0.00', '0')];
        yield 'zero parts' => [static fn () => Money::USD('10')->allocateTo(0)];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataThrowsExceptionsCatchableAsZeroDivisorAndAllocationExceptionProvider')]
    public function testThrowsExceptionsCatchableAsZeroDivisorAndAllocationException(\Closure $operation): void
    {
        $exception = self::catchException($operation);

        $this->assertInstanceOf(ZeroDivisorException::class, $exception);
        $this->assertInstanceOf(MoneyAllocationException::class, $exception);
        $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataDoesNotTreatMisuseOfAllocationAsZeroDivisorProvider(): iterable
    {
        yield 'negative ratio' => [static fn () => Money::USD('10')->allocate(1, -1)];
        yield 'negative number of parts' => [static fn () => Money::USD('10')->allocateTo(-1)];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataDoesNotTreatMisuseOfAllocationAsZeroDivisorProvider')]
    public function testDoesNotTreatMisuseOfAllocationAsZeroDivisor(\Closure $operation): void
    {
        $exception = self::catchException($operation);

        $this->assertInstanceOf(MoneyAllocationException::class, $exception);
        $this->assertNotInstanceOf(ZeroDivisorException::class, $exception);
    }

    /**
     * @param array<array-key, MoneyContract> $parts
     */
    private static function sum(MoneyContract $original, array $parts): string
    {
        return Money::fromCents('0', $original->getCurrency())->add(...array_values($parts))->getDecimal();
    }

    /**
     * @param \Closure(): mixed $operation
     */
    private static function catchException(\Closure $operation): \Throwable
    {
        try {
            $operation();
        } catch (\Throwable $e) {
            return $e;
        }
        self::fail('No exception was thrown.');
    }
}
