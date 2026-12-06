<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyJsonSerializableTest extends TestCase
{
    public function testSerializesMoneyObjectToJson(): void
    {
        $this->assertSame('{"decimal":"100.50","currency":"USD"}', json_encode(Money::USD(100.5)));
    }

    public function testDeserializesMoneyObjectFromJson(): void
    {
        $money = Money::fromJson('{"decimal":"100.50","currency":"USD"}');

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('100.50', $money->getDecimal());
        $this->assertSame(Currency::of('USD'), $money->getCurrency());
    }

    public function testConvertsMoneyToJson(): void
    {
        $this->assertSame('{"decimal":"100.50","currency":"USD"}', Money::USD(100.5)->toJson());
    }

    public function testDeserializesMoneyWithZerosBeyondPrecisionFromJson(): void
    {
        $this->assertSame('100.50', Money::fromJson('{"decimal":"100.5000","currency":"USD"}')->getDecimal());
    }

    public function testThrowsExceptionForDecimalWithNonZeroDigitsBeyondPrecisionInJson(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 2 decimal places, "100.505" given.');

        Money::fromJson('{"decimal":"100.505","currency":"USD"}');
    }

    #[TestWith(['{"decimal":12,"currency":"EUR"}', '12.00'], 'integer')]
    #[TestWith(['{"decimal":-12,"currency":"EUR"}', '-12.00'], 'negative integer')]
    #[TestWith(['{"decimal":9007199254740993,"currency":"EUR"}', '9007199254740993.00'], 'integer beyond 2^53')]
    #[TestWith(['{"decimal":123456789012345678901234567890,"currency":"EUR"}', '123456789012345678901234567890.00'], 'integer beyond PHP_INT_MAX')]
    #[TestWith(['{"decimal":-123456789012345678901234567890,"currency":"EUR"}', '-123456789012345678901234567890.00'], 'negative integer beyond PHP_INT_MAX')]
    #[TestWith(['{"decimal":"123456789012345678901234567890.12","currency":"EUR"}', '123456789012345678901234567890.12'], 'large decimal string')]
    public function testDeserializesAnExactDecimalFromJson(string $json, string $decimal): void
    {
        $this->assertSame($decimal, Money::fromJson($json)->getDecimal());
    }

    #[TestWith(['{"decimal":12.34,"currency":"EUR"}', 'float'], 'number with a fractional part')]
    #[TestWith(['{"decimal":12.345,"currency":"EUR"}', 'float'], 'number beyond the precision')]
    #[TestWith(['{"decimal":12.0,"currency":"EUR"}', 'float'], 'number with a zero fractional part')]
    #[TestWith(['{"decimal":1e2,"currency":"EUR"}', 'float'], 'number with an exponent')]
    #[TestWith(['{"decimal":null,"currency":"EUR"}', 'null'], 'null')]
    #[TestWith(['{"decimal":true,"currency":"EUR"}', 'bool'], 'boolean')]
    #[TestWith(['{"decimal":["1.00"],"currency":"EUR"}', 'array'], 'array')]
    public function testThrowsExceptionForADecimalOfAnInvalidTypeInJson(string $json, string $type): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage("JSON decimal must be a string or an integer, {$type} given.");

        Money::fromJson($json);
    }

    #[TestWith(['{"decimal":"abc","currency":"USD"}', 'abc'], 'non-numeric decimal')]
    #[TestWith(['{"decimal":"1e2","currency":"USD"}', '1e2'], 'decimal with an exponent')]
    #[TestWith(['{"decimal":" 10","currency":"USD"}', ' 10'], 'decimal with leading whitespace')]
    #[TestWith(['{"decimal":"10\\n","currency":"USD"}', "10\n"], 'decimal with trailing newline')]
    public function testThrowsExceptionForADecimalNotInDecimalNotationInJson(string $json, string $decimal): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Amount must be an integer or a number in decimal notation, \"{$decimal}\" given.");

        Money::fromJson($json);
    }

    #[TestWith(['{"currency":"USD"}', 'JSON data must contain "decimal" and "currency" keys.'], 'missing decimal')]
    #[TestWith(['{"decimal":"1.00"}', 'JSON data must contain "decimal" and "currency" keys.'], 'missing currency')]
    #[TestWith(['"1.00 USD"', 'JSON data must contain "decimal" and "currency" keys.'], 'not an object')]
    #[TestWith(['{"decimal":"1.00","currency":""}', 'JSON currency must be a non-empty string.'], 'empty currency')]
    #[TestWith(['{"decimal":"1.00","currency":840}', 'JSON currency must be a non-empty string.'], 'non-string currency')]
    #[TestWith(['{', 'JSON must be valid, syntax error'], 'invalid JSON')]
    public function testThrowsExceptionForInvalidJsonData(string $json, string $message): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage($message);

        Money::fromJson($json);
    }

    public function testAssertsTheNotationOfTheDecimalBeforeTheCurrency(): void
    {
        // the amount is asserted in fromJson() already, before Money validates the currency code
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must be an integer or a number in decimal notation, ".5" given.');

        Money::fromJson('{"decimal":".5","currency":"XX"}');
    }

    public function testKeepsTheJsonErrorAsThePreviousException(): void
    {
        try {
            Money::fromJson('{');
            $this->fail('InvalidJsonException was not thrown.');
        } catch (InvalidJsonException $exception) {
            $this->assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    public function testThrowsExceptionForAnInvalidCurrencyCodeInJson(): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage("Currency code must be a valid ISO 4217 code, \"USD\n\" given.");

        Money::fromJson('{"decimal":"1.00","currency":"USD\\n"}');
    }

    #[TestWith(['{'], 'invalid JSON')]
    #[TestWith(['{"decimal":12.34,"currency":"EUR"}'], 'decimal of an invalid type')]
    #[TestWith(['{"decimal":"1e2","currency":"EUR"}'], 'decimal not in decimal notation')]
    #[TestWith(['{"decimal":"12.345","currency":"EUR"}'], 'decimal beyond the precision')]
    #[TestWith(['{"decimal":"1.00","currency":"EURO"}'], 'invalid currency code')]
    public function testThrowsAMoneyExceptionForAnyInvalidJsonInput(string $json): void
    {
        try {
            Money::fromJson($json);
            $this->fail('MoneyException was not thrown.');
        } catch (MoneyException $exception) {
            $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
        }
    }
}
