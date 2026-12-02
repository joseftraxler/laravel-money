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
    public static function dataConvertsFloatToFifteenSignificantDigitsProvider(): iterable
    {
        yield 'integer' => [2.0, '2'];
        yield 'negative integer' => [-123.0, '-123'];
        yield 'zero' => [0.0, '0'];
        yield 'negative zero' => [-0.0, '0'];
        yield 'exact in decimal' => [1.15, '1.15'];
        yield 'half below in binary' => [1.005, '1.005'];
        yield 'half above in binary' => [12.345, '12.345'];
        yield 'negative half' => [-2.675, '-2.675'];
        yield 'exactly representable fraction' => [0.125, '0.125'];
        // the shortest decimals of these floats are 0.30000000000000004, 3.3000000000000003 and 1.0049999999999999
        yield 'sum with a binary error' => [0.1 + 0.2, '0.3'];
        yield 'product with a binary error' => [1.1 * 3, '3.3'];
        yield 'seventeen significant digits below a half' => [1.0049999999999999, '1.005'];
        yield 'sixteen significant digits rounded up' => [12345678901234.56, '12345678901234.6'];
        yield 'sixteen significant digits rounded down' => [1.0E+15 + 0.125, '1000000000000000'];
        yield 'rounded up to the next power of ten' => [9.999999999999999E+22, '100000000000000000000000'];
        yield 'large with an exponent' => [1.0E+25, '10000000000000000000000000'];
        yield 'negative large with an exponent' => [-1.2345E+20, '-123450000000000000000'];
        yield 'large with digits before and after the exponent' => [1.5E+16, '15000000000000000'];
        yield 'power of two beyond 15 significant digits' => [2.0 ** 89, '618970019642690000000000000'];
        yield 'small with an exponent' => [1.0E-7, '0.0000001'];
        yield 'negative small with an exponent' => [-1.25E-10, '-0.000000000125'];
        yield 'small power of two beyond 15 significant digits' => [2.0 ** -24, '0.0000000596046447753906'];
        yield 'smallest normal float' => [PHP_FLOAT_MIN, '0.' . str_repeat('0', 307) . '22250738585072'];
        // subnormal floats have fewer significant bits, so their 15 digits are those of their binary values
        yield 'largest subnormal float' => [PHP_FLOAT_MIN - 5.0E-324, '0.' . str_repeat('0', 307) . '22250738585072'];
        yield 'subnormal float' => [1.5E-320, '0.' . str_repeat('0', 319) . '149998330077402'];
        yield 'negative subnormal float' => [-3.0E-310, '-0.' . str_repeat('0', 309) . '299999999999999'];
        yield 'smallest subnormal float' => [5.0E-324, '0.' . str_repeat('0', 323) . '494065645841247'];
        yield 'largest float' => [PHP_FLOAT_MAX, '179769313486232' . str_repeat('0', 294)];
    }

    #[DataProvider('dataConvertsFloatToFifteenSignificantDigitsProvider')]
    public function testConvertsFloatToFifteenSignificantDigits(float $number, string $expected): void
    {
        $this->assertSame($expected, FloatConverter::toDecimal($number));
    }

    public function testConvertsPowersOfTwoAndRandomFloatsAsSprintfWithFifteenSignificantDigits(): void
    {
        $numbers = array_map(static fn (int $exponent): float => 2.0 ** $exponent, range(-1074, 1023));
        mt_srand(seed: 79);
        while (count($numbers) < 2098 + 10000) {
            $number = unpack('e', pack('V2', mt_rand(min: 0, max: 0xFFFFFFFF), mt_rand(min: 0, max: 0xFFFFFFFF)))[1];
            if (is_finite($number)) {
                $numbers[] = $number;
            }
        }

        foreach ($numbers as $number) {
            $rounded = sprintf('%.14e', $number);
            $this->assertSame(self::expand($rounded), FloatConverter::toDecimal($number), $rounded);
        }
    }

    // a double carries 15 significant digits (DBL_DIG), so any decimal with at most 15 of them comes back unchanged
    public function testKeepsDecimalsWithFifteenSignificantDigits(): void
    {
        mt_srand(seed: 82);
        for ($i = 0; $i < 10000; $i++) {
            $fraction = str_pad((string) mt_rand(min: 0, max: 99999999999999), length: 14, pad_string: '0', pad_type: STR_PAD_LEFT);
            $exponent = mt_rand(min: -307, max: 307);
            $decimal = ($i % 2 === 0 ? '' : '-') . mt_rand(min: 1, max: 9) . '.' . $fraction . 'e' . $exponent;
            $this->assertSame(self::expand($decimal), FloatConverter::toDecimal((float) $decimal), $decimal);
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
            $this->assertSame('0.3', FloatConverter::toDecimal(0.1 + 0.2));
            $this->assertSame('12345678901234.6', FloatConverter::toDecimal(12345678901234.56));
            $this->assertSame('0.0000001', FloatConverter::toDecimal(1.0E-7));
        } finally {
            ini_set($setting, (string) $original);
        }
    }

    public function testDoesNotDependOnTheLocale(): void
    {
        $original = setlocale(LC_NUMERIC, '0');
        // a locale with a decimal comma, which sprintf() uses for %f, but not for %e
        if (setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'de_DE.utf8', 'de_DE', 'cs_CZ.UTF-8', 'cs_CZ.utf8', 'cs_CZ') === false) {
            // CI and the development image install the locale and set the variable, so the test cannot be skipped silently
            if (! in_array(getenv('LARAVEL_MONEY_REQUIRE_LOCALE'), [false, '', '0'], strict: true)) {
                $this->fail('No locale with a decimal comma (de_DE.UTF-8 or cs_CZ.UTF-8) is installed, but LARAVEL_MONEY_REQUIRE_LOCALE requires it.');
            }
            $this->markTestSkipped('No locale with a decimal comma is installed.');
        }
        try {
            $this->assertSame('1,5', sprintf('%.1f', 1.5));
            $this->assertSame('1.005', FloatConverter::toDecimal(1.005));
            $this->assertSame('-0.0000001', FloatConverter::toDecimal(-1.0E-7));
        } finally {
            setlocale(LC_NUMERIC, (string) $original);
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
     * Expands a number in scientific notation (e.g. "-1.00000000000000e-7") to decimal notation without trailing zeros.
     */
    private static function expand(string $number): string
    {
        [$mantissa, $exponent] = explode('e', $number);
        $scale = 400;
        $expanded = bcmul($mantissa, bcpow('10', $exponent, $scale), $scale);
        $expanded = rtrim(rtrim($expanded, '0'), '.');
        return $expanded === '-0' ? '0' : $expanded;
    }
}
