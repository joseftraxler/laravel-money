<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{RoundUnit, numeric-string}>
     */
    public static function dataRoundsToTheGivenUnitProvider(): iterable
    {
        yield 'cent' => [RoundUnit::Cent, '1555555555555.55'];
        yield 'ten cents' => [RoundUnit::TenCents, '1555555555555.60'];
        yield 'hundred cents' => [RoundUnit::HundredCents, '1555555555556.00'];
        yield 'thousand cents' => [RoundUnit::ThousandCents, '1555555555560.00'];
        yield 'ten thousands cents' => [RoundUnit::TenThousandsCents, '1555555555600.00'];
        yield 'major unit' => [RoundUnit::MajorUnit, '1555555555556.00'];
        yield 'ten' => [RoundUnit::Ten, '1555555555560.00'];
        yield 'hundred' => [RoundUnit::Hundred, '1555555555600.00'];
        yield 'thousand' => [RoundUnit::Thousand, '1555555556000.00'];
        yield 'ten thousands' => [RoundUnit::TenThousands, '1555555560000.00'];
        yield 'hundred thousands' => [RoundUnit::HundredThousands, '1555555600000.00'];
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
