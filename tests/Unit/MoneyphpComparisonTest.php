<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Enums\RoundUnit;
use JosefTraxler\LaravelMoney\Money;
use Money\Calculator\BcMathCalculator;
use Money\Currency as MoneyphpCurrency;
use Money\Money as MoneyphpMoney;
use Tests\TestCase;

/**
 * Compares the results of the arithmetic with moneyphp/money (BcMathCalculator), which the package used
 * before it got its own implementation, on a generated set of amounts.
 */
final class MoneyphpComparisonTest extends TestCase
{
    private const int SEED = 20261129;
    private const int CASES = 300;

    private static string $calculator;

    public static function setUpBeforeClass(): void
    {
        $property = new \ReflectionProperty(MoneyphpMoney::class, 'calculator');
        /** @var class-string<\Money\Calculator> $calculator */
        $calculator = $property->getValue();
        self::$calculator = $calculator;
        MoneyphpMoney::registerCalculator(BcMathCalculator::class);
    }

    public static function tearDownAfterClass(): void
    {
        /** @var class-string<\Money\Calculator> $calculator */
        $calculator = self::$calculator;
        MoneyphpMoney::registerCalculator($calculator);
    }

    public function testAddsAndSubtractsLikeMoneyphp(): void
    {
        foreach (self::pairsOfAmounts() as [$a, $b]) {
            $this->assertSame(self::moneyphp($a)->add(self::moneyphp($b))->getAmount(), self::usd($a)->add(self::usd($b))->getCents(), "{$a} + {$b}");
            $this->assertSame(self::moneyphp($a)->subtract(self::moneyphp($b))->getAmount(), self::usd($a)->subtract(self::usd($b))->getCents(), "{$a} - {$b}");
        }
    }

    public function testMultipliesLikeMoneyphp(): void
    {
        foreach (self::amounts() as $amount) {
            foreach (self::factors() as $factor) {
                foreach (self::roundModesOfMoneyphp() as $mode) {
                    $this->assertSame(
                        self::moneyphp($amount)->multiply($factor, self::moneyphpRoundingMode($mode))->getAmount(),
                        self::usd($amount)->multiply($factor, $mode)->getCents(),
                        "{$amount} * {$factor} rounded {$mode->name}",
                    );
                }
            }
        }
    }

    public function testDividesLikeMoneyphp(): void
    {
        foreach (self::amounts() as $amount) {
            foreach (self::factors() as $factor) {
                if (bccomp($factor, '0', scale: 14) === 0) {
                    continue;
                }
                foreach (self::roundModesOfMoneyphp() as $mode) {
                    $this->assertSame(
                        self::moneyphp($amount)->divide($factor, self::moneyphpRoundingMode($mode))->getAmount(),
                        self::usd($amount)->divide($factor, $mode)->getCents(),
                        "{$amount} / {$factor} rounded {$mode->name}",
                    );
                }
            }
        }
    }

    public function testAveragesLikeMoneyphp(): void
    {
        $amounts = self::amounts();
        foreach (self::pairsOfAmounts() as $i => [$a, $b]) {
            $this->assertSame(
                MoneyphpMoney::avg(self::moneyphp($a), self::moneyphp($b))->getAmount(),
                Money::avg(self::usd($a), self::usd($b))->getCents(),
                "avg({$a}, {$b})",
            );
            // a third amount, so that the sum is divided by 3 with a periodic quotient
            $c = $amounts[$i % count($amounts)];
            $this->assertSame(
                MoneyphpMoney::avg(self::moneyphp($a), self::moneyphp($b), self::moneyphp($c))->getAmount(),
                Money::avg(self::usd($a), self::usd($b), self::usd($c))->getCents(),
                "avg({$a}, {$b}, {$c})",
            );
        }
    }

