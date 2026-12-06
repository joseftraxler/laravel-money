<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts\Money as MoneyContract;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\UndefinedMethodException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyInitiatorsTest extends TestCase
{
    /**
     * @return iterable<string, array{numeric-string|float|int, string, string}>
     */
    public static function dataCreatesMoneyFromDecimalProvider(): iterable
    {
        yield 'int' => [600, '600.00', '60000'];
        yield 'float' => [0.1, '0.10', '10'];
        yield 'zero' => [0, '0.00', '0'];
        yield 'string' => ['600.50', '600.50', '60050'];
        yield 'string zero' => ['0', '0.00', '0'];
        yield 'plus sign' => ['+600', '600.00', '60000'];
        yield 'negative int' => [-200, '-200.00', '-20000'];
        yield 'negative float' => [-200.65, '-200.65', '-20065'];
        yield 'negative string' => ['-600.5', '-600.50', '-60050'];
    }

    /**
     * @param numeric-string|float|int $decimal
     */
    #[DataProvider('dataCreatesMoneyFromDecimalProvider')]
    public function testCreatesMoneyFromDecimal(string|float|int $decimal, string $expectedDecimal, string $expectedCents): void
    {
        $money = new Money($decimal, Currency::of('EUR'));

        $this->assertSame($expectedDecimal, $money->getDecimal());
        $this->assertSame($expectedCents, $money->getCents());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    public function testMultipliesCreatedMoney(): void
    {
        $this->assertSame('1500.00', (new Money(600, Currency::of('EUR')))->multiply('2.5')->getDecimal());
    }

    public function testCreatesMoneyByFromDecimalMethod(): void
    {
        self::assertMoney('600.50', 'EUR', Money::fromDecimal('600.50', Currency::of('EUR')));
        self::assertMoney('300.00', 'USD', Money::fromDecimal(300, Currency::of('USD')));
        self::assertMoney('0.10', 'EUR', Money::fromDecimal(0.1, Currency::of('EUR')));
    }

    public function testCreatesMoneyByFromCentsMethod(): void
    {
        $this->assertSame('60050', Money::fromCents('60050', Currency::of('EUR'))->getCents());
        $this->assertSame(Currency::of('EUR'), Money::fromCents('60050', Currency::of('EUR'))->getCurrency());
        $this->assertSame('30000', Money::fromCents(30000, Currency::of('USD'))->getCents());
        $this->assertSame(Currency::of('USD'), Money::fromCents(30000, Currency::of('USD'))->getCurrency());
        $this->assertSame('10', Money::fromCents(10, Currency::of('EUR'))->getCents());
        $this->assertSame(Currency::of('EUR'), Money::fromCents(10, Currency::of('EUR'))->getCurrency());
    }

    public function testCreatesMoneyUsingStaticMagicMethodByCurrencyCode(): void
    {
        self::assertMoney('600.50', 'EUR', Money::EUR('600.50'));
        self::assertMoney('300.00', 'USD', Money::USD(300));
        self::assertMoney('0.10', 'EUR', Money::EUR(0.1));
        self::assertMoney('0.00', 'USD', Money::USD(0));
        self::assertMoney('0.00', 'EUR', Money::EUR(0));
    }

    public function testCreatesMoneyWithNegativeDecimal(): void
    {
        self::assertMoney('-0.50', 'EUR', Money::EUR('-0.50'));
        $this->assertSame('-50', Money::EUR('-0.50')->getCents());
        self::assertMoney('-0.05', 'EUR', Money::EUR('-0.05'));
        $this->assertSame('-5', Money::EUR('-0.05')->getCents());
        self::assertMoney('0.00', 'EUR', Money::EUR('-0.00'));
        $this->assertSame('0', Money::EUR('-0.00')->getCents());
        self::assertMoney('0', 'JPY', Money::JPY('-0'));
        $this->assertSame('0', Money::JPY('-0')->getCents());
    }

    public function testNormalizesNegativeZeroFromFloatValues(): void
    {
        $money = Money::EUR(-0.001);
        $this->assertSame('0.00', $money->getDecimal());
        $this->assertSame('0', $money->getCents());
        $this->assertFalse($money->isNegative());
        $this->assertTrue($money->isZero());
        $this->assertTrue($money->equals(Money::EUR(0)));

        $this->assertSame('0.00', Money::EUR(-0.0)->getDecimal());
        $this->assertFalse(Money::EUR(-0.0)->isNegative());

        $this->assertSame('0', Money::JPY(-0.4)->getDecimal());
        $this->assertSame('0', Money::JPY(-0.4)->getCents());
        $this->assertFalse(Money::JPY(-0.4)->isNegative());
    }

    public function testNormalizesAmountFromCentsWithZeroPrecision(): void
    {
        $this->assertSame('1', Money::fromCents('+001', 'JPY')->getDecimal());
        $this->assertSame('1', Money::fromCents('+001', 'JPY')->getCents());
        $this->assertSame('0', Money::fromCents('-0', 'JPY')->getDecimal());
        $this->assertSame('0', Money::fromCents('-0', 'JPY')->getCents());
    }

    #[TestWith(['150.00', 'EUR', '1.50'])]
    #[TestWith(['150.0', 'EUR', '1.50'])]
    #[TestWith(['-150.00', 'EUR', '-1.50'])]
    #[TestWith(['-0.00', 'EUR', '0.00'])]
    #[TestWith(['150.00', 'JPY', '150'])]
    public function testCreatesMoneyFromCentsWithZeroFractionalPart(string $cents, string $currency, string $expectedDecimal): void
    {
        self::assertMoney($expectedDecimal, $currency, Money::fromCents($cents, $currency));
    }

    #[TestWith(['1.5', 'EUR'])]
    #[TestWith(['10.01', 'EUR'])]
    #[TestWith(['-1.50', 'EUR'])]
    #[TestWith(['0.001', 'EUR'])]
    #[TestWith(['1.5', 'JPY'], 'zero precision')]
    public function testThrowsExceptionForCentsWithNonZeroFractionalPart(string $cents, string $currency): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Cents must not have a non-zero fractional part, "%s" given.', $cents));

        Money::fromCents($cents, $currency);
    }

    #[TestWith(['0.990', 'EUR', '0.99'])]
    #[TestWith(['0.9900', 'EUR', '0.99'])]
    #[TestWith(['-0.9900', 'EUR', '-0.99'])]
    #[TestWith(['-0.000', 'EUR', '0.00'])]
    #[TestWith(['1.0', 'JPY', '1'], 'zero precision')]
    #[TestWith(['-1.00', 'JPY', '-1'], 'negative with zero precision')]
    #[TestWith(['1.2340', 'BHD', '1.234'], 'three decimal places')]
    public function testCreatesMoneyFromDecimalWithZerosBeyondPrecision(string $decimal, string $currency, string $expectedDecimal): void
    {
        /** @var numeric-string $decimal */
        self::assertMoney($expectedDecimal, $currency, new Money($decimal, $currency));
        self::assertMoney($expectedDecimal, $currency, Money::fromDecimal($decimal, $currency));
        self::assertMoney($expectedDecimal, $currency, Money::{$currency}($decimal));
    }

    #[TestWith(['0.999', 'EUR', 2])]
    #[TestWith(['-0.999', 'EUR', 2])]
    #[TestWith(['0.001', 'EUR', 2])]
    #[TestWith(['0.99000001', 'EUR', 2])]
    #[TestWith(['1.5', 'JPY', 0], 'zero precision')]
    #[TestWith(['-1.05', 'JPY', 0], 'negative with zero precision')]
    #[TestWith(['1.2345', 'BHD', 3], 'three decimal places')]
    public function testThrowsExceptionForDecimalWithNonZeroDigitsBeyondPrecision(string $decimal, string $currency, int $precision): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf(
            'Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" given.',
            $precision,
            $decimal,
        ));

        /** @var numeric-string $decimal */
        Money::fromDecimal($decimal, $currency);
    }

    public function testThrowsExceptionForDecimalWithNonZeroDigitsBeyondPrecisionInConstructor(): void
    {
        $this->expectException(InvalidNumberException::class);

        new Money('0.999', 'EUR');
    }

    public function testThrowsExceptionForDecimalWithNonZeroDigitsBeyondPrecisionInStaticMagicMethod(): void
    {
        $this->expectException(InvalidNumberException::class);

        Money::EUR('0.999');
    }

    #[TestWith([0.999, 'EUR', '1.00'])]
    #[TestWith([0.994, 'EUR', '0.99'])]
    #[TestWith([-1.239, 'EUR', '-1.24'])]
    #[TestWith([1.5, 'JPY', '2'], 'zero precision')]
    #[TestWith([1.2346, 'BHD', '1.235'], 'three decimal places')]
    // halves are rounded up with 15 significant digits, not by the binary values of the floats (1.005 is 1.00499…)
    #[TestWith([1.005, 'EUR', '1.01'], 'half below in binary')]
    #[TestWith([2.675, 'EUR', '2.68'], 'another half below in binary')]
    #[TestWith([0.285, 'EUR', '0.29'], 'small half below in binary')]
    #[TestWith([12.345, 'EUR', '12.35'], 'half above in binary')]
    #[TestWith([-1.005, 'EUR', '-1.01'], 'negative half')]
    #[TestWith([-2.675, 'EUR', '-2.68'], 'another negative half')]
    #[TestWith([2.5, 'JPY', '3'], 'half with zero precision')]
    #[TestWith([-0.5, 'JPY', '-1'], 'negative half with zero precision')]
    #[TestWith([1.0005, 'BHD', '1.001'], 'half with three decimal places')]
    #[TestWith([1.15, 'EUR', '1.15'], 'exact in decimal')]
    #[TestWith([-1.15, 'EUR', '-1.15'], 'negative exact in decimal')]
    // floats are used with 15 significant digits, the digits beyond them are the binary error
    #[TestWith([1.0049999999999999, 'EUR', '1.01'], 'half written with 17 significant digits')]
    #[TestWith([1.0049999999999997, 'EUR', '1.01'], 'half below by one binary digit')]
    #[TestWith([12345678901234.56, 'EUR', '12345678901234.60'], 'float rounded to 15 significant digits first')]
    #[TestWith([1.0E+25, 'EUR', '10000000000000000000000000.00'], 'large float with an exponent')]
    #[TestWith([-1.2345E+20, 'EUR', '-123450000000000000000.00'], 'negative large float with an exponent')]
    #[TestWith([123456789012.345, 'EUR', '123456789012.35'], 'large float with a half')]
    #[TestWith([5.0E-3, 'EUR', '0.01'], 'small half')]
    #[TestWith([1.0E-7, 'EUR', '0.00'], 'small float with an exponent')]
    #[TestWith([-1.0E-7, 'EUR', '0.00'], 'negative small float with an exponent')]
    #[TestWith([-0.0, 'EUR', '0.00'], 'negative zero')]
    public function testRoundsFloatsToPrecision(float $decimal, string $currency, string $expectedDecimal): void
    {
        self::assertMoney($expectedDecimal, $currency, Money::fromDecimal($decimal, $currency));
    }

    public function testRoundsFloatsInAllWaysOfCreatingMoney(): void
    {
        self::assertMoney('1.01', 'EUR', new Money(1.005, 'EUR'));
        self::assertMoney('1.01', 'EUR', Money::fromDecimal(1.005, 'EUR'));
        self::assertMoney('1.01', 'EUR', Money::EUR(1.005));
        self::assertMoney('2.68', 'EUR', TestExampleMoney::EUR(2.675));
    }

    public function testRoundsFloatsToAPrecisionBeyondTheIntRange(): void
    {
        // the float is rounded with a factor of 10^19, which is beyond the int range
        $this->app->make('config')->set('money.currencies.XAE.precision', 19);

        self::assertMoney('1.5000000000000000000', 'XAE', Money::fromDecimal(1.5, 'XAE'));
    }

    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    public function testThrowsExceptionForFloatThatIsNotFinite(float $decimal, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Float must be a finite number, %s given.', $given));

        Money::fromDecimal($decimal, 'EUR');
    }

    // integers beyond 2^53 cannot be represented exactly by a float
    #[TestWith([9007199254740993, 'EUR', '9007199254740993.00', '900719925474099300'])]
    #[TestWith([-9007199254740993, 'EUR', '-9007199254740993.00', '-900719925474099300'])]
    #[TestWith([PHP_INT_MAX, 'EUR', '9223372036854775807.00', '922337203685477580700'], 'PHP_INT_MAX')]
    #[TestWith([PHP_INT_MIN, 'EUR', '-9223372036854775808.00', '-922337203685477580800'], 'PHP_INT_MIN')]
    #[TestWith([PHP_INT_MAX, 'JPY', '9223372036854775807', '9223372036854775807'], 'PHP_INT_MAX with zero precision')]
    public function testCreatesMoneyFromDecimalOfALargeIntegerExactly(int $decimal, string $currency, string $expectedDecimal, string $expectedCents): void
    {
        $money = Money::fromDecimal($decimal, $currency);

        self::assertMoney($expectedDecimal, $currency, $money);
        $this->assertSame($expectedCents, $money->getCents());
    }

    #[TestWith([9007199254740993, 'EUR', '90071992547409.93'])]
    #[TestWith([-9007199254740993, 'EUR', '-90071992547409.93'])]
    #[TestWith([PHP_INT_MAX, 'EUR', '92233720368547758.07'], 'PHP_INT_MAX')]
    #[TestWith([PHP_INT_MIN, 'EUR', '-92233720368547758.08'], 'PHP_INT_MIN')]
    #[TestWith([PHP_INT_MAX, 'JPY', '9223372036854775807'], 'PHP_INT_MAX with zero precision')]
    public function testCreatesMoneyFromCentsOfALargeIntegerExactly(int $cents, string $currency, string $expectedDecimal): void
    {
        $money = Money::fromCents($cents, $currency);

        self::assertMoney($expectedDecimal, $currency, $money);
        $this->assertSame((string) $cents, $money->getCents());
    }

    public function testCreatesMoneyOfTheClassItIsCalledOn(): void
    {
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::fromDecimal('1.00', 'USD'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::fromCents(100, 'USD'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::fromJson('{"decimal":"1.00","currency":"USD"}'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::USD('1.00'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::zero('USD'));
    }

    private static function assertMoney(string $decimal, string $currency, MoneyContract $money): void
    {
        self::assertSame($decimal, $money->getDecimal());
        self::assertSame(Currency::of($currency), $money->getCurrency());
    }

    public function testCreatesZeroMoney(): void
    {
        self::assertMoney('0.00', 'EUR', Money::zero('EUR'));
        self::assertMoney('0', 'JPY', Money::zero(Currency::of('JPY')));
        self::assertMoney('0.000', 'BHD', Money::zero('BHD'));
        $this->assertTrue(Money::zero('EUR')->isZero());
    }

    public function testCreatesZeroMoneyUsingStaticMagicMethodWithoutAmount(): void
    {
        self::assertMoney('0.00', 'EUR', Money::EUR());
    }

    #[TestWith(['eur'], 'lowercase currency code')]
    #[TestWith(['EURO'], 'longer name')]
    public function testThrowsExceptionForUnknownStaticMethod(string $method): void
    {
        $this->expectException(UndefinedMethodException::class);
        $this->expectExceptionMessage("Method {$method} does not exist in " . Money::class);

        Money::{$method}('1');
    }

    #[TestWith(['abc'])]
    #[TestWith(['1e5'])]
    #[TestWith(['1.'])]
    #[TestWith([''])]
    #[TestWith(["10\n"], 'integer with trailing newline')]
    #[TestWith(["1.5\n"], 'decimal with trailing newline')]
    public function testThrowsExceptionForAnInvalidAmount(string $amount): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $amount));

        new Money($amount, 'EUR');
    }

    #[TestWith(['abc'])]
    #[TestWith(['1e5'])]
    #[TestWith(["10\n"], 'cents with trailing newline')]
    public function testThrowsExceptionForAnInvalidCentsAmount(string $cents): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $cents));

        Money::fromCents($cents, 'EUR');
    }
}
