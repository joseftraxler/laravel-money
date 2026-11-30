<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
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

    #[TestWith(['{"currency":"USD"}', 'JSON data must contain "decimal" and "currency" keys'], 'missing decimal')]
    #[TestWith(['{"decimal":"1.00"}', 'JSON data must contain "decimal" and "currency" keys'], 'missing currency')]
    #[TestWith(['{"decimal":"abc","currency":"USD"}', 'JSON decimal must be numeric'], 'non-numeric decimal')]
    #[TestWith(['{"decimal":"10\\n","currency":"USD"}', 'Amount must be a numeric-string or a float.'], 'decimal with trailing newline')]
    #[TestWith(['{"decimal":"1.00","currency":""}', 'JSON currency must be a non-empty string'], 'empty currency')]
    #[TestWith(['{"decimal":"1.00","currency":840}', 'JSON currency must be a non-empty string'], 'non-string currency')]
    #[TestWith(['{"decimal":"1.00","currency":"USD\\n"}', 'Currency code must be a valid ISO 4217 code.'], 'currency with trailing newline')]
    public function testThrowsExceptionForInvalidJsonData(string $json, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Money::fromJson($json);
    }

    public function testThrowsExceptionForInvalidJson(): void
    {
        $this->expectException(\JsonException::class);

        Money::fromJson('{');
    }
}
