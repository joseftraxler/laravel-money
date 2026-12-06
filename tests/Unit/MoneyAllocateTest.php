<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Allocators\Allocator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Facades\Allocator as AllocatorFacade;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Stubs\FakeAllocator;
use Tests\TestCase;

final class MoneyAllocateTest extends TestCase
{
    private Contracts\Allocator $allocator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allocator = AllocatorFacade::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        AllocatorFacade::swap($this->allocator);
        parent::tearDown();
    }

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
        // scaled to integers by 10^19 beyond the int range, the second ratio is greater only beyond the float precision
        $this->assertSame(['0.00', '0.01'], self::decimals(Money::USD('0.01')->allocate('1', '1.0000000000000000001')));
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

        $_ = Money::USD('10')->allocate(1, -0.5);
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith([' 1'], 'leading whitespace')]
    #[TestWith(["1\n"], 'trailing newline')]
    #[TestWith([''], 'empty string')]
    public function testThrowsExceptionForARatioNotInDecimalNotation(string $ratio): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Ratio must be an integer or a number in decimal notation, \"{$ratio}\" given.");

        $_ = Money::USD('10')->allocate(1, $ratio);
    }

    public function testThrowsExceptionForANegativeDecimalRatio(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Ratios must be zero or positive, -0.5 given.');

        $_ = Money::USD('10')->allocate('1', '-0.5');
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
        $this->assertSame(
            ['-666666666666666666.67', '-333333333333333333.34'],
            self::decimals(Money::USD('-1000000000000000000.01')->allocate(2, 1)),
        );
    }

    public function testGivesTheLeftoverCentsByFractionsBeyondTheIntRange(): void
    {
        // the fractions differ by one, but they are equal as floats
        $this->assertSame(
            ['0.01', '0.00'],
            self::decimals(Money::USD('0.01')->allocate('10000000000000000000', '9999999999999999999')),
        );
        $this->assertSame(
            ['0.00', '0.01'],
            self::decimals(Money::USD('0.01')->allocate('9999999999999999999', '10000000000000000000')),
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

        $_ = Money::USD($amount)->allocate(...$ratios);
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

        $_ = Money::USD('10')->allocate(...$ratios);
    }

    public function testThrowsExceptionWhenCalledWithoutRatios(): void
    {
        $this->expectException(NoRatiosException::class);
        $this->expectExceptionMessage('Cannot allocate money without any ratios.');

        $_ = Money::USD('10')->allocate(...[]);
    }

    public function testThrowsExceptionForZeroParts(): void
    {
        $this->expectException(ZeroPartsException::class);
        $this->expectExceptionMessage('Cannot allocate money into zero parts.');

        $_ = Money::USD('10')->allocateTo(0);
    }

    #[TestWith([-1])]
    #[TestWith([PHP_INT_MIN])]
    public function testThrowsExceptionForANegativeNumberOfParts(int $n): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage("Number of parts must be zero or positive, {$n} given.");

        $_ = Money::USD('10')->allocateTo($n);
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

    public function testUsesTheDefaultAllocatorByDefault(): void
    {
        $this->assertInstanceOf(Allocator::class, $this->allocator);
    }

    public function testAllocatesByTheAllocatorBoundByTheApplication(): void
    {
        $allocator = new FakeAllocator(['10', '0', '-3']);
        $this->bindAllocator($allocator);

        $this->assertSame(['0.10', '0.00', '-0.03'], self::decimals(Money::USD('0.07')->allocate(1, '0.5', 12.345)));
        $this->assertSame(['0.10', '0.00', '-0.03'], self::decimals(Money::USD('0.07')->allocateTo(3)));
        // the allocator gets the validated ratios as numeric-strings, allocateTo() n equal ratios
        $this->assertSame([['7', ['1', '0.5', '12.345']], ['7', ['1', '1', '1']]], $allocator->calls);
    }

    public function testGivesTheBoundAllocatorTheRatiosUnpackedWithStringKeysAsAList(): void
    {
        $allocator = new FakeAllocator(['3', '7']);
        $this->bindAllocator($allocator);
        $ratios = ['alice' => 1, 'bob' => 2];

        $this->assertSame(['0.03', '0.07'], self::decimals(Money::USD('0.10')->allocate(...$ratios)));
        $this->assertSame([['10', ['1', '2']]], $allocator->calls);
    }

    public function testAllocatesByASubclassOfTheDefaultAllocatorBoundByTheApplication(): void
    {
        // the leftover to the last parts
        $this->bindAllocator(new class () extends Allocator {
            public function allocate(string $cents, array $ratios): array
            {
                return array_reverse(parent::allocate($cents, array_reverse($ratios)));
            }
        });

        $this->assertSame(['33.33', '33.33', '33.34'], self::decimals(Money::EUR('100.00')->allocateTo(3)));
        $this->assertSame(['0.03', '0.07'], self::decimals(Money::EUR('0.10')->allocate(1, 2)));
        $this->assertSame(['0.01', '0.02', '0.02'], self::decimals(Money::EUR('0.05')->allocate(1, 1, 1)));
    }

    public function testAllocatesByTheFacade(): void
    {
        $this->assertSame(['2', '2', '1'], AllocatorFacade::allocate('5', ['1', '1', '1']));
        $this->assertSame(['-2', '-2', '-1'], AllocatorFacade::allocate('-5', ['1', '1', '1']));
        $this->assertSame(['150', '25'], AllocatorFacade::allocate('175', ['1.5', '0.25']));
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataDoesNotCallTheAllocatorForInvalidRatiosProvider(): iterable
    {
        yield 'no ratios' => [static fn () => Money::USD('10')->allocate()];
        yield 'zero ratios' => [static fn () => Money::USD('10')->allocate(0, 0)];
        yield 'negative ratio' => [static fn () => Money::USD('10')->allocate(1, -1)];
        yield 'ratio not in decimal notation' => [static fn () => Money::USD('10')->allocate(1, '1e2')];
        yield 'float ratio NAN' => [static fn () => Money::USD('10')->allocate(1, NAN)];
        yield 'zero parts' => [static fn () => Money::USD('10')->allocateTo(0)];
        yield 'negative number of parts' => [static fn () => Money::USD('10')->allocateTo(-1)];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataDoesNotCallTheAllocatorForInvalidRatiosProvider')]
    public function testDoesNotCallTheAllocatorForInvalidRatios(\Closure $operation): void
    {
        $allocator = new FakeAllocator(['1000']);
        $this->bindAllocator($allocator);

        $this->assertInstanceOf(\InvalidArgumentException::class, self::catchException($operation));
        $this->assertSame([], $allocator->calls);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function dataThrowsExceptionForAnInvalidResultOfTheBoundAllocatorProvider(): iterable
    {
        $notIntegerCents = 'Allocated parts must be cents in a numeric-string without a decimal point, %s given.';
        yield 'decimal cents' => [['33.5', '33.5', '33'], sprintf($notIntegerCents, '"33.5"')];
        yield 'cents with a zero fraction' => [['34.00', '33', '33'], sprintf($notIntegerCents, '"34.00"')];
        yield 'not numeric' => [['34', 'abc', '33'], sprintf($notIntegerCents, '"abc"')];
        yield 'exponent' => [['1e2', '0', '0'], sprintf($notIntegerCents, '"1e2"')];
        yield 'integer' => [[34, '33', '33'], sprintf($notIntegerCents, '34')];
        yield 'null' => [['100', null, '0'], sprintf($notIntegerCents, 'null')];
        yield 'fewer parts' => [['50', '50'], 'Allocated parts must be as many as the ratios (3), 2 given.'];
        yield 'more parts' => [['25', '25', '25', '25'], 'Allocated parts must be as many as the ratios (3), 4 given.'];
        yield 'no parts' => [[], 'Allocated parts must be as many as the ratios (3), 0 given.'];
        yield 'lost cent' => [['33', '33', '33'], 'Allocated parts must add up to the amount of 100 cents, 99 given.'];
        yield 'created cent' => [['34', '34', '33'], 'Allocated parts must add up to the amount of 100 cents, 101 given.'];
        yield 'not a list' => [[2 => '34', 1 => '33', 0 => '33'], 'Allocated parts must be a list in the order of the ratios, keys 2, 1, 0 given.'];
    }

    /**
     * @param array<mixed> $parts
     */
    #[DataProvider('dataThrowsExceptionForAnInvalidResultOfTheBoundAllocatorProvider')]
    public function testThrowsExceptionForAnInvalidResultOfTheBoundAllocator(array $parts, string $message): void
    {
        $this->bindAllocator(new FakeAllocator($parts));

        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage($message);

        $_ = Money::USD('1.00')->allocate(1, 1, 1);
    }

    public function testThrowsExceptionForAnInvalidResultOfTheBoundAllocatorInAllocateTo(): void
    {
        $this->bindAllocator(new FakeAllocator(['50', '49']));

        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Allocated parts must add up to the amount of 100 cents, 99 given.');

        $_ = Money::USD('1.00')->allocateTo(2);
    }

    public function testThrowsExceptionForAnInvalidResultOfTheBoundAllocatorThroughNullable(): void
    {
        $this->bindAllocator(new FakeAllocator(['50', '49']));

        $this->expectException(MoneyAllocationException::class);

        $_ = Money::USD('1.00')->nullable()->allocate(1, 1);
    }

    /**
     * Binds the allocator in the container as an application does before the first use of the facade.
     */
    private function bindAllocator(Contracts\Allocator $allocator): void
    {
        $this->app->instance(Contracts\Allocator::class, $allocator);
        AllocatorFacade::clearResolvedInstance(Contracts\Allocator::class);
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
