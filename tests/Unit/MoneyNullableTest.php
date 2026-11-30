<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\NullableMoney;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyNullableTest extends TestCase
{
    public function testReturnsNullWhenTheResultIsUndefinedBecauseOfDivisionByZero(): void
    {
        $money = Money::USD('10');

        $this->assertNull($money->nullable()->ratioOf(Money::USD('0')));
        $this->assertNull($money->nullable()->divide(0));
        $this->assertNull($money->nullable()->divide('0.000000000000001'));
        $this->assertNull($money->nullable()->mod(Money::USD('0')));
        $this->assertNull($money->nullable()->allocate());
        $this->assertNull($money->nullable()->allocate(0, 0));
        $this->assertNull($money->nullable()->allocate('0.0', '0'));
        $this->assertNull($money->nullable()->allocateTo(0));
    }

    public function testReturnsTheResultOfTheOperationWhenItIsDefined(): void
    {
        $money = Money::USD('5.50');

        $this->assertSame('0.55000000000000', $money->nullable()->ratioOf(Money::USD('10')));
        $this->assertSame('2.75', $money->nullable()->divide(2)?->getDecimal());
        $this->assertSame('1.50', $money->nullable()->mod(Money::USD('2'))?->getDecimal());
        $this->assertSame(['2.75', '0.00', '2.75'], self::decimals($money->nullable()->allocate(1, 0, 1) ?? []));
        $this->assertSame(['2.75', '2.75'], self::decimals($money->nullable()->allocateTo(2) ?? []));
    }

    public function testForwardsTheRoundModeOfDivide(): void
    {
        $money = Money::USD('0.05');

        $this->assertSame('0.03', $money->nullable()->divide(2)?->getDecimal());
        $this->assertSame('0.02', $money->nullable()->divide(2, RoundMode::HalfEven)?->getDecimal());
        $this->assertSame('-0.03', $money->negative()->nullable()->divide(2, RoundMode::Down)?->getDecimal());
        $this->assertNull($money->nullable()->divide(0, RoundMode::Up));
    }

    #[TestWith([\RoundingMode::PositiveInfinity, RoundMode::Up])]
    #[TestWith([\RoundingMode::NegativeInfinity, RoundMode::Down])]
    #[TestWith([\RoundingMode::TowardsZero, RoundMode::TowardsZero])]
    #[TestWith([\RoundingMode::AwayFromZero, RoundMode::AwayFromZero])]
    #[TestWith([\RoundingMode::HalfAwayFromZero, RoundMode::HalfUp])]
    #[TestWith([\RoundingMode::HalfTowardsZero, RoundMode::HalfDown])]
    #[TestWith([\RoundingMode::HalfEven, RoundMode::HalfEven])]
    #[TestWith([\RoundingMode::HalfOdd, RoundMode::HalfOdd])]
    public function testForwardsTheNativeRoundingModeOfDivide(\RoundingMode $native, RoundMode $mode): void
    {
        foreach (['0.05', '-0.05', '0.07', '-0.07', '0.01', '-0.01'] as $amount) {
            foreach ([2, 3] as $divisor) {
                $this->assertSame(
                    Money::USD($amount)->nullable()->divide($divisor, $mode)?->getDecimal(),
                    Money::USD($amount)->nullable()->divide($divisor, $native)?->getDecimal(),
                    "{$amount} / {$divisor}",
                );
            }
        }
        $this->assertNull(Money::USD('0.05')->nullable()->divide(0, $native));
    }

    /**
     * @return iterable<string, array{\Closure(NullableMoney<TestExampleMoney>): mixed}>
     */
    public static function dataReturnsMoneyOfTheSameClassAsTheOriginalProvider(): iterable
    {
        yield 'divide' => [static fn (NullableMoney $money) => $money->divide(2)];
        yield 'mod' => [static fn (NullableMoney $money) => $money->mod(Money::USD('3'))];
        yield 'allocate' => [static fn (NullableMoney $money) => $money->allocate(1, 2)];
        yield 'allocateTo' => [static fn (NullableMoney $money) => $money->allocateTo(3)];
    }

    /**
     * @param \Closure(NullableMoney<TestExampleMoney>): mixed $operation
     */
    #[DataProvider('dataReturnsMoneyOfTheSameClassAsTheOriginalProvider')]
    public function testReturnsMoneyOfTheSameClassAsTheOriginal(\Closure $operation): void
    {
        $result = $operation(TestExampleMoney::USD('10')->nullable());

        $parts = is_array($result) ? $result : [$result];
        $this->assertNotEmpty($parts);
        $this->assertContainsOnlyInstancesOf(TestExampleMoney::class, $parts);
    }

    #[TestWith(['ratioOf'])]
    #[TestWith(['mod'])]
    public function testStillThrowsOnACurrencyMismatch(string $method): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);

        // a zero amount in another currency also checks that the currency is checked before the zero
        Money::USD('10')->nullable()->{$method}(Money::EUR('0'));
    }

    public function testStillThrowsOnARatioNotInDecimalNotation(): void
    {
        $this->expectException(InvalidNumberException::class);

        Money::USD('10')->nullable()->allocate('1e2');
    }

    public function testStillThrowsOnADivisorNotInDecimalNotation(): void
    {
        $this->expectException(InvalidNumberException::class);

        Money::USD('10')->nullable()->divide('0e0');
    }

    public function testStillThrowsOnANegativeRatio(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -1 given.');

        Money::USD('10')->nullable()->allocate(1, -1);
    }

    public function testStillThrowsOnANegativeNumberOfParts(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Number of parts must be zero or positive, -1 given.');

        Money::USD('10')->nullable()->allocateTo(-1);
    }

    public function testCannotBeInstantiatedDirectly(): void
    {
        $class = new \ReflectionClass(NullableMoney::class);

        $this->assertTrue($class->getConstructor()?->isPrivate());
        $this->assertTrue($class->isFinal());
    }
}
