<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyRoundTest extends TestCase
{
    public function testRoundsHalfUpToTheMajorUnitByDefault(): void
    {
        $this->assertSame('3.00', Money::USD('2.50')->round()->getDecimal());
        $this->assertSame('2.00', Money::USD('2.49')->round()->getDecimal());
        $this->assertSame('-3.00', Money::USD('-2.50')->round()->getDecimal());
    }

    /**
     * @return iterable<string, array{numeric-string, RoundMode, numeric-string}>
     */
    public static function dataRoundsByTheGivenModeProvider(): iterable
    {
        yield 'up, half' => ['2.50', RoundMode::Up, '3.00'];
        yield 'up, below half' => ['2.40', RoundMode::Up, '3.00'];
        yield 'up, negative' => ['-2.50', RoundMode::Up, '-2.00'];
        yield 'down, half' => ['2.50', RoundMode::Down, '2.00'];
        yield 'down, above half' => ['2.60', RoundMode::Down, '2.00'];
        yield 'down, negative' => ['-2.50', RoundMode::Down, '-3.00'];
        yield 'half up, half' => ['2.50', RoundMode::HalfUp, '3.00'];
        yield 'half up, below half' => ['2.49', RoundMode::HalfUp, '2.00'];
        yield 'half up, negative' => ['-2.50', RoundMode::HalfUp, '-3.00'];
        yield 'half down, half' => ['2.50', RoundMode::HalfDown, '2.00'];
        yield 'half down, above half' => ['2.51', RoundMode::HalfDown, '3.00'];
        yield 'half down, negative' => ['-2.50', RoundMode::HalfDown, '-2.00'];
        yield 'half even, half to even below' => ['2.50', RoundMode::HalfEven, '2.00'];
        yield 'half even, half to even above' => ['3.50', RoundMode::HalfEven, '4.00'];
        yield 'half even, above half' => ['2.51', RoundMode::HalfEven, '3.00'];
        yield 'half even, negative' => ['-2.50', RoundMode::HalfEven, '-2.00'];
        yield 'half even, negative half to even above' => ['-3.50', RoundMode::HalfEven, '-4.00'];
        yield 'towards zero, half' => ['2.50', RoundMode::TowardsZero, '2.00'];
        yield 'towards zero, above half' => ['2.99', RoundMode::TowardsZero, '2.00'];
        yield 'towards zero, negative' => ['-2.99', RoundMode::TowardsZero, '-2.00'];
        yield 'away from zero, half' => ['2.50', RoundMode::AwayFromZero, '3.00'];
        yield 'away from zero, below half' => ['2.01', RoundMode::AwayFromZero, '3.00'];
        yield 'away from zero, negative' => ['-2.01', RoundMode::AwayFromZero, '-3.00'];
        yield 'half odd, half to odd above' => ['2.50', RoundMode::HalfOdd, '3.00'];
        yield 'half odd, half to odd below' => ['3.50', RoundMode::HalfOdd, '3.00'];
        yield 'half odd, below half' => ['2.49', RoundMode::HalfOdd, '2.00'];
        yield 'half odd, above half' => ['3.51', RoundMode::HalfOdd, '4.00'];
        yield 'half odd, negative half to odd above' => ['-2.50', RoundMode::HalfOdd, '-3.00'];
        yield 'half odd, negative half to odd below' => ['-3.50', RoundMode::HalfOdd, '-3.00'];
        yield 'exact amount' => ['2.00', RoundMode::Up, '2.00'];
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $expected
     */
    #[DataProvider('dataRoundsByTheGivenModeProvider')]
    public function testRoundsByTheGivenMode(string $amount, RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->round($mode)->getDecimal());
    }

    #[TestWith([\RoundingMode::PositiveInfinity, RoundMode::Up])]
    #[TestWith([\RoundingMode::NegativeInfinity, RoundMode::Down])]
    #[TestWith([\RoundingMode::TowardsZero, RoundMode::TowardsZero])]
    #[TestWith([\RoundingMode::AwayFromZero, RoundMode::AwayFromZero])]
    #[TestWith([\RoundingMode::HalfAwayFromZero, RoundMode::HalfUp])]
    #[TestWith([\RoundingMode::HalfTowardsZero, RoundMode::HalfDown])]
    #[TestWith([\RoundingMode::HalfEven, RoundMode::HalfEven])]
    #[TestWith([\RoundingMode::HalfOdd, RoundMode::HalfOdd])]
    public function testRoundsByTheNativeRoundingModeLikeByTheEquivalentMode(\RoundingMode $native, RoundMode $mode): void
    {
        foreach (['2.50', '-2.50', '3.50', '-3.50', '2.49', '-2.51', '2.00', '0.05', '-0.05'] as $amount) {
            foreach ([RoundUnit::Cent, RoundUnit::TenCents, RoundUnit::MajorUnit, RoundUnit::Ten] as $unit) {
                $this->assertSame(
                    Money::USD($amount)->round($mode, $unit)->getDecimal(),
                    Money::USD($amount)->round($native, $unit)->getDecimal(),
                    "{$amount} to {$unit->name}",
                );
            }
        }
        $this->assertSame(Money::USD('2.50')->round($mode)->getDecimal(), Money::USD('2.50')->round($native)->getDecimal());
    }

    /**
     * @return iterable<string, array{RoundUnit, numeric-string}>
     */
    public static function dataRoundsToTheGivenUnitProvider(): iterable
    {
        yield 'cent' => [RoundUnit::Cent, '1555555555555.55'];
        yield 'ten cents' => [RoundUnit::TenCents, '1555555555555.60'];
        yield 'hundred cents' => [RoundUnit::HundredCents, '1555555555556.00'];
        yield 'thousand cents' => [RoundUnit::ThousandCents, '1555555555560.00'];
        yield 'ten thousand cents' => [RoundUnit::TenThousandCents, '1555555555600.00'];
        yield 'major unit' => [RoundUnit::MajorUnit, '1555555555556.00'];
        yield 'ten' => [RoundUnit::Ten, '1555555555560.00'];
        yield 'hundred' => [RoundUnit::Hundred, '1555555555600.00'];
        yield 'thousand' => [RoundUnit::Thousand, '1555555556000.00'];
        yield 'ten thousand' => [RoundUnit::TenThousand, '1555555560000.00'];
        yield 'hundred thousand' => [RoundUnit::HundredThousand, '1555555600000.00'];
        yield 'million' => [RoundUnit::Million, '1555556000000.00'];
        yield 'ten million' => [RoundUnit::TenMillion, '1555560000000.00'];
        yield 'hundred million' => [RoundUnit::HundredMillion, '1555600000000.00'];
        yield 'billion' => [RoundUnit::Billion, '1556000000000.00'];
        yield 'ten billion' => [RoundUnit::TenBillion, '1560000000000.00'];
        yield 'hundred billion' => [RoundUnit::HundredBillion, '1600000000000.00'];
        yield 'trillion' => [RoundUnit::Trillion, '2000000000000.00'];
    }

    /**
     * @param numeric-string $expected
     */
    #[DataProvider('dataRoundsToTheGivenUnitProvider')]
    public function testRoundsToTheGivenUnit(RoundUnit $unit, string $expected): void
    {
        $this->assertSame($expected, Money::USD('1555555555555.55')->round(RoundMode::HalfUp, $unit)->getDecimal());
    }

    /**
     * @return iterable<string, array{numeric-string, RoundMode, RoundUnit, numeric-string}>
     */
    public static function dataRoundsAmountsSmallerThanTheUnitProvider(): iterable
    {
        yield 'up' => ['0.05', RoundMode::Up, RoundUnit::MajorUnit, '1.00'];
        yield 'up, negative' => ['-0.05', RoundMode::Up, RoundUnit::MajorUnit, '0.00'];
        yield 'down' => ['0.05', RoundMode::Down, RoundUnit::MajorUnit, '0.00'];
        yield 'down, negative' => ['-0.05', RoundMode::Down, RoundUnit::MajorUnit, '-1.00'];
        yield 'half up' => ['0.05', RoundMode::HalfUp, RoundUnit::MajorUnit, '0.00'];
        yield 'towards zero' => ['0.95', RoundMode::TowardsZero, RoundUnit::MajorUnit, '0.00'];
        yield 'towards zero, negative' => ['-0.95', RoundMode::TowardsZero, RoundUnit::MajorUnit, '0.00'];
        yield 'away from zero' => ['0.05', RoundMode::AwayFromZero, RoundUnit::MajorUnit, '1.00'];
        yield 'away from zero, negative' => ['-0.05', RoundMode::AwayFromZero, RoundUnit::MajorUnit, '-1.00'];
        yield 'half odd' => ['0.50', RoundMode::HalfOdd, RoundUnit::MajorUnit, '1.00'];
        yield 'away from zero to hundred, negative' => ['-5', RoundMode::AwayFromZero, RoundUnit::Hundred, '-100.00'];
        yield 'up to hundred' => ['5', RoundMode::Up, RoundUnit::Hundred, '100.00'];
        yield 'down to hundred, negative' => ['-5', RoundMode::Down, RoundUnit::Hundred, '-100.00'];
        yield 'half up to hundred' => ['50', RoundMode::HalfUp, RoundUnit::Hundred, '100.00'];
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $expected
     */
    #[DataProvider('dataRoundsAmountsSmallerThanTheUnitProvider')]
    public function testRoundsAmountsSmallerThanTheUnit(string $amount, RoundMode $mode, RoundUnit $unit, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->round($mode, $unit)->getDecimal());
    }

    #[TestWith([RoundMode::Up, '0'])]
    #[TestWith([RoundMode::Down, '-1000000000000000'])]
    #[TestWith([RoundMode::HalfUp, '0'])]
    #[TestWith([RoundMode::TowardsZero, '0'])]
    #[TestWith([RoundMode::AwayFromZero, '-1000000000000000'])]
    #[TestWith([RoundMode::HalfOdd, '0'])]
    public function testRoundsAmountsSmallerThanAUnitWithMoreDigitsThanTheScale(RoundMode $mode, string $expected): void
    {
        // a trillion of BHD (precision 3) has 15 zeros in cents, more than the scale of 14 decimal places
        $this->assertSame($expected, Money::fromCents('-1', 'BHD')->round($mode, RoundUnit::Trillion)->getCents());
    }

    public function testRoundsZeroToAnyUnit(): void
    {
        foreach (RoundUnit::cases() as $unit) {
            foreach (RoundMode::cases() as $mode) {
                $this->assertSame('0.00', Money::USD('0')->round($mode, $unit)->getDecimal(), "{$mode->name} to {$unit->name}");
            }
        }
    }

    public function testRoundsToUnitsRelativeToTheCurrencyPrecision(): void
    {
        // a minor unit is the smallest unit of the currency, the major unit depends on its precision
        $this->assertSame('1555', Money::JPY('1555')->round(RoundMode::HalfUp, RoundUnit::Cent)->getDecimal());
        $this->assertSame('1560', Money::JPY('1555')->round(RoundMode::HalfUp, RoundUnit::TenCents)->getDecimal());
        $this->assertSame('1560', Money::JPY('1555')->round(RoundMode::HalfUp, RoundUnit::Ten)->getDecimal());
        $this->assertSame('1.235', Money::BHD('1.235')->round(RoundMode::HalfUp, RoundUnit::Cent)->getDecimal());
        $this->assertSame('1.240', Money::BHD('1.235')->round(RoundMode::HalfUp, RoundUnit::TenCents)->getDecimal());
        $this->assertSame('1.000', Money::BHD('1.235')->round(RoundMode::HalfUp, RoundUnit::MajorUnit)->getDecimal());
    }
}
