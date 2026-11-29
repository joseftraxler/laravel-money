<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Money;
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
}
