<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts\Multiplier;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Percent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyPercentTest extends TestCase
{
    /**
     * @param int|float|numeric-string $percent
     * @param numeric-string $multiplier
     */
    #[TestWith(['21', '0.21'])]
    #[TestWith(['121', '1.21'])]
    #[TestWith(['8.1', '0.081'], 'decimal places of the percentage and two more')]
    #[TestWith(['21.00', '0.2100'], 'trailing zeros')]
    #[TestWith(['.5', '0.005'], 'no integer part')]
    #[TestWith(['5.', '0.05'], 'no decimal places')]
    #[TestWith(['+21', '0.21'], 'plus sign')]
    #[TestWith(['-8.1', '-0.081'], 'negative')]
    #[TestWith(['0', '0.00'], 'zero')]
    #[TestWith(['0.0000000000001', '0.000000000000001'], 'beyond the scale of division')]
    #[TestWith(['12345678901234567890.5', '123456789012345678.905'], 'large')]
    #[TestWith([7, '0.07'], 'integer')]
    #[TestWith([-15, '-0.15'], 'negative integer')]
    #[TestWith([8.1, '0.081'], 'float')]
    #[TestWith([21.0, '0.21'], 'integral float')]
    #[TestWith([0.07, '0.0007'], 'float 0.07, which is 0.0700000000000000066… in binary')]
    #[TestWith([1e-7, '0.000000001'], 'float written with an exponent')]
    #[TestWith([-0.0, '0.00'], 'negative zero float')]
    public function testGivesTheExactMultiplier(int|float|string $percent, string $multiplier): void
    {
        $this->assertSame($multiplier, (new Percent($percent))->getMultiplier());
    }

    /**
     * @param int|float|numeric-string $percent
     * @param numeric-string $expected
     */
    #[TestWith(['21', '21'])]
    #[TestWith(['8.1', '8.1'])]
    #[TestWith(['21.00', '21.00'], 'trailing zeros')]
    #[TestWith(['.5', '0.5'], 'no integer part')]
    #[TestWith(['5.', '5'], 'no decimal places')]
    #[TestWith(['+21', '21'], 'plus sign')]
    #[TestWith(['-8.1', '-8.1'], 'negative')]
    #[TestWith(['-0.00', '0.00'], 'negative zero')]
    #[TestWith(['007.50', '7.50'], 'leading zeros')]
    #[TestWith([7, '7'], 'integer')]
    #[TestWith([-15, '-15'], 'negative integer')]
    #[TestWith([8.1, '8.1'], 'float')]
    #[TestWith([21.0, '21'], 'integral float')]
    #[TestWith([0.1 + 0.2, '0.3'], 'float with 15 significant digits')]
    #[TestWith([-0.0, '0'], 'negative zero float')]
    public function testGivesThePercentageInDecimalNotation(int|float|string $percent, string $expected): void
    {
        $this->assertSame($expected, (new Percent($percent))->getPercent());
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith(['21 %'], 'percent sign')]
    #[TestWith(['21,5'], 'decimal comma')]
    #[TestWith([' 21'], 'leading whitespace')]
    #[TestWith(["21\n"], 'trailing newline')]
    #[TestWith([''], 'empty string')]
    public function testThrowsExceptionForAPercentageNotInDecimalNotation(string $percent): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(
            sprintf('Percentage must be an integer or a number in decimal notation, "%s" given.', $percent),
        );

        new Percent($percent);
    }

    #[TestWith([NAN])]
    #[TestWith([INF])]
    #[TestWith([-INF])]
    public function testThrowsExceptionForAFloatPercentageThatIsNotFinite(float $percent): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessageMatches('/^Float must be a finite number, -?(NAN|INF) given\.\z/');

        new Percent($percent);
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $percent
     * @param numeric-string $expected
     */
    #[TestWith(['100.00', '21', '21.00'], 'VAT')]
    #[TestWith(['100.00', '121', '121.00'], 'price with VAT')]
    #[TestWith(['19.99', '21', '4.20'], 'rounded')]
    #[TestWith(['10.00', '0.5', '0.05'], 'below one percent')]
    #[TestWith(['10.00', '-15', '-1.50'], 'negative percentage')]
    #[TestWith(['-10.00', '15', '-1.50'], 'negative amount')]
    #[TestWith(['10.00', '0', '0.00'], 'zero percentage')]
    public function testMultipliesByAPercentage(string $amount, string $percent, string $expected): void
    {
        $this->assertSame($expected, Money::EUR($amount)->multiply(new Percent($percent))->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $percent
     * @param numeric-string $expected
     */
    #[TestWith(['121.00', '121', '100.00'], 'price without VAT')]
    #[TestWith(['100.00', '121', '82.64'], 'rounded')]
    #[TestWith(['1.00', '8.1', '12.35'], 'decimal percentage')]
    #[TestWith(['10.00', '-50', '-20.00'], 'negative percentage')]
    #[TestWith(['10.00', '0.000000000001', '1000000000000000.00'], 'smallest percentage within the scale of division')]
    public function testDividesByAPercentage(string $amount, string $percent, string $expected): void
    {
        $this->assertSame($expected, Money::EUR($amount)->divide(new Percent($percent))->getDecimal());
    }

    public function testRoundsTheExactResultOnlyOnce(): void
    {
        // 8.95 × 8.1 % is exactly 0.72495, rounding first 72.495 to 72.50 and then 0.725 would give 0.73
        $this->assertSame('0.72', Money::CHF('8.95')->multiply(new Percent('8.1'))->getDecimal());
        $this->assertSame('0.73', Money::CHF('8.95')->multiply('8.1')->divide(100)->getDecimal());
        $this->assertSame('0.72', Money::CHF('8.95')->multiply(new Percent(8.1))->getDecimal());
        $this->assertSame('8.28', Money::CHF('8.95')->divide(new Percent('108.1'))->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $expected
     */
    #[TestWith(['10.05', RoundMode::Up, '2.12'])]
    #[TestWith(['10.05', RoundMode::TowardsZero, '2.11'])]
    #[TestWith(['0.10', RoundMode::Up, '0.03'], 'up, 0.021')]
    #[TestWith(['0.50', RoundMode::HalfEven, '0.10'], 'half even, 0.105')]
    #[TestWith(['0.50', RoundMode::HalfUp, '0.11'], 'half up, 0.105')]
    public function testMultipliesByAPercentageWithTheGivenRoundMode(
        string $amount,
        RoundMode $mode,
        string $expected,
    ): void {
        $this->assertSame($expected, Money::EUR($amount)->multiply(new Percent('21'), $mode)->getDecimal());
    }

    /**
     * @param numeric-string $expected
     */
    #[TestWith([RoundMode::Up, '82.65'])]
    #[TestWith([RoundMode::Down, '82.64'])]
    #[TestWith([RoundMode::HalfUp, '82.64'])]
    public function testDividesByAPercentageWithTheGivenRoundMode(RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::EUR('100.00')->divide(new Percent('121'), $mode)->getDecimal());
    }

    public function testMultipliesAndDividesByAPercentageWithRoundingHalfUpByDefault(): void
    {
        $this->assertSame('0.03', Money::EUR('0.05')->multiply(new Percent('50'))->getDecimal());
        $this->assertSame('-0.03', Money::EUR('-0.05')->multiply(new Percent('50'))->getDecimal());
        $this->assertSame('0.03', Money::EUR('0.05')->divide(new Percent('200'))->getDecimal());
    }

    /**
     * @param int|float|numeric-string $percent
     */
    #[TestWith([0])]
    #[TestWith(['0'])]
    #[TestWith(['-0.00'])]
    #[TestWith([0.0])]
    #[TestWith(['0.0000000000001'], 'multiplier beyond the scale of division')]
    public function testThrowsExceptionWhenDividingByZeroPercent(int|float|string $percent): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide money by zero.');

        $_ = Money::EUR('10.00')->divide(new Percent($percent));
    }

    public function testMultipliesAndDividesByAnotherMultiplier(): void
    {
        $multiplier = self::multiplier('1.5');

        $this->assertSame('15.00', Money::EUR('10.00')->multiply($multiplier)->getDecimal());
        $this->assertSame('6.67', Money::EUR('10.00')->divide($multiplier)->getDecimal());
        $this->assertSame('6.66', Money::EUR('10.00')->divide($multiplier, RoundMode::Down)->getDecimal());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function dataThrowsExceptionForAMultiplierNotInDecimalNotationProvider(): iterable
    {
        yield 'multiply' => [
            static fn () => Money::EUR('10.00')->multiply(self::multiplier('1e2')),
            'Multiplier must be an integer or a number in decimal notation, "1e2" given.',
        ];
        yield 'divide' => [
            static fn () => Money::EUR('10.00')->divide(self::multiplier('1e2')),
            'Divisor must be an integer or a number in decimal notation, "1e2" given.',
        ];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataThrowsExceptionForAMultiplierNotInDecimalNotationProvider')]
    public function testThrowsExceptionForAMultiplierNotInDecimalNotation(\Closure $operation, string $message): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage($message);

        $operation();
    }

    private static function multiplier(string $multiplier): Multiplier
    {
        return new readonly class ($multiplier) implements Multiplier {
            public function __construct(
                private string $multiplier,
            ) {
            }

            public function getMultiplier(): string
            {
                /** @var numeric-string */
                return $this->multiplier;
            }
        };
    }
}