    public function testCalculatesTheRemainderLikeMoneyphp(): void
    {
        foreach (self::pairsOfAmounts() as [$a, $b]) {
            if ($b === '0') {
                continue;
            }
            $this->assertSame(self::moneyphp($a)->mod(self::moneyphp($b))->getAmount(), self::usd($a)->mod(self::usd($b))->getCents(), "{$a} % {$b}");
        }
    }

    public function testComparesLikeMoneyphp(): void
    {
        foreach (self::pairsOfAmounts() as [$a, $b]) {
            $this->assertSame(self::moneyphp($a)->compare(self::moneyphp($b)), self::usd($a)->compare(self::usd($b)), "{$a} <=> {$b}");
        }
    }

    public function testChecksEqualityLikeMoneyphp(): void
    {
        foreach (self::pairsOfAmounts() as [$a, $b]) {
            $this->assertSame(self::moneyphp($a)->equals(self::moneyphp($b)), self::usd($a)->equals(self::usd($b)), "{$a} == {$b}");
            $this->assertSame(
                self::moneyphp($a)->equals(new MoneyphpMoney($b, new MoneyphpCurrency('EUR'))),
                self::usd($a)->equals(Money::fromCents($b, 'EUR')),
                "{$a} USD == {$b} EUR",
            );
        }
    }

    public function testCalculatesTheAbsoluteValueAndTheNegativeLikeMoneyphp(): void
    {
        foreach (self::amounts() as $amount) {
            $this->assertSame(self::moneyphp($amount)->absolute()->getAmount(), self::usd($amount)->absolute()->getCents(), "|{$amount}|");
            $this->assertSame(self::moneyphp($amount)->negative()->getAmount(), self::usd($amount)->negative()->getCents(), "-{$amount}");
        }
    }

    public function testRoundsLikeMoneyphp(): void
    {
        foreach (['JPY', 'USD', 'BHD'] as $currency) {
            foreach (self::amounts() as $amount) {
                $money = Money::fromCents($amount, $currency);
                foreach (RoundUnit::cases() as $unit) {
                    $centsUnit = $unit->toCentsUnit($money->getCurrency());
                    foreach (self::roundModesOfMoneyphp() as $mode) {
                        if ($amount === '0' && $centsUnit === 1) {
                            // moneyphp fails with "Empty number is invalid" on this case
                            $this->assertSame('0', $money->round($mode, $unit)->getCents());
                            continue;
                        }
                        if (strlen(ltrim($amount, '-')) < $centsUnit && in_array($mode, [RoundMode::Up, RoundMode::Down], strict: true)) {
                            // moneyphp rounds amounts with fewer digits than the unit to zero even up or down,
                            // the correct result is zero or the unit with the sign of the rounding direction
                            $this->assertSame(
                                self::roundedUpOrDownToALargerUnit($amount, $centsUnit, $mode),
                                $money->round($mode, $unit)->getCents(),
                                "{$amount} {$currency} rounded {$mode->name} to {$unit->name}",
                            );
                            continue;
                        }
                        $this->assertSame(
                            self::moneyphp($amount)->roundToUnit($centsUnit, self::moneyphpRoundingMode($mode))->getAmount(),
                            $money->round($mode, $unit)->getCents(),
                            "{$amount} {$currency} rounded {$mode->name} to {$unit->name}",
                        );
                    }
                }
            }
        }
    }

    /**
     * Amounts in cents of various lengths, including zero, exact halves and amounts beyond the int range.
     *
     * @return list<numeric-string>
     */
    private static function amounts(): array
    {
        $amounts = ['0', '1', '-1', '5', '-5', '50', '-50', '500', '-500', '55', '-55', '9999999999999999999999'];

        // exact halves of each unit, rounded to an odd (15) and an even (25) multiple of the unit,
        // and 9995 that gets one more digit when rounded away from zero
        for ($unit = 1; $unit <= 16; $unit++) {
            foreach (['5', '15', '25', '9995'] as $prefix) {
                $half = $prefix . str_repeat('0', $unit - 1);
                array_push($amounts, $half, '-' . $half);
            }
        }

        $randomizer = new \Random\Randomizer(new \Random\Engine\Mt19937(self::SEED));
        for ($i = 0; $i < self::CASES; $i++) {
            $digits = (string) $randomizer->getInt(1, 9);
            $length = $randomizer->getInt(1, 22);
            for ($d = 1; $d < $length; $d++) {
                $digits .= (string) $randomizer->getInt(0, 9);
            }
            $amounts[] = ($randomizer->getInt(0, 1) === 1 ? '-' : '') . $digits;
        }

        /** @var list<numeric-string> $amounts */
        return $amounts;
    }

