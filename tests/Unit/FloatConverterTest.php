<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\FloatConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class FloatConverterTest extends TestCase
{
    /**
     * @return iterable<string, array{float, string}>
     */
    public static function dataConvertsFloatToTheShortestDecimalProvider(): iterable
    {
        yield 'integer' => [2.0, '2'];
        yield 'negative integer' => [-123.0, '-123'];
        yield 'zero' => [0.0, '0'];
        yield 'negative zero' => [-0.0, '0'];
        yield 'exact in decimal' => [1.15, '1.15'];
        yield 'half below in binary' => [1.005, '1.005'];
        yield 'half above in binary' => [12.345, '12.345'];
        yield 'negative half' => [-2.675, '-2.675'];
        yield 'sum with a binary error' => [0.1 + 0.2, '0.30000000000000004'];
        yield 'exactly representable fraction' => [0.125, '0.125'];
        yield 'seventeen significant digits' => [1.0E+15 + 0.125, '1000000000000000.1'];
        yield 'large with an exponent' => [1.0E+25, '10000000000000000000000000'];
        yield 'negative large with an exponent' => [-1.2345E+20, '-123450000000000000000'];
        yield 'large with digits before and after the exponent' => [1.5E+16, '15000000000000000'];
        yield 'small with an exponent' => [1.0E-7, '0.0000001'];
        yield 'negative small with an exponent' => [-1.25E-10, '-0.000000000125'];
        // the interval of numbers converted to a power of two is narrower below it, so the nearest digits miss it
        yield 'power of two with the shortest digits above the nearest' => [2.0 ** 89, '618970019642690200000000000'];
        yield 'small power of two with the shortest digits above the nearest' => [2.0 ** -24, '0.00000005960464477539063'];
        yield 'smallest normal float' => [PHP_FLOAT_MIN, '0.' . str_repeat('0', 307) . '22250738585072014'];
        yield 'largest subnormal float' => [PHP_FLOAT_MIN - 5.0E-324, '0.' . str_repeat('0', 307) . '2225073858507201'];
        yield 'subnormal float with a few digits' => [1.5E-320, '0.' . str_repeat('0', 319) . '15'];
        yield 'subnormal float with one digit' => [-3.0E-310, '-0.' . str_repeat('0', 309) . '3'];
        yield 'largest float' => [PHP_FLOAT_MAX, '17976931348623157' . str_repeat('0', 292)];
        yield 'smallest subnormal float' => [5.0E-324, '0.' . str_repeat('0', 323) . '5'];
    }

    #[DataProvider('dataConvertsFloatToTheShortestDecimalProvider')]
    public function testConvertsFloatToTheShortestDecimal(float $number, string $expected): void
    {
        $decimal = FloatConverter::toDecimal($number);

        $this->assertSame($expected, $decimal);
        $this->assertSame($number === 0.0 ? 0.0 : $number, (float) $decimal);
    }

    public function testConvertsPowersOfTwoAndRandomFloatsAsVarExportWithTheShortestPrecision(): void
    {
        $numbers = array_map(static fn (int $exponent): float => 2.0 ** $exponent, range(-1074, 1023));
        // around the smallest normal float, where the search of the digits starts from one digit instead of 15
        for ($ulps = 1; $ulps <= 100; $ulps++) {
            $numbers[] = PHP_FLOAT_MIN + $ulps * 5.0E-324;
            $numbers[] = PHP_FLOAT_MIN - $ulps * 5.0E-324;
            $numbers[] = $ulps * 5.0E-324;
        }
        mt_srand(seed: 79);
        while (count($numbers) < 2098 + 300 + 10000) {
            $number = unpack('e', pack('V2', mt_rand(0, 0xFFFFFFFF), mt_rand(0, 0xFFFFFFFF)))[1];
            if (is_finite($number)) {
                $numbers[] = $number;
            }
        }

        $original = ini_set('serialize_precision', '-1');
        try {
            foreach ($numbers as $number) {
                $shortest = var_export($number, return: true);
                $this->assertSame(self::expand($shortest), FloatConverter::toDecimal($number), $shortest);
            }
        } finally {
            ini_set('serialize_precision', (string) $original);
        }
    }

    // var_export() and casts to a string depend on these settings, e.g. 17 gives "0.10000000000000001" for 0.1
    #[TestWith(['serialize_precision', '17'])]
    #[TestWith(['serialize_precision', '5'])]
    #[TestWith(['precision', '17'])]
    #[TestWith(['precision', '5'])]
    public function testDoesNotDependOnThePrecisionSettings(string $setting, string $value): void
    {
        $original = ini_set($setting, $value);
        try {
            $this->assertSame('0.1', FloatConverter::toDecimal(0.1));
            $this->assertSame('1.005', FloatConverter::toDecimal(1.005));
            $this->assertSame('0.30000000000000004', FloatConverter::toDecimal(0.1 + 0.2));
            $this->assertSame('0.0000001', FloatConverter::toDecimal(1.0E-7));
        } finally {
            ini_set($setting, (string) $original);
        }
    }

    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    public function testThrowsExceptionForFloatThatIsNotFinite(float $number, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Float must be a finite number, %s given.', $given));

        FloatConverter::toDecimal($number);
    }

    /**
     * Expands a float written by var_export() (e.g. "-1.0E-7") to decimal notation without trailing zeros.
     */
    private static function expand(string $number): string
    {
        [$mantissa, $exponent] = explode('E', $number . 'E0');
        $scale = 1100;
        $expanded = bcmul($mantissa, bcpow('10', $exponent, $scale), $scale);
        $expanded = rtrim(rtrim($expanded, '0'), '.');
        return $expanded === '-0' ? '0' : $expanded;
    }
}
