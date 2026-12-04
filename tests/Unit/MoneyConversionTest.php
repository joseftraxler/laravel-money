<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\ExchangeRateProvider as ExchangeRateProviderFacade;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleMoney;
use Tests\Stubs\FakeExchangeRateProvider;
use Tests\TestCase;

final class MoneyConversionTest extends TestCase
{
    private Contracts\ExchangeRateProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = ExchangeRateProviderFacade::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        ExchangeRateProviderFacade::swap($this->provider);
        parent::tearDown();
    }

    public function testConvertsMoneyByARate(): void
    {
        $money = Money::EUR('100.00')->convertWithRate('CZK', '25.12');

        $this->assertSame('2512.00', $money->getDecimal());
        $this->assertSame('CZK', $money->getCurrency()->getCode());
    }

    public function testRoundsToThePrecisionOfTheTargetCurrency(): void
    {
        $this->assertSame('16124', Money::EUR('100.00')->convertWithRate('JPY', '161.235')->getDecimal());
        $this->assertSame('41.238', Money::EUR('100.01')->convertWithRate('BHD', '0.41234')->getDecimal());
        $this->assertSame('6.21', Money::JPY('1000')->convertWithRate('EUR', '0.006205')->getDecimal());
        $this->assertSame('0.003', Money::JPY('1')->convertWithRate('BHD', '0.0025555')->getDecimal());
        $this->assertSame('2.65', Money::BHD('1.000')->convertWithRate('USD', '2.6504')->getDecimal());
    }

    public function testMultipliesExactlyWithAllDecimalPlacesOfTheRate(): void
    {
        // the product 1.000000000000000000001 cents is rounded as the exact one
        $this->assertSame('0.02', Money::EUR('0.01')->convertWithRate('USD', '1.000000000000000000001', RoundMode::Up)->getDecimal());
        $this->assertSame('0.01', Money::EUR('0.01')->convertWithRate('USD', '1.000000000000000000001', RoundMode::TowardsZero)->getDecimal());
        $this->assertSame('-0.02', Money::EUR('-0.01')->convertWithRate('USD', '1.000000000000000000001', RoundMode::Down)->getDecimal());
        $this->assertSame(
            '1234567890123456789.01',
            Money::EUR('1234567890123456789.01')->convertWithRate('USD', '1')->getDecimal(),
        );
    }

    public function testShiftsTheRateExactlyToACurrencyWithASmallerPrecision(): void
    {
        // the rate of one cent 0.2500000000000000001 JPY has more significant digits than a float
        $this->assertSame(
            '26',
            Money::EUR('1.00')->convertWithRate('JPY', '25.00000000000000001', RoundMode::Up)->getDecimal(),
        );
        $this->assertSame('25', Money::EUR('1.00')->convertWithRate('JPY', '25.49999999999999999')->getDecimal());
        // the product 25.00000000000000001 cents is rounded as the exact one
        $this->assertSame(
            '0.26',
            Money::BHD('0.010')->convertWithRate('EUR', '25.00000000000000001', RoundMode::Up)->getDecimal(),
        );
    }

    #[TestWith([RoundMode::HalfUp, '0.03', '-0.03'])]
    #[TestWith([RoundMode::HalfDown, '0.02', '-0.02'])]
    #[TestWith([RoundMode::HalfEven, '0.02', '-0.02'])]
    #[TestWith([RoundMode::HalfOdd, '0.03', '-0.03'])]
    #[TestWith([RoundMode::Up, '0.03', '-0.02'])]
    #[TestWith([RoundMode::Down, '0.02', '-0.03'])]
    #[TestWith([RoundMode::TowardsZero, '0.02', '-0.02'])]
    #[TestWith([RoundMode::AwayFromZero, '0.03', '-0.03'])]
    public function testRoundsByTheModeAsMultiply(RoundMode $mode, string $positive, string $negative): void
    {
        $this->assertSame($positive, Money::EUR('0.05')->convertWithRate('USD', '0.5', $mode)->getDecimal());
        $this->assertSame($negative, Money::EUR('-0.05')->convertWithRate('USD', '0.5', $mode)->getDecimal());
        $this->assertSame(Money::EUR('0.05')->multiply('0.5', $mode)->getDecimal(), Money::EUR('0.05')->convertWithRate('USD', '0.5', $mode)->getDecimal());
    }

    public function testConvertsNegativeAmountsAndZero(): void
    {
        $this->assertSame('-2512.00', Money::EUR('-100.00')->convertWithRate('CZK', '25.12')->getDecimal());
        $this->assertSame('0', Money::EUR('0.00')->convertWithRate('JPY', '161.235')->getDecimal());
        // a negative amount rounded to zero gives no negative zero
        $this->assertSame('0.00', Money::JPY('-1')->convertWithRate('EUR', '0.001')->getDecimal());
    }

    #[TestWith(['1.5'])]
    #[TestWith(['+1.5'])]
    #[TestWith(['1.50'])]
    #[TestWith(['.5'])]
    #[TestWith(['2.'])]
    public function testAcceptsRatesInDecimalNotation(string $rate): void
    {
        $this->assertSame(
            bcmul('10', $rate === '2.' ? '2' : $rate, 2),
            Money::EUR('10.00')->convertWithRate('USD', $rate)->getDecimal(),
        );
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith([' 1'], 'leading whitespace')]
    #[TestWith(["1\n"], 'trailing newline')]
    #[TestWith(['1,5'], 'decimal comma')]
    #[TestWith([''], 'empty string')]
    #[TestWith(['.'], 'decimal point only')]
    #[TestWith(['abc'], 'not a number')]
    public function testThrowsExceptionForARateNotInDecimalNotation(string $rate): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Rate must be a number in decimal notation, "%s" given.', $rate));

        $_ = Money::EUR('10.00')->convertWithRate('USD', $rate);
    }

    #[TestWith(['0'])]
    #[TestWith(['0.000'])]
    #[TestWith(['-0'])]
    #[TestWith(['-1'])]
    #[TestWith(['-0.0000000000000000001'])]
    public function testThrowsExceptionForARateThatIsNotPositive(string $rate): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Rate must be positive, "%s" given.', $rate));

        $_ = Money::EUR('10.00')->convertWithRate('USD', $rate);
    }

    public function testAcceptsAVerySmallPositiveRate(): void
    {
        $this->assertSame('0.00', Money::EUR('10.00')->convertWithRate('USD', '0.0000000000000000001')->getDecimal());
    }

    public function testReturnsTheSameAmountForTheSameCurrency(): void
    {
        $money = Money::EUR('10.00');

        $this->assertSame($money, $money->convertWithRate('EUR', '1'));
        $this->assertSame($money, $money->convertWithRate('eur', '25.12'));
        $this->assertSame($money, $money->convertWithRate(TestExampleCurrencyEnum::EUR, '25.12'));
        $this->assertSame($money, $money->convertWithRate(Currency::of('EUR'), '25.12'));
    }

    public function testValidatesTheRateAlsoForTheSameCurrency(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Rate must be positive, "0" given.');

        $_ = Money::EUR('10.00')->convertWithRate('EUR', '0');
    }

    public function testThrowsExceptionForAnInvalidCurrency(): void
    {
        $this->expectException(InvalidCurrencyException::class);

        $_ = Money::EUR('10.00')->convertWithRate('EURO', '1');
    }

    public function testAcceptsACurrencyable(): void
    {
        $this->assertSame('CZK', Money::EUR('1.00')->convertWithRate(TestExampleCurrencyEnum::CZK, '25')->getCurrency()->getCode());
    }

    public function testReturnsMoneyOfTheSameClass(): void
    {
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::EUR('1.00')->convertWithRate('CZK', '25'));
        ExchangeRateProviderFacade::swap(new FakeExchangeRateProvider('25'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::EUR('1.00')->convertTo('CZK'));
    }

    public function testConvertsByTheRateOfTheBoundProvider(): void
    {
        $provider = new FakeExchangeRateProvider('25.12');
        $this->app->instance(Contracts\ExchangeRateProvider::class, $provider);
        ExchangeRateProviderFacade::clearResolvedInstance(Contracts\ExchangeRateProvider::class);

        $money = Money::EUR('100.00')->convertTo('CZK');

        $this->assertSame('2512.00', $money->getDecimal());
        $this->assertSame('CZK', $money->getCurrency()->getCode());
        $this->assertSame([['EUR', 'CZK', null]], $provider->calls);
    }

    public function testGivesTheDateToTheProvider(): void
    {
        $provider = new FakeExchangeRateProvider('25.12');
        ExchangeRateProviderFacade::swap($provider);
        $date = new \DateTimeImmutable('2026-01-02');

        $money = Money::EUR('100.00')->convertTo('CZK', $date);

        $this->assertSame('2512.00', $money->getDecimal());
        $this->assertSame([['EUR', 'CZK', $date]], $provider->calls);
    }

    public function testRoundsTheConvertedAmountHalfUp(): void
    {
        ExchangeRateProviderFacade::swap(new FakeExchangeRateProvider('0.5'));

        $this->assertSame('0.03', Money::EUR('0.05')->convertTo('USD')->getDecimal());
        $this->assertSame('-0.03', Money::EUR('-0.05')->convertTo('USD')->getDecimal());
    }

    public function testDoesNotCallTheProviderForTheSameCurrency(): void
    {
        $provider = new FakeExchangeRateProvider('2');
        ExchangeRateProviderFacade::swap($provider);
        $money = Money::EUR('10.00');

        $this->assertSame($money, $money->convertTo('EUR'));
        $this->assertSame($money, $money->convertTo(TestExampleCurrencyEnum::EUR));
        $this->assertSame([], $provider->calls);
    }

    public function testThrowsExceptionForAnInvalidCurrencyWithoutCallingTheProvider(): void
    {
        $provider = new FakeExchangeRateProvider('2');
        ExchangeRateProviderFacade::swap($provider);

        try {
            $_ = Money::EUR('10.00')->convertTo('EURO');
            $this->fail('An invalid currency must throw.');
        } catch (InvalidCurrencyException) {
            $this->assertSame([], $provider->calls);
        }
    }

    #[TestWith(['0'])]
    #[TestWith(['-25.12'])]
    #[TestWith(['1e2'])]
    #[TestWith(['25,12'])]
    #[TestWith([' 25.12'])]
    #[TestWith([''])]
    public function testThrowsExchangeRateExceptionForAnInvalidRateOfTheProvider(string $rate): void
    {
        ExchangeRateProviderFacade::swap(new FakeExchangeRateProvider($rate));

        $this->expectException(ExchangeRateException::class);
        $this->expectExceptionMessage(sprintf('Exchange rate provider must return a positive number in decimal notation, "%s" given for EUR to CZK.', $rate));

        $_ = Money::EUR('100.00')->convertTo('CZK');
    }

    public function testThrowsThatAProviderMustBeBoundWithoutAProviderOfTheApplication(): void
    {
        $this->expectException(ExchangeRateException::class);
        $this->expectExceptionMessage(
            'No exchange rate provider is bound to convert EUR to CZK. Bind an implementation of'
            . ' JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider in the service container,'
            . ' e.g. in the register() method of AppServiceProvider, or give the rate to convertWithRate().',
        );

        $_ = Money::EUR('100.00')->convertTo('CZK');
    }

    public function testPassesTheExceptionOfTheProviderThrough(): void
    {
        $exception = new \RuntimeException('No rate of EUR to CZK on 2026-01-02.');
        ExchangeRateProviderFacade::swap(new class ($exception) implements Contracts\ExchangeRateProvider {
            public function __construct(private readonly \RuntimeException $exception)
            {
            }

            public function rate(Contracts\Currency $from, Contracts\Currency $to, ?\DateTimeInterface $date = null): string
            {
                throw $this->exception;
            }
        });

        try {
            $_ = Money::EUR('100.00')->convertTo('CZK', new \DateTimeImmutable('2026-01-02', new \DateTimeZone('UTC')));
            $this->fail('The exception of the provider was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame($exception, $e);
        }
    }

    public function testTheFacadeReturnsTheRateOfTheBoundProvider(): void
    {
        ExchangeRateProviderFacade::swap(new FakeExchangeRateProvider('25.12'));

        $this->assertSame('25.12', ExchangeRateProviderFacade::rate(Currency::of('EUR'), Currency::of('CZK')));
    }
}