    /**
     * Pairs of different amounts, of equal amounts and of opposite amounts.
     *
     * @return list<array{numeric-string, numeric-string}>
     */
    private static function pairsOfAmounts(): array
    {
        $amounts = self::amounts();
        $pairs = [];
        foreach ($amounts as $i => $amount) {
            $pairs[] = [$amount, $amounts[($i * 7 + 3) % count($amounts)]];
            $pairs[] = [$amount, $amount];
            $pairs[] = [$amount, Money::fromCents($amount, 'USD')->negative()->getCents()];
        }
        return $pairs;
    }

    /**
     * Result of rounding up or down an amount with fewer digits than the unit.
     *
     * @param numeric-string $amount
     * @return numeric-string
     */
    private static function roundedUpOrDownToALargerUnit(string $amount, int $centsUnit, RoundMode $mode): string
    {
        $unit = bcpow('10', (string) $centsUnit);
        return match (true) {
            $amount === '0' => '0',
            $mode === RoundMode::Up => str_starts_with($amount, '-') ? '0' : $unit,
            default => str_starts_with($amount, '-') ? '-' . $unit : '0',
        };
    }

    /**
     * Multipliers and divisors: integers, decimals, halves and numbers with more digits than the scale.
     *
     * @return list<numeric-string>
     */
    private static function factors(): array
    {
        return [
            '0', '1', '-1', '2', '3', '-3', '7', '10', '100',
            '0.5', '-0.5', '1.5', '2.5', '0.25', '0.125', '0.1', '0.3333', '-2.75',
            '0.00000000000001', '0.000000000000019', '123456789.987654321', '1.123456789012345678',
        ];
    }

    /**
     * @param numeric-string $cents
     */
    private static function usd(string $cents): Money
    {
        return Money::fromCents($cents, 'USD');
    }

    /**
     * @param numeric-string $cents
     */
    private static function moneyphp(string $cents): MoneyphpMoney
    {
        return new MoneyphpMoney($cents, new MoneyphpCurrency('USD'));
    }

    /**
     * The modes that moneyphp/money supports. It has no rounding towards zero nor away from zero
     * (its ROUND_UP and ROUND_DOWN round towards positive and negative infinity), so these modes are not compared.
     *
     * @return list<RoundMode>
     */
    private static function roundModesOfMoneyphp(): array
    {
        return array_values(array_filter(
            RoundMode::cases(),
            static fn (RoundMode $mode): bool => ! in_array($mode, [RoundMode::TowardsZero, RoundMode::AwayFromZero], strict: true),
        ));
    }

    /**
     * @return MoneyphpMoney::ROUND_*
     */
    private static function moneyphpRoundingMode(RoundMode $mode): int
    {
        return match ($mode) {
            RoundMode::Up => MoneyphpMoney::ROUND_UP,
            RoundMode::Down => MoneyphpMoney::ROUND_DOWN,
            RoundMode::HalfUp => MoneyphpMoney::ROUND_HALF_UP,
            RoundMode::HalfDown => MoneyphpMoney::ROUND_HALF_DOWN,
            RoundMode::HalfEven => MoneyphpMoney::ROUND_HALF_EVEN,
            RoundMode::HalfOdd => MoneyphpMoney::ROUND_HALF_ODD,
            RoundMode::TowardsZero, RoundMode::AwayFromZero => throw new \LogicException("moneyphp/money does not support rounding {$mode->name}."),
        };
    }
}
