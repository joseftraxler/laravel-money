<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\NullableMoney;
use JosefTraxler\LaravelMoney\Percent;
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
        $this->assertNull($money->nullable()->isRatioOf(Money::USD('0'), numerator: 1, denominator: 2));
        $this->assertNull($money->nullable()->isRatioOf(Money::USD('20'), numerator: 1, denominator: 0));
        $this->assertNull($money->nullable()->isRatioOf(Money::USD('20'), numerator: 1, denominator: '0.000'));
        $this->assertNull($money->nullable()->divide(0));
        $this->assertNull($money->nullable()->divide('0.000000000000001'));
        $this->assertNull($money->nullable()->divide(0.0));
        $this->assertNull($money->nullable()->divide(new Percent('0')));
        $this->assertNull($money->nullable()->isRatioOf(Money::USD('20'), numerator: 1.0, denominator: -0.0));
        $this->assertNull($money->nullable()->allocate(0.0, -0.0));
        $this->assertNull($money->nullable()->mod(Money::USD('0')));
        $this->assertNull($money->nullable()->allocate());
        $this->assertNull($money->nullable()->allocate(0, 0));
        $this->assertNull($money->nullable()->allocate('0.0', '0'));
        $this->assertNull($money->nullable()->allocateTo(0));
    }

    public function testReturnsTheResultOfTheOperationWhenItIsDefined(): void
    {
        $money = Money::USD('5.50');

        $this->assertSame('0.55', $money->nullable()->ratioOf(Money::USD('10')));
        $this->assertTrue($money->nullable()->isRatioOf(Money::USD('10'), '0.55', denominator: 1));
        $this->assertFalse($money->nullable()->isRatioOf(Money::USD('10'), numerator: 1, denominator: 2));
        $this->assertTrue($money->nullable()->isRatioOf(Money::USD('10'), 0.55, denominator: 1.0));
        $this->assertSame('2.75', $money->nullable()->divide(2)?->getDecimal());
        $this->assertSame('2.20', $money->nullable()->divide(2.5)?->getDecimal());
        $this->assertSame('5.00', $money->nullable()->divide(new Percent('110'))?->getDecimal());
        $this->assertSame('1.50', $money->nullable()->mod(Money::USD('2'))?->getDecimal());
        $this->assertSame(['2.75', '0.00', '2.75'], self::decimals($money->nullable()->allocate(1, 0, 1) ?? []));
        $this->assertSame(['1.38', '4.12'], self::decimals($money->nullable()->allocate(0.25, 0.75) ?? []));
        $this->assertSame(['2.75', '2.75'], self::decimals($money->nullable()->allocateTo(2) ?? []));
    }

    public function testForwardsTheRoundModeOfDivide(): void
    {
        $money = Money::USD('0.05');

        $this->assertSame('0.03', $money->nullable()->divide(2)?->getDecimal());
        $this->assertSame('0.02', $money->nullable()->divide(2, RoundMode::HalfEven)?->getDecimal());
        $this->assertSame('0.02', $money->nullable()->divide(new Percent('200'), RoundMode::HalfEven)?->getDecimal());
        $this->assertSame('-0.03', $money->negative()->nullable()->divide(2, RoundMode::Down)?->getDecimal());
        $this->assertNull($money->nullable()->divide(0, RoundMode::Up));
    }

    /**
     * @return iterable<string, array{\Closure(NullableMoney<TestExampleMoney>): mixed}>
     */
    public static function dataReturnsMoneyOfTheSameClassAsTheOriginalProvider(): iterable
    {
        yield 'divide' => [static fn (NullableMoney $money) => $money->divide(2)];
        yield 'divide by a float' => [static fn (NullableMoney $money) => $money->divide(2.5)];
        yield 'divide by a percentage' => [static fn (NullableMoney $money) => $money->divide(new Percent('121'))];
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
        $_ = Money::USD('10')->nullable()->{$method}(Money::EUR('0'));
    }

    public function testStillThrowsOnACurrencyMismatchOfIsRatioOf(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);

        // a zero amount and a zero denominator also check that the currency is checked before the zeros
        Money::USD('10')->nullable()->isRatioOf(Money::EUR('0'), numerator: 1, denominator: 0);
    }

    #[TestWith(['1e2', 1])]
    #[TestWith([1, '0e0'])]
    #[TestWith([NAN, 1])]
    #[TestWith([1, INF])]
    public function testStillThrowsOnANumeratorOrDenominatorNotInDecimalNotation(int|float|string $numerator, int|float|string $denominator): void
    {
        $this->expectException(InvalidNumberException::class);

        Money::USD('10')->nullable()->isRatioOf(Money::USD('0'), $numerator, $denominator);
    }

    #[TestWith(['1e2'])]
    #[TestWith([NAN])]
    public function testStillThrowsOnARatioNotInDecimalNotation(float|string $ratio): void
    {
        $this->expectException(InvalidNumberException::class);

        $_ = Money::USD('10')->nullable()->allocate($ratio);
    }

    #[TestWith(['0e0'])]
    #[TestWith([INF])]
    public function testStillThrowsOnADivisorNotInDecimalNotation(float|string $divisor): void
    {
        $this->expectException(InvalidNumberException::class);

        $_ = Money::USD('10')->nullable()->divide($divisor);
    }

    public function testStillThrowsOnANegativeRatio(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -1 given.');

        $_ = Money::USD('10')->nullable()->allocate(1, -1);
    }

    public function testStillThrowsOnANegativeNumberOfParts(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Number of parts must be zero or positive, -1 given.');

        $_ = Money::USD('10')->nullable()->allocateTo(-1);
    }

    public function testCannotBeInstantiatedDirectly(): void
    {
        $class = new \ReflectionClass(NullableMoney::class);

        $this->assertTrue($class->getConstructor()?->isPrivate());
        $this->assertTrue($class->isFinal());
    }
}
